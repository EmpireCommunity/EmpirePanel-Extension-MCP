<?php

/*
 * Boots the real panel application (in-memory sqlite) and loads this extension the way the panel loads an enabled
 * extension: a package directory with `extension.json`, a row in `extensions`, and the panel's own
 * ExtensionProviderLoader registering the provider. Then checks that the routes exist and answer.
 *
 *   docker run --rm --network none --entrypoint php -v <repo>:/ext -w /ext \
 *       ghcr.io/pterodactyl/panel:v2.0.0-beta.4 tests/Integration/boot.php
 *
 * Uses dist/ when it exists, otherwise a placeholder entry file. Exit code 0 = everything passed.
 */

declare(strict_types=1);

$work = sys_get_temp_dir().'/empire-mcp-boot-'.bin2hex(random_bytes(4));
mkdir($work.'/empire-mcp', 0777, true);

foreach ([
    'APP_ENV' => 'local', 'APP_DEBUG' => 'false', 'APP_KEY' => 'base64:'.base64_encode(random_bytes(32)), 'APP_URL' => 'https://panel.test',
    'DB_CONNECTION' => 'sqlite', 'DB_DATABASE' => ':memory:', 'CACHE_STORE' => 'array', 'CACHE_DRIVER' => 'array',
    'SESSION_DRIVER' => 'array', 'QUEUE_CONNECTION' => 'sync', 'LOG_CHANNEL' => 'stderr',
    'PTERODACTYL_EXTENSIONS_ENABLED' => 'true', 'PTERODACTYL_EXTENSIONS_DIRECTORY' => $work,
] as $k => $v) {
    putenv("$k=$v");
    $_ENV[$k] = $_SERVER[$k] = $v;
}

// The package as installed: runtime files only (what p:extension:pack ships).
$src = dirname(__DIR__, 2);
function copyTree(string $from, string $to): void
{
    if (is_file($from)) {
        copy($from, $to);

        return;
    }
    @mkdir($to, 0777, true);
    foreach (scandir($from) ?: [] as $entry) {
        if ($entry !== '.' && $entry !== '..' && ! str_ends_with($entry, '.map')) {
            copyTree("$from/$entry", "$to/$entry");
        }
    }
}
foreach (['extension.json', 'routes', 'database', 'resources', 'src', 'dist'] as $item) {
    if (file_exists("$src/$item")) {
        copyTree("$src/$item", "$work/empire-mcp/$item");
    } elseif ($item === 'dist') {
        // Not built (CI's PHP job): the manifest only needs the entry file to exist, nothing here runs it.
        mkdir("$work/empire-mcp/dist");
        file_put_contents("$work/empire-mcp/dist/client.js", "// placeholder: frontend not built for this test\n");
    } else {
        fwrite(STDERR, "missing $item\n");
        exit(2);
    }
}

require '/app/vendor/autoload.php';

use Illuminate\Contracts\Console\Kernel;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use Pterodactyl\Models\Extension;
use Pterodactyl\Services\Extensions\ExtensionProviderLoader;
use Pterodactyl\Services\Extensions\ExtensionRepository;

$app = require '/app/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

$pass = 0;
$fail = 0;
function check(string $name, bool $ok, mixed $detail = null): void
{
    global $pass, $fail;
    if ($ok) {
        $pass++;
        echo "  ok   $name\n";
    } else {
        $fail++;
        echo "  FAIL $name".($detail !== null ? ' :: '.(is_string($detail) ? $detail : json_encode($detail)) : '')."\n";
    }
}

