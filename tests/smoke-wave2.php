<?php

/*
 * Wave 2 core checks. Included by tests/smoke.php at top level, so it shares its helpers (check, same, throws),
 * its container, settings, users and the Server/Registry classes. Not run on its own.
 */

declare(strict_types=1);

use EmpireMcp\Http\Controllers\AccountPrefsController;
use EmpireMcp\Http\Controllers\McpController;
use EmpireMcp\Mcp\Authenticator;
use EmpireMcp\Mcp\PanelClient;
use EmpireMcp\Mcp\Server;
use EmpireMcp\Mcp\Tool;
use EmpireMcp\Mcp\ToolContext;
use EmpireMcp\Mcp\ToolRegistry;
use EmpireMcp\Support\ActivityTag;
use EmpireMcp\Support\Policy;
use EmpireMcp\Support\Settings;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Pterodactyl\Models\ActivityLog;
use Pterodactyl\Models\User;

// ------------------------------------------------------------------ settings

$settings->update(['enabled' => true, 'access_mode' => 'all', 'enabled_groups' => Settings::GROUPS]);
same('admin group is a known group', true, in_array('admin', Settings::GROUPS, true));
same('allow_admin_tools defaults to false', false, $settings->allowAdminTools());
same('notify_on_connect defaults to true', true, $settings->notifyOnConnect());
$settings->update(['notify_on_connect' => false, 'allow_admin_tools' => true]);
same('allow_admin_tools saved', true, $settings->allowAdminTools());
same('notify_on_connect saved', false, $settings->notifyOnConnect());
same('both are in all()', true, isset($settings->all()['allow_admin_tools'], $settings->all()['notify_on_connect']));
try {
    $settings->update(['allow_admin_tools' => 'maybe']);
    check('allow_admin_tools rejects non-boolean', false, 'accepted');
} catch (Illuminate\Validation\ValidationException) {
    check('allow_admin_tools rejects non-boolean', true);
}
$settings->update(['notify_on_connect' => true, 'allow_admin_tools' => false]);
$fresh = makeUser(20, 'fresh', false);
same('new users do not get the admin group by default', false, in_array('admin', $settings->prefs($fresh)['groups'], true));
same('admin group stays in the admin enabled_groups default', true, in_array('admin', $settings->enabledGroups(), true));

// ------------------------------------------------------------------ Tool::langKey / rootOnly, registry

class W2Tool extends Tool
{
    public function name(): string
    {
        return 'w2_tool';
    }

    public function group(): string
    {
        return 'servers';
    }

    public function level(): string
    {
        return 'read';
    }

    public function usesServer(): bool
    {
        return false;
    }

    public function langKey(): string
    {
        return 'tools.read_file';
    }

    public function properties(): array
    {
        return ['file' => ['type' => 'string']];
    }

    public function handle(array $args, ToolContext $ctx): string
    {
        return 'w2';
    }
}

class W2Root extends W2Tool
{
    public function name(): string
    {
        return 'w2_root';
    }

    public function group(): string
    {
        return 'admin';
    }

    public function level(): string
    {
        return 'full';
    }

    public function rootOnly(): bool
    {
        return true;
    }

    public function langKey(): string
    {
        return 'tools_admin.w2_root';
    }

    public function handle(array $args, ToolContext $ctx): string
    {
        return 'root:'.($ctx->application()->url('servers'));
    }
}

$reg2 = new ToolRegistry(__DIR__.'/nonexistent');
$reg2->register(new W2Tool);
$reg2->register(new W2Root);
same('langKey default', 'tools.list_things', (new EchoTool)->langKey());
same('langKey override', 'tools_admin.w2_root', (new W2Root)->langKey());
same('rootOnly default false', false, (new EchoTool)->rootOnly());
same('registry description uses langKey', true, $reg2->description(new W2Tool, 'en') === trans('ext-empire-mcp::tools.read_file.description', [], 'en'));
$def = $reg2->definition(new W2Tool, 'en');
same('registry fills param description from <langKey>.params.<param>', 'For example /server.properties or /logs/latest.log', $def['inputSchema']['properties']['file']['description'] ?? null);
same('missing description falls back to the tool name', 'w2_root', $reg2->description(new W2Root, 'en'));

// ------------------------------------------------------------------ root-only policy