// The panel's full migration set refuses to run on a fresh sqlite (it requires the 1.x history), so create only what
// extensions need: the extension tables from the panel's own migrations, then this extension's.
Schema::create('users', function ($t): void {
    $t->increments('id');
    $t->string('uuid')->nullable();
    $t->string('username');
    $t->string('email');
    $t->string('password')->nullable();
    $t->string('language')->default('en');
    $t->boolean('root_admin')->default(false);
    $t->string('external_id')->nullable();
    $t->boolean('use_totp')->default(false);
    $t->text('totp_secret')->nullable();
    $t->string('avatar')->nullable();
    $t->timestamps();
});
// Tables the extension-settings foreign keys and the account's accessible-servers query point at (columns the tests need only).
foreach (['nodes', 'eggs', 'locations', 'mounts', 'database_hosts'] as $table) {
    Schema::create($table, function ($t): void {
        $t->increments('id');
    });
}
Schema::create('servers', function ($t): void {
    $t->increments('id');
    $t->string('uuid')->nullable();
    $t->string('uuidShort', 8)->nullable();
    $t->string('name')->nullable();
    $t->unsignedInteger('owner_id');
});
Schema::create('subusers', function ($t): void {
    $t->increments('id');
    $t->unsignedInteger('user_id');
    $t->unsignedInteger('server_id');
});
foreach (glob('/app/database/migrations/*extension*') ?: [] as $migration) {
    Artisan::call('migrate', ['--force' => true, '--realpath' => true, '--path' => $migration]);
}
check('panel extension tables exist', Schema::hasTable('extensions') && Schema::hasTable('extension_settings'));

$repository = $app->make(ExtensionRepository::class);
$repository->flushDiscovery();
$manifest = $repository->discovered()->get('empire-mcp');
check('the panel discovers and validates the manifest', $manifest !== null, $repository->discoveryErrors());
Extension::query()->create(['identifier' => 'empire-mcp', 'version' => $manifest?->version ?? '0', 'enabled' => true]);
$repository->flushDiscovery();
$enabled = $repository->enabled();
check('the extension counts as enabled and compatible with this panel', $enabled->has('empire-mcp'));

$app->make(ExtensionProviderLoader::class)->registerProviders($enabled);
$errors = Extension::query()->where('identifier', 'empire-mcp')->value('error');
check('the provider registered and booted without an error', $errors === null, $errors);

// This extension's own migrations (the panel runs them on `--enable`).
Artisan::call('migrate', ['--force' => true, '--realpath' => true, '--path' => "$work/empire-mcp/database/migrations"]);
check('the extension migrations created their tables', Schema::hasTable('ext_empire_mcp_audit') && Schema::hasTable('ext_empire_mcp_connections') && Schema::hasTable('ext_empire_mcp_clients') && Schema::hasTable('ext_empire_mcp_tokens'));

// ---- routes -----------------------------------------------------------------------------------
$routes = [];
foreach (Route::getRoutes()->getRoutes() as $route) {
    foreach ($route->methods() as $method) {
        $routes[] = $method.' /'.ltrim($route->uri(), '/');
    }
}
foreach ([
    'POST /mcp', 'GET /mcp', 'DELETE /mcp',
    'GET /mcp/.well-known/oauth-protected-resource', 'GET /mcp/.well-known/oauth-authorization-server', 'GET /mcp/.well-known/openid-configuration',
    'POST /mcp/oauth/register', 'POST /mcp/oauth/token', 'POST /mcp/oauth/revoke', 'GET /mcp/oauth/authorize',
    'GET /api/client/extensions/empire-mcp/state', 'PUT /api/client/extensions/empire-mcp/prefs', 'GET /api/client/extensions/empire-mcp/audit',
    'GET /api/client/extensions/empire-mcp/connections', 'GET /api/client/extensions/empire-mcp/messages',
    'GET /api/admin/extensions/empire-mcp/config', 'PUT /api/admin/extensions/empire-mcp/config', 'GET /api/admin/extensions/empire-mcp/overview',
    'GET /api/admin/extensions/empire-mcp/connections',
] as $expected) {
    check("route registered: $expected", in_array($expected, $routes, true));
}

function call(string $method, string $uri, array $headers = [], ?string $body = null): array
{
    global $app;
    $server = ['HTTP_ACCEPT' => 'application/json', 'REMOTE_ADDR' => '203.0.113.9'] + $headers;
    $response = $app->handle(Request::create($uri, $method, [], [], [], $server, $body));

    return ['status' => $response->getStatusCode(), 'json' => json_decode((string) $response->getContent(), true), 'headers' => $response->headers, 'raw' => (string) $response->getContent()];
}