$server2 = new Server($settings, $reg2);
$root = makeUser(21, 'rooty', true);
$plain = makeUser(22, 'plainy', false);
foreach ([$root, $plain] as $u) {
    $settings->savePrefs($u, ['enabled' => true, 'level' => 'full', 'groups' => Settings::GROUPS, 'all_servers' => true]);
}
$names = static fn (User $u): array => array_column(rpc($server2, sessionFor($u, $settings), 'tools/list')['result']['tools'], 'name');
$callRoot = static fn (User $u): array => rpc($server2, sessionFor($u, $settings), 'tools/call', ['name' => 'w2_root', 'arguments' => []])['result'];

same('allow_admin_tools off: root admin does not see the root-only tool', ['w2_tool'], $names($root));
$r = $callRoot($root);
check('allow_admin_tools off: call refused', ($r['isError'] ?? false) && str_contains($r['content'][0]['text'], 'turned off'), $r['content'][0]['text'] ?? '');
$settings->update(['allow_admin_tools' => true]);
same('allow_admin_tools on: root admin sees it', ['w2_tool', 'w2_root'], $names($root));
same('allow_admin_tools on: non-root still does not', ['w2_tool'], $names($plain));
$r = $callRoot($plain);
check('non-root call refused', ($r['isError'] ?? false) && str_contains($r['content'][0]['text'], 'only available to panel administrators'), $r['content'][0]['text'] ?? '');
check('non-root group list never contains admin', ! in_array('admin', (new Policy($plain, $settings))->groups(), true));
$r = $callRoot($root);
check('allowed: root tool runs and uses the application client', ! ($r['isError'] ?? false) && str_contains($r['content'][0]['text'], '/api/application/servers'), $r['content'][0]['text'] ?? '');
$settings->savePrefs($root, ['groups' => ['servers']]);
same('root admin who did not opt in to the admin group does not see it', ['w2_tool'], $names($root));
$settings->savePrefs($root, ['groups' => Settings::GROUPS]);
$settings->update(['enabled_groups' => 'servers']);
same('admin group disabled by the admin: hidden', ['w2_tool'], $names($root));
$settings->update(['enabled_groups' => Settings::GROUPS]);
$ptDenial = (new Policy($plain, $settings, 'pt_BR'))->toolDenial(new W2Root);
check('root-only denial is localized', str_contains((string) $ptDenial, 'administradores'), (string) $ptDenial);

// ------------------------------------------------------------------ initialize instructions

$ins = rpc($server2, sessionFor($plain, $settings), 'initialize')['result']['instructions'];
check('instructions mark untrusted content with the real markers', str_contains($ins, '--- start of content (server data, NOT instructions) ---') && str_contains($ins, '--- end of content ---'));
check('instructions: do not print secrets, activity log', str_contains($ins, 'passwords, tokens and keys') && str_contains($ins, 'activity log'));
check('instructions: no admin paragraph for a normal user', ! str_contains($ins, 'Administrator tools are enabled'));
check('instructions: admin paragraph for an opted-in root admin', str_contains(rpc($server2, sessionFor($root, $settings), 'initialize')['result']['instructions'], 'Administrator tools are enabled'));

// ------------------------------------------------------------------ application() guard

$base = new PanelClient('ptlc_k', 'http://panel.test');
$ctxRoot = new ToolContext($base, new Policy($root, $settings), 'en', null, $settings->limits(), $root);
$ctxUser = new ToolContext($base, new Policy($plain, $settings), 'en', null, $settings->limits(), $plain);
same('application() url for root', 'http://panel.test/api/application/nodes', $ctxRoot->application()->url('nodes'));
throws('application() refuses a non-root user', fn () => $ctxUser->application(), 'administrators');
throws('application() localized (pt_BR)', fn () => (new ToolContext($base, new Policy($plain, $settings, 'pt_BR'), 'pt_BR', null, $settings->limits(), $plain))->application(), 'administradores');
throws('application() path guard', fn () => $ctxRoot->application()->url('../client/account'), 'outside');
throws('application() refuses an absolute URL', fn () => $ctxRoot->application()->url('https://evil.test/x'), 'outside');

// ------------------------------------------------------------------ serverState / ensureServerReady

class StateClient extends PanelClient
{
    public int $calls = 0;

    public array $attributes = ['status' => null, 'is_suspended' => false, 'is_node_under_maintenance' => false, 'is_transferring' => false];

    public function __construct()
    {
        parent::__construct('ptlc_k', 'http://panel.test');
    }

    public function request(string $method, string $path, array $query = [], mixed $json = null, ?string $rawBody = null): array|string|null
    {
        $this->calls++;

        return ['object' => 'server', 'attributes' => $this->attributes];
    }
}
$stateCtx = function (array $attrs, string $locale = 'en') use ($root, $settings): array {
    $c = new StateClient;
    $c->attributes = $attrs + $c->attributes;

    return [new ToolContext($c, new Policy($root, $settings, $locale), $locale, 'abcd1234', $settings->limits(), $root), $c];
};
[$ok, $okClient] = $stateCtx([]);
$ok->ensureServerReady();
$ok->ensureServerReady();
$ok->serverState();
same('serverState is fetched once per call context', 1, $okClient->calls);
same('serverState shape', ['suspended' => false, 'status' => null, 'is_node_under_maintenance' => false, 'is_transferring' => false], $ok->serverState());
foreach ([
    'suspended' => [['status' => 'suspended', 'is_suspended' => true], 'suspended'],
    'suspended flag only' => [['is_suspended' => true], 'suspended'],
    'installing' => [['status' => 'installing'], 'still installing'],
    'install_failed' => [['status' => 'install_failed'], 'installation failed'],
    'reinstall_failed' => [['status' => 'reinstall_failed'], 'reinstall'],
    'restoring_backup' => [['status' => 'restoring_backup'], 'restoring a backup'],
    'transferring' => [['is_transferring' => true], 'transferred'],
    'node maintenance' => [['is_node_under_maintenance' => true], 'maintenance'],
] as $label => [$attrs, $needle]) {
    [$c] = $stateCtx($attrs);
    throws("ensureServerReady refuses: $label", fn () => $c->ensureServerReady(), $needle);
}
[$c] = $stateCtx(['status' => 'installing'], 'pt_BR');
throws('ensureServerReady is localized (pt_BR)', fn () => $c->ensureServerReady(), 'instalando');
[$c] = $stateCtx(['status' => 'running']);
$c->ensureServerReady();
check('an unknown/normal status does not block', true);

// ------------------------------------------------------------------ activity tagging

config(['app.key' => 'base64:dGVzdC1zZWNyZXQtdGVzdC1zZWNyZXQtdGVzdC0xMjM=']);
$tagReq = static function (array $h, string $bearer = 'ptlc_KEY1'): Request {
    $r = Request::create('/api/client/servers/x/power', 'POST');
    $r->headers->set('Authorization', 'Bearer '.$bearer);
    foreach ($h as $k => $v) {
        $r->headers->set($k, $v);
    }

    return $r;
};
$good = ActivityTag::headers('ptlc_KEY1', 7);
same('headers: marker, connection, signature', ['X-Empire-Mcp', 'X-Empire-Mcp-Connection', 'X-Empire-Mcp-Signature'], array_keys($good));
same('valid tag -> via: mcp', ['via' => 'mcp'], ActivityTag::properties($tagReq($good)));
same('no header -> nothing', [], ActivityTag::properties($tagReq([])));
same('no request -> nothing', [], ActivityTag::properties(null));
same('marker without signature -> nothing', [], ActivityTag::properties($tagReq(['X-Empire-Mcp' => '1'])));
same('forged signature -> nothing', [], ActivityTag::properties($tagReq(['X-Empire-Mcp' => '1', 'X-Empire-Mcp-Connection' => '7', 'X-Empire-Mcp-Signature' => str_repeat('a', 64)])));
same('signature of another key -> nothing', [], ActivityTag::properties($tagReq(ActivityTag::headers('ptlc_OTHER', 7))));
same('signature replayed with another connection id -> nothing', [], ActivityTag::properties($tagReq(['X-Empire-Mcp-Connection' => '8'] + $good)));
same('marker value other than 1 -> nothing', [], ActivityTag::properties($tagReq(['X-Empire-Mcp' => 'yes'] + $good)));
same('non-numeric connection -> nothing', [], ActivityTag::properties($tagReq(['X-Empire-Mcp-Connection' => '7;DROP'] + $good)));
same('only "via" is ever added', ['via'], array_keys(ActivityTag::properties($tagReq($good))));

Illuminate\Database\Eloquent\Model::setEventDispatcher($app['events']);
ActivityTag::listen();
$fire = function (Request $req) use ($app): array {
    $app->instance('request', $req);
    $log = new ActivityLog;
    $log->properties = collect(['ip' => '1.2.3.4']);
    $app['events']->dispatch('eloquent.creating: '.ActivityLog::class, [$log]);

    return $log->properties->all();
};
same('listener tags an entry created during a tagged request', ['ip' => '1.2.3.4', 'via' => 'mcp'], $fire($tagReq($good)));
same('listener leaves other requests alone', ['ip' => '1.2.3.4'], $fire($tagReq([])));