// ---- behaviour --------------------------------------------------------------------------------
$r = call('POST', '/mcp', ['CONTENT_TYPE' => 'application/json'], '{"jsonrpc":"2.0","id":1,"method":"ping"}');
check('POST /mcp without a bearer token -> 401', $r['status'] === 401, $r['status']);
$challenge = (string) $r['headers']->get('WWW-Authenticate');
check('401 carries WWW-Authenticate with the resource metadata URL', str_starts_with($challenge, 'Bearer') && str_contains($challenge, 'resource_metadata="https://panel.test/mcp/.well-known/oauth-protected-resource"'), $challenge);

$r = call('POST', '/mcp', ['CONTENT_TYPE' => 'application/json', 'HTTP_AUTHORIZATION' => 'Bearer emcp_at_notarealtoken'], '{"jsonrpc":"2.0","id":1,"method":"ping"}');
check('POST /mcp with an unknown token -> 401 invalid_token', $r['status'] === 401 && str_contains((string) $r['headers']->get('WWW-Authenticate'), 'invalid_token'), [$r['status'], (string) $r['headers']->get('WWW-Authenticate')]);

$r = call('GET', '/mcp');
check('GET /mcp -> 405 with Allow: POST', $r['status'] === 405 && str_contains((string) $r['headers']->get('Allow'), 'POST'), [$r['status'], (string) $r['headers']->get('Allow')]);

$r = call('GET', '/mcp/.well-known/oauth-protected-resource');
check('protected resource metadata', $r['status'] === 200 && ($r['json']['resource'] ?? null) === 'https://panel.test/mcp' && ($r['json']['authorization_servers'] ?? null) === ['https://panel.test/mcp'], $r['json']);

$r = call('GET', '/mcp/.well-known/oauth-authorization-server');
check('authorization server metadata', $r['status'] === 200 && ($r['json']['code_challenge_methods_supported'] ?? null) === ['S256'] && ($r['json']['token_endpoint'] ?? null) === 'https://panel.test/mcp/oauth/token', $r['json']);

$r = call('POST', '/mcp/oauth/register', ['CONTENT_TYPE' => 'application/json'], json_encode(['client_name' => 'Boot test', 'redirect_uris' => ['http://127.0.0.1:8123/cb'], 'token_endpoint_auth_method' => 'none']));
check('dynamic client registration works without CSRF or session', $r['status'] === 201 && isset($r['json']['client_id']), [$r['status'], $r['raw']]);

foreach (['GET /api/client/extensions/empire-mcp/state', 'PUT /api/client/extensions/empire-mcp/prefs', 'GET /api/client/extensions/empire-mcp/connections', 'GET /api/client/extensions/empire-mcp/messages'] as $route) {
    [$method, $uri] = explode(' ', $route);
    $r = call($method, $uri);
    check("$route without authentication -> 401", $r['status'] === 401, $r['status']);
}
foreach (['GET /api/admin/extensions/empire-mcp/config', 'GET /api/admin/extensions/empire-mcp/overview'] as $route) {
    [$method, $uri] = explode(' ', $route);
    $r = call($method, $uri);
    check("$route without authentication -> 401", $r['status'] === 401, $r['status']);
}

// ---- authenticated API shapes (what the frontend consumes) ----------------------------------------
$admin = Pterodactyl\Models\User::query()->forceCreate(['uuid' => (string) Illuminate\Support\Str::uuid(), 'username' => 'boot-admin', 'email' => 'admin@example.test', 'language' => 'en', 'root_admin' => true]);
$plain = Pterodactyl\Models\User::query()->forceCreate(['uuid' => (string) Illuminate\Support\Str::uuid(), 'username' => 'boot-user', 'email' => 'user@example.test', 'language' => 'pt', 'root_admin' => false]);
function actAs(Pterodactyl\Models\User $user): void
{
    // A browser session (what the SPA uses): the user plus a transient token, set on the guard the panel's routes use.
    $user->withAccessToken(new Laravel\Sanctum\TransientToken);
    Illuminate\Support\Facades\Auth::guard('sanctum')->setUser($user);
    Illuminate\Support\Facades\Auth::shouldUse('sanctum');
}
function put(string $uri, array $data): array
{
    return call('PUT', $uri, ['CONTENT_TYPE' => 'application/json'], json_encode($data));
}