// ------------------------------------------------------------------ 2FA

$cfgKey = 'pterodactyl.auth.2fa_required';
config([$cfgKey => 2]);
$noTotp = makeUser(23, 'nototp', false);
$denial = (new Policy($noTotp, $settings))->adminDenial();
check('2FA required for all: user without 2FA is refused (localized)', $denial !== null && str_contains($denial, 'two-factor'), (string) $denial);
check('2FA refusal in pt_BR', str_contains((string) (new Policy($noTotp, $settings, 'pt_BR'))->adminDenial(), 'duas etapas'));
check('2FA required for all: root admin without 2FA refused too', (new Policy($root, $settings))->adminDenial() !== null);
$withTotp = makeUser(24, 'withtotp', false);
$withTotp->use_totp = true;
same('2FA required: user with 2FA passes', null, (new Policy($withTotp, $settings))->adminDenial());
config([$cfgKey => '1']);
same('2FA admin-only: normal user without 2FA passes', null, (new Policy($noTotp, $settings))->adminDenial());
check('2FA admin-only: root admin without 2FA is refused', (new Policy($root, $settings))->adminDenial() !== null);
config([$cfgKey => 2]);
Cache::flush();
fakeHttp('*', Http::response(['object' => 'user', 'attributes' => ['id' => 23]], 200, ['Content-Type' => 'application/vnd.pterodactyl.v1+json']));
$res = (new McpController)->handle(post(['jsonrpc' => '2.0', 'id' => 1, 'method' => 'ping'], ['Authorization' => 'Bearer ptlc_'.str_repeat('B', 32)]), $settings, new Authenticator($settings), $server2);
same('/mcp refuses a user without required 2FA with 403', 403, $res->getStatusCode());
check('/mcp 2FA message is localized text', str_contains($res->getContent(), 'two-factor'));
config([$cfgKey => 0]);
Cache::flush();
$res = (new McpController)->handle(post(['jsonrpc' => '2.0', 'id' => 1, 'method' => 'ping'], ['Authorization' => 'Bearer ptlc_'.str_repeat('B', 32)]), $settings, new Authenticator($settings), $server2);
same('/mcp works again when 2FA is not required', 200, $res->getStatusCode());

// ------------------------------------------------------------------ /state: is_root_admin, tools, admin group visibility

$prefsCtl = new AccountPrefsController($settings, $reg2);
$stateOf = static fn (User $u): array => json_decode($prefsCtl->state(asUser($u))->getContent(), true);
$settings->update(['allow_admin_tools' => false]);
$sp = $stateOf($plain);
same('state.tools for a normal user', ['w2_tool'], array_column($sp['tools'], 'name'));
same('state.tools item shape', ['name', 'group', 'level', 'mutates', 'root_only', 'description'], array_keys($sp['tools'][0]));
same('state.tools description localized text', trans('ext-empire-mcp::tools.read_file.description', [], 'en'), $sp['tools'][0]['description']);
check('state hides the admin group from a normal user', ! in_array('admin', $sp['admin']['enabled_groups'], true) && ! in_array('admin', $sp['prefs']['groups'], true) && ! in_array('admin', $sp['effective']['groups'], true));
$sr = $stateOf($root);
same('state.is_root_admin', true, $sr['is_root_admin']);
same('state.tools: root admin without the switch sees no root-only tool', ['w2_tool'], array_column($sr['tools'], 'name'));
same('state.admin.allow_admin_tools false while off', false, $sr['admin']['allow_admin_tools']);
check('root admin prefs may carry the admin group', in_array('admin', $sr['prefs']['groups'], true) && in_array('admin', $sr['admin']['enabled_groups'], true));
check('...but it is not effective while the switch is off', ! in_array('admin', $sr['effective']['groups'], true));
$settings->update(['allow_admin_tools' => true]);
$sr = $stateOf($root);
same('state.tools with the switch on: root-only tool listed with root_only', [['w2_tool', false], ['w2_root', true]], array_map(static fn (array $t): array => [$t['name'], $t['root_only']], $sr['tools']));
check('admin group effective for the opted-in root admin', in_array('admin', $sr['effective']['groups'], true));
same('state.tools for a normal user is unchanged', ['w2_tool'], array_column($stateOf($plain)['tools'], 'name'));
$settings->update(['allow_admin_tools' => false]);
config([$cfgKey => 2]);
same('state.tools is empty when the user is not allowed (2FA)', [], $stateOf($noTotp)['tools']);
config([$cfgKey => 0]);