actAs($admin);
$r = call('GET', '/api/admin/extensions/empire-mcp/config');
check('admin GET /config shape', $r['status'] === 200 && count($r['json']['settings'] ?? []) === 22 && in_array('admin', $r['json']['groups'] ?? [], true) && ($r['json']['settings']['allow_admin_tools'] ?? null) === false && ($r['json']['settings']['notify_on_connect'] ?? null) === true && ($r['json']['groups'] ?? null) === EmpireMcp\Support\Settings::GROUPS && ($r['json']['levels'] ?? null) === ['read', 'standard', 'full'] && ($r['json']['access_modes'] ?? null) === ['all', 'listed', 'admins'] && is_array($r['json']['settings']['enabled_groups'] ?? null), [$r['status'], array_keys($r['json']['settings'] ?? [])]);
$r = put('/api/admin/extensions/empire-mcp/config', ['enabled_groups' => ['servers', 'files'], 'access_mode' => 'listed', 'allowed_users' => 'boot-user']);
check('admin PUT /config accepts a list of groups', $r['status'] === 200 && ($r['json']['settings']['enabled_groups'] ?? null) === ['servers', 'files'] && $r['json']['settings']['access_mode'] === 'listed', [$r['status'], $r['raw']]);
$r = put('/api/admin/extensions/empire-mcp/config', ['enabled_groups' => 'servers,power']);
check('admin PUT /config accepts CSV groups', $r['status'] === 200 && ($r['json']['settings']['enabled_groups'] ?? null) === ['servers', 'power'], [$r['status'], $r['raw']]);
$r = put('/api/admin/extensions/empire-mcp/config', ['enabled_groups' => ['servers', 'bogus']]);
check('admin PUT /config rejects unknown groups with 422', $r['status'] === 422, [$r['status'], $r['raw']]);
$r = put('/api/admin/extensions/empire-mcp/config', ['enabled_groups' => EmpireMcp\Support\Settings::GROUPS, 'access_mode' => 'listed', 'allowed_users' => 'boot-user']);
$r = call('GET', '/api/admin/extensions/empire-mcp/overview');
check('admin GET /overview shape', $r['status'] === 200 && ($r['json']['days'] ?? null) === 30 && isset($r['json']['totals']['calls'], $r['json']['totals']['errors'], $r['json']['totals']['active_users']) && is_array($r['json']['per_day'] ?? null) && is_array($r['json']['per_tool'] ?? null) && is_array($r['json']['per_user'] ?? null), [$r['status'], $r['raw']]);
$r = call('GET', '/api/admin/extensions/empire-mcp/connections?page=1&per_page=10');
check('admin GET /connections shape', $r['status'] === 200 && ($r['json']['data'] ?? null) === [] && ($r['json']['meta'] ?? null) === ['page' => 1, 'per_page' => 10, 'total' => 0, 'last_page' => 1], [$r['status'], $r['raw']]);

actAs($plain);
$r = call('GET', '/api/admin/extensions/empire-mcp/config');
check('a non-admin is refused on the admin API', in_array($r['status'], [401, 403, 404], true), $r['status']);
$r = call('GET', '/api/client/extensions/empire-mcp/state');
check('client GET /state: listed user passes, shape matches', $r['status'] === 200 && $r['json']['allowed'] === true && ($r['json']['reason'] ?? null) === null && isset($r['json']['effective']['level'], $r['json']['effective']['groups'], $r['json']['admin']['max_level'], $r['json']['prefs']['all_servers']) && $r['json']['mcp_url'] === 'https://panel.test/mcp' && is_array($r['json']['servers'] ?? null) && is_string($r['json']['prompt'] ?? null), [$r['status'], $r['raw']]);
$r = put('/api/client/extensions/empire-mcp/prefs', ['level' => 'read']);
check('client PUT /prefs takes a partial change and returns {prefs, effective}', $r['status'] === 200 && $r['json']['prefs']['level'] === 'read' && $r['json']['effective']['level'] === 'read' && $r['json']['prefs']['all_servers'] === true, [$r['status'], $r['raw']]);
$r = call('GET', '/api/client/extensions/empire-mcp/audit');
check('client GET /audit -> {data: []}', $r['status'] === 200 && ($r['json'] ?? null) === ['data' => []], [$r['status'], $r['raw']]);
$r = call('GET', '/api/client/extensions/empire-mcp/messages');
$ptRaw = require dirname(__DIR__, 2).'/resources/lang/pt/messages.php';
check('client GET /messages: pt user gets the pt strings, flat dotted keys, private cache + ETag', $r['status'] === 200 && ($r['json']['locale'] ?? null) === 'pt' && ($r['json']['messages']['account.title'] ?? null) === $ptRaw['account']['title'] && $r['json']['messages']['account.title'] !== (require dirname(__DIR__, 2).'/resources/lang/en/messages.php')['account']['title'] && str_contains((string) $r['headers']->get('Cache-Control'), 'private') && str_contains((string) $r['headers']->get('Cache-Control'), 'max-age=300') && str_starts_with((string) $r['headers']->get('ETag'), '"'), [$r['status'], substr($r['raw'], 0, 300)]);
$etag = (string) $r['headers']->get('ETag');
$r304 = call('GET', '/api/client/extensions/empire-mcp/messages', ['HTTP_IF_NONE_MATCH' => $etag]);
check('client GET /messages: If-None-Match -> 304', $r304['status'] === 304 && $r304['raw'] === '', [$r304['status']]);
$r = call('GET', '/api/client/extensions/empire-mcp/connections');
check('client GET /connections -> bare array', $r['status'] === 200 && $r['json'] === [], [$r['status'], $r['raw']]);
// Root administrators always pass every access mode, `listed` included (they are not on the list here).
actAs($admin);
$r = call('GET', '/api/client/extensions/empire-mcp/state');
check('client GET /state: a root admin passes in listed mode without being listed', $r['status'] === 200 && $r['json']['allowed'] === true, [$r['status'], $r['raw']]);
put('/api/admin/extensions/empire-mcp/config', ['access_mode' => 'admins']);
actAs($plain);
$r = call('GET', '/api/client/extensions/empire-mcp/state');
check('client GET /state: non-admin in admins mode -> allowed=false with a (pt) reason', $r['status'] === 200 && $r['json']['allowed'] === false && is_string($r['json']['reason'] ?? null) && $r['json']['reason'] !== '', [$r['status'], $r['raw']]);

// ---- wave 2 core: is_root_admin, tools, admin group, 2FA, activity tag --------------------------
actAs($admin);
put('/api/admin/extensions/empire-mcp/config', ['access_mode' => 'all', 'allow_admin_tools' => true, 'notify_on_connect' => false]);
$r = call('GET', '/api/admin/extensions/empire-mcp/config');
check('admin /config returns and accepts allow_admin_tools and notify_on_connect', ($r['json']['settings']['allow_admin_tools'] ?? null) === true && ($r['json']['settings']['notify_on_connect'] ?? null) === false, $r['raw']);
$rootOnly = array_values(array_filter(array_keys(array_filter($app->make(EmpireMcp\Mcp\ToolRegistry::class)->all(), static fn ($t): bool => $t->rootOnly()))));
actAs($plain);
$r = put('/api/client/extensions/empire-mcp/prefs', ['groups' => ['servers', 'admin']]);
check('non-root PUT /prefs strips the admin group', $r['status'] === 200 && ! in_array('admin', $r['json']['prefs']['groups'] ?? [], true) && in_array('servers', $r['json']['prefs']['groups'] ?? [], true), [$r['status'], $r['raw']]);
$r = call('GET', '/api/client/extensions/empire-mcp/state');
check('state: is_root_admin false, tools array without root-only tools', ($r['json']['is_root_admin'] ?? null) === false && is_array($r['json']['tools'] ?? null) && array_filter($r['json']['tools'], static fn ($t): bool => $t['root_only']) === [], [$r['status'], $r['raw']]);
check('state: tools carry name, group, level, mutates, root_only, description', $r['json']['tools'] !== [] && array_keys($r['json']['tools'][0]) === ['name', 'group', 'level', 'mutates', 'root_only', 'description'], $r['json']['tools'][0] ?? null);
actAs($admin);
$r = put('/api/client/extensions/empire-mcp/prefs', ['level' => 'full', 'groups' => EmpireMcp\Support\Settings::GROUPS]);
check('root admin PUT /prefs keeps the admin group', in_array('admin', $r['json']['prefs']['groups'] ?? [], true) && in_array('admin', $r['json']['effective']['groups'] ?? [], true), [$r['status'], $r['raw']]);
$r = call('GET', '/api/client/extensions/empire-mcp/state');
$listedRoot = array_values(array_filter($r['json']['tools'] ?? [], static fn ($t): bool => $t['root_only']));
check('state: root admin with allow_admin_tools sees every root-only tool', ($r['json']['is_root_admin'] ?? null) === true && count($listedRoot) === count($rootOnly), [count($listedRoot), count($rootOnly)]);
config(['pterodactyl.auth.2fa_required' => 2]);
// (The panel's own middleware already blocks its API for such users, so the policy is checked directly.)
$denial = (new EmpireMcp\Support\Policy($plain, $app->make(EmpireMcp\Support\Settings::class), 'pt'))->adminDenial();
check('2FA required and missing: MCP access refused with a localized reason', is_string($denial) && str_contains($denial, 'duas etapas'), $denial);
config(['pterodactyl.auth.2fa_required' => 0]);
actAs($admin);
put('/api/admin/extensions/empire-mcp/config', ['access_mode' => 'admins', 'allow_admin_tools' => false, 'notify_on_connect' => true]);
// The provider registered the activity-tag listener: a tagged loopback request marks the entries it creates.
config(['app.key' => 'base64:dGVzdC1zZWNyZXQtdGVzdC1zZWNyZXQtdGVzdC0xMjM=']);
$tagReq = Request::create('/api/client/servers/x/power', 'POST');
$tagReq->headers->set('Authorization', 'Bearer ptlc_BOOTKEY');
foreach (EmpireMcp\Support\ActivityTag::headers('ptlc_BOOTKEY', 3) as $h => $v) {
    $tagReq->headers->set($h, $v);
}
$app->instance('request', $tagReq);
$log = new Pterodactyl\Models\ActivityLog;
$log->properties = collect(['a' => 1]);
Pterodactyl\Models\ActivityLog::getEventDispatcher()->dispatch('eloquent.creating: '.Pterodactyl\Models\ActivityLog::class, [$log]);
check('the provider tags activity entries of a signed MCP request with via: mcp', $log->properties->all() === ['a' => 1, 'via' => 'mcp'], $log->properties->all());

// The registered admin settings are reachable through the panel's registry (defaults).
$settings = $app->make(EmpireMcp\Support\Settings::class);
check('admin settings are registered with the panel', $app->make(Pterodactyl\Services\Extensions\ExtensionSettingsRegistry::class)->get('empire-mcp') !== null);
check('safe default access_mode is admins', $settings->accessMode() === 'admins');
check('translations are loaded under the extension namespace', trans('ext-empire-mcp::messages.common.copy') === 'Copy');

echo "\n$pass passed, $fail failed\n";

// Clean up the temporary package copy.
exec('rm -rf '.escapeshellarg($work));
exit($fail === 0 ? 0 : 1);
