<?php

/*
 * End-to-end test of the OAuth server against an in-memory SQLite database, booting the real panel
 * application. Run it inside the panel image:
 *
 *   docker run --rm --network none -v <repo>:/ext -w /app ghcr.io/pterodactyl/panel:v2.0.0-beta.4 php /ext/tests/OAuth/oauth-flow.php
 *
 * It needs no MySQL/Redis. The panel's account-API-key actions are replaced by tiny fakes that only touch
 * the api_keys table (the real ones also write activity logs).
 */

declare(strict_types=1);

foreach ([
    'APP_ENV' => 'local', 'APP_KEY' => 'base64:'.base64_encode(random_bytes(32)), 'APP_URL' => 'https://panel.test',
    'DB_CONNECTION' => 'sqlite', 'DB_DATABASE' => ':memory:', 'CACHE_STORE' => 'array', 'SESSION_DRIVER' => 'array',
    'QUEUE_CONNECTION' => 'sync', 'PTERODACTYL_EXTENSIONS_ENABLED' => 'false',
] as $k => $v) {
    putenv("$k=$v");
    $_ENV[$k] = $_SERVER[$k] = $v;
}

require '/app/vendor/autoload.php';
spl_autoload_register(static function (string $class): void {
    if (str_starts_with($class, 'EmpireMcp\\')) {
        $file = '/ext/src/'.str_replace('\\', '/', substr($class, 10)).'.php';
        if (is_file($file)) {
            require $file;
        }
    }
});

use EmpireMcp\Http\Controllers\AccountConnectionsController;
use EmpireMcp\Http\Controllers\AdminConnectionsController;
use EmpireMcp\Http\Controllers\OAuthRequestController;
use EmpireMcp\OAuth\ConnectionManager;
use EmpireMcp\OAuth\PendingRequests;
use EmpireMcp\OAuth\RedirectUris;
use EmpireMcp\OAuth\TokenResolver;
use EmpireMcp\OAuth\Tokens;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use Laravel\Sanctum\TransientToken;
use Pterodactyl\Contracts\Api\CreatesAccountApiKeys;
use Pterodactyl\Contracts\Api\DeletesApiKeys;
use Pterodactyl\Extensions\Laravel\Sanctum\NewAccessToken;
use Pterodactyl\Models\ApiKey;
use Pterodactyl\Models\User;
use Pterodactyl\Services\Extensions\ExtensionSettings;
use Symfony\Component\HttpKernel\Exception\HttpException;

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

// ---- schema -----------------------------------------------------------------------------------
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
Schema::create('api_keys', function ($t): void {
    $t->increments('id');
    $t->unsignedInteger('user_id');
    $t->unsignedTinyInteger('key_type')->default(0);
    $t->string('identifier', 16)->nullable()->unique();
    $t->text('token');
    $t->text('allowed_ips')->nullable();
    $t->text('memo')->nullable();
    $t->timestamp('last_used_at')->nullable();
    $t->timestamp('expires_at')->nullable();
    $t->timestamps();
    $t->foreign('user_id')->references('id')->on('users')->cascadeOnDelete();
});
(require '/ext/database/migrations/2026_12_01_000200_create_empire_mcp_oauth_tables.php')->up();
check('migration creates the three tables', Schema::hasTable('ext_empire_mcp_clients') && Schema::hasTable('ext_empire_mcp_connections') && Schema::hasTable('ext_empire_mcp_tokens'));

$app->bind(CreatesAccountApiKeys::class, fn () => new class implements CreatesAccountApiKeys
{
    public function create(User $user, ?string $description, ?array $allowedIps): NewAccessToken
    {
        return $user->createToken($description, $allowedIps);
    }
});
$app->bind(DeletesApiKeys::class, fn () => new class implements DeletesApiKeys
{
    public function delete(ApiKey $key): void
    {
        $key->delete();
    }
});

// AccessGate delegates to core's Policy, which reads Settings. The provider is not booted here, so bind Settings to an
// in-memory store (defaults: enabled, access_mode=admins).
$mem = new class('empire-mcp') extends ExtensionSettings
{
    public array $data = [];

    public function get(string $key, mixed $default = null): mixed
    {
        return array_key_exists($key, $this->data) ? $this->data[$key] : $default;
    }

    public function set(string $key, mixed $value): void
    {
        $this->data[$key] = $value;
    }

    public function setMany(array $values): void
    {
        $this->data = array_replace($this->data, $values);
    }

    public function setManySecrets(array $values, array $secretKeys): void
    {
        $this->setMany($values);
    }
};
$app->instance(EmpireMcp\Support\Settings::class, $coreSettings = new EmpireMcp\Support\Settings($mem));

function makeUser(string $name, bool $admin): User
{
    return User::query()->forceCreate(['uuid' => (string) Illuminate\Support\Str::uuid(), 'username' => $name, 'email' => "$name@example.test", 'language' => 'en', 'root_admin' => $admin]);
}
$app['translator']->addNamespace('ext-empire-mcp', '/ext/resources/lang'); // the provider does this in production
$admin = makeUser('admin', true);
$plain = makeUser('plain', false);

// Real routes file, mounted like the panel does for an extension root prefix (web group + throttle).
Route::middleware(['web', 'throttle:extensions.root'])->prefix('mcp')->group('/ext/routes/root.php');

Route::middleware('web')->post('/_csrf-control', fn () => 'reached');

function call(string $method, string $uri, array $params = [], array $headers = []): array
{
    global $app;
    $request = Request::create($uri, $method, $params, [], [], ['HTTP_ACCEPT' => 'application/json', 'REMOTE_ADDR' => '203.0.113.9'] + $headers);
    $response = $app->handle($request);
    $body = json_decode((string) $response->getContent(), true);

    return ['status' => $response->getStatusCode(), 'json' => $body, 'headers' => $response->headers, 'raw' => (string) $response->getContent()];
}

function b64u(string $s): string
{
    return rtrim(strtr(base64_encode($s), '+/', '-_'), '=');
}

function sessionRequest(User $user, string $method = 'GET'): Request
{
    $r = Request::create('/x', $method);
    $user->withAccessToken(new TransientToken);
    $r->setUserResolver(fn () => $user);

    return $r;
}

function keyRequest(User $user, ApiKey $key, string $method = 'POST'): Request
{
    $r = Request::create('/x', $method);
    $user->withAccessToken($key);
    $r->setUserResolver(fn () => $user);

    return $r;
}

/** @return array{0: string, 1: string} verifier and challenge */
function pkce(): array
{
    $verifier = b64u(random_bytes(40));

    return [$verifier, b64u(hash('sha256', $verifier, true))];
}

function registerClient(string $name = 'Test Agent', string $uri = 'http://127.0.0.1:5555/callback'): string
{
    RateLimiter::clear('empire-mcp:oauth:register:203.0.113.9');
    $r = call('POST', '/mcp/oauth/register', ['client_name' => $name, 'redirect_uris' => [$uri]]);

    return (string) ($r['json']['client_id'] ?? '');
}

/** Runs authorize and returns the pending request id. */
function startAuthorize(string $clientId, string $challenge, string $uri = 'http://127.0.0.1:5555/callback', string $state = 'st4te'): string
{
    $r = call('GET', '/mcp/oauth/authorize?'.http_build_query([
        'response_type' => 'code', 'client_id' => $clientId, 'redirect_uri' => $uri, 'code_challenge' => $challenge,
        'code_challenge_method' => 'S256', 'state' => $state, 'resource' => 'https://panel.test/mcp',
    ]));
    $loc = (string) $r['headers']->get('Location');
    preg_match('#/account/mcp/authorize/([A-Za-z0-9]{40})$#', $loc, $m);

    return $m[1] ?? '';
}

function approve(User $user, string $reqId): array
{
    $res = (new OAuthRequestController)->approve(sessionRequest($user, 'POST'), $reqId);
    parse_str((string) parse_url($res->getData(true)['redirect_to'], PHP_URL_QUERY), $q);

    return $q;
}

function tokenCall(array $params): array
{
    RateLimiter::clear('empire-mcp:oauth:token:203.0.113.9');

    return call('POST', '/mcp/oauth/token', $params);
}

/** Full authorization-code flow for $user; returns the token response. */
function fullFlow(User $user, string $clientId, string $uri = 'http://127.0.0.1:5555/callback'): array
{
    [$verifier, $challenge] = pkce();
    $req = startAuthorize($clientId, $challenge, $uri);
    $q = approve($user, $req);
    $r = tokenCall(['grant_type' => 'authorization_code', 'code' => $q['code'], 'client_id' => $clientId, 'redirect_uri' => $uri, 'code_verifier' => $verifier]);

    return $r['json'];
}

// ---- unit-ish ---------------------------------------------------------------------------------
echo "unit\n";
$v = 'dBjftJeZ4CVP-mB92K27uhbUJU1p1r_wW1gFWFOEjXk';
check('PKCE RFC 7636 appendix B vector', Tokens::pkceMatches($v, 'E9Melhoa2OwvFrEMTJguCHaoeK1t8URWbuGJSstw-cM'));
check('PKCE rejects a different verifier', ! Tokens::pkceMatches($v.'x', 'E9Melhoa2OwvFrEMTJguCHaoeK1t8URWbuGJSstw-cM'));
check('PKCE verifier charset/length', Tokens::validPkceString($v) && ! Tokens::validPkceString('short') && ! Tokens::validPkceString(str_repeat('a', 129)) && ! Tokens::validPkceString(str_repeat('a', 43).' '));
foreach ([
    'https://claude.ai/api/mcp/auth_callback' => true, 'http://localhost:3000/cb' => true, 'http://127.0.0.1/cb' => true, 'http://[::1]:9/cb' => true,
    'cursor://anysphere.cursor-retrieval/oauth/user-x/callback' => true, 'vscode://ms-vscode.vscode-mcp/cb' => true, 'com.example.app:/cb' => true,
    'http://example.com/cb' => false, 'javascript:alert(1)' => false, 'https://a.test/cb#frag' => false, 'https://u:p@a.test/cb' => false,
    'file:///etc/passwd' => false, 'data:text/html,x' => false, 'not a uri' => false, '/relative' => false, 'https:///nohost' => false,
] as $uri => $ok) {
    check('redirect URI '.($ok ? 'accepted' : 'rejected').": $uri", (RedirectUris::validate($uri) === null) === $ok);
}
check('loopback redirect ignores port', RedirectUris::matches(['http://127.0.0.1:1111/cb'], 'http://127.0.0.1:2222/cb'));
check('loopback redirect keeps the path', ! RedirectUris::matches(['http://127.0.0.1:1111/cb'], 'http://127.0.0.1:1111/other'));
check('non-loopback redirect is exact', ! RedirectUris::matches(['https://a.test/cb'], 'https://a.test/cb2') && RedirectUris::matches(['https://a.test/cb'], 'https://a.test/cb'));

// ---- discovery --------------------------------------------------------------------------------
check('control: a normal web POST without CSRF token is rejected (419), ours are not', call('POST', '/_csrf-control')['status'] === 419);
echo "discovery\n";
$r = call('GET', '/mcp/.well-known/oauth-protected-resource');
check('protected resource metadata', $r['status'] === 200 && $r['json']['resource'] === 'https://panel.test/mcp' && $r['json']['authorization_servers'] === ['https://panel.test/mcp'] && $r['json']['bearer_methods_supported'] === ['header'], $r);
check('no-store + CORS on metadata', str_contains((string) $r['headers']->get('Cache-Control'), 'no-store') && $r['headers']->get('Access-Control-Allow-Origin') === '*');
foreach (['oauth-authorization-server', 'openid-configuration'] as $doc) {
    $r = call('GET', "/mcp/.well-known/$doc");
    $j = $r['json'];
    check("$doc metadata", $r['status'] === 200 && $j['issuer'] === 'https://panel.test/mcp' && $j['token_endpoint'] === 'https://panel.test/mcp/oauth/token'
        && $j['authorization_endpoint'] === 'https://panel.test/mcp/oauth/authorize' && $j['registration_endpoint'] === 'https://panel.test/mcp/oauth/register'
        && $j['revocation_endpoint'] === 'https://panel.test/mcp/oauth/revoke' && $j['code_challenge_methods_supported'] === ['S256']
        && $j['token_endpoint_auth_methods_supported'] === ['none'] && $j['grant_types_supported'] === ['authorization_code', 'refresh_token'], $r);
}
$r = call('OPTIONS', '/mcp/oauth/token');
check('CORS preflight on token endpoint', $r['status'] === 204 && str_contains((string) $r['headers']->get('Access-Control-Allow-Headers'), 'Authorization'), $r['status']);

// ---- registration -----------------------------------------------------------------------------
echo "registration\n";
RateLimiter::clear('empire-mcp:oauth:register:203.0.113.9');
$r = call('POST', '/mcp/oauth/register', ['client_name' => 'Claude', 'redirect_uris' => ['https://claude.ai/api/mcp/auth_callback']]);
check('register ok (201, CSRF-exempt, public client)', $r['status'] === 201 && preg_match('/^[A-Za-z0-9]{32}$/', $r['json']['client_id']) === 1 && $r['json']['token_endpoint_auth_method'] === 'none' && ! isset($r['json']['client_secret']), $r);
$same = call('POST', '/mcp/oauth/register', ['client_name' => 'Claude', 'redirect_uris' => ['https://claude.ai/api/mcp/auth_callback']]);
check('identical registration is deduplicated', $same['json']['client_id'] === $r['json']['client_id']);
$r = call('POST', '/mcp/oauth/register', ['client_name' => 'X', 'redirect_uris' => ['http://evil.example/cb']]);
check('http non-loopback redirect refused with invalid_redirect_uri', $r['status'] === 400 && $r['json']['error'] === 'invalid_redirect_uri', $r);
$r = call('POST', '/mcp/oauth/register', ['client_name' => str_repeat('a', 101), 'redirect_uris' => ['https://a.test/cb']]);
check('client_name > 100 refused', $r['status'] === 400 && $r['json']['error'] === 'invalid_client_metadata');
$r = call('POST', '/mcp/oauth/register', ['redirect_uris' => ['https://a.test/cb'], 'token_endpoint_auth_method' => 'client_secret_basic']);
check('confidential clients refused', $r['status'] === 400 && $r['json']['error'] === 'invalid_client_metadata');
$r = call('POST', '/mcp/oauth/register', ['redirect_uris' => 'https://a.test/cb']);
check('redirect_uris must be a list', $r['status'] === 400 && $r['json']['error'] === 'invalid_redirect_uri');

// ---- authorize --------------------------------------------------------------------------------
echo "authorize\n";
$cid = registerClient('Test Agent');
[$verifier, $challenge] = pkce();
$r = call('GET', '/mcp/oauth/authorize?client_id=nope&redirect_uri=http://127.0.0.1:5555/callback');
check('unknown client: error page, no redirect', $r['status'] === 400 && ! $r['headers']->has('Location'));
$r = call('GET', '/mcp/oauth/authorize?'.http_build_query(['response_type' => 'code', 'client_id' => $cid, 'redirect_uri' => 'http://127.0.0.1:5555/other', 'code_challenge' => $challenge, 'code_challenge_method' => 'S256']));
check('unregistered redirect_uri: error page, no redirect', $r['status'] === 400 && ! $r['headers']->has('Location'));
$r = call('GET', '/mcp/oauth/authorize?'.http_build_query(['response_type' => 'code', 'client_id' => $cid, 'redirect_uri' => 'http://127.0.0.1:5555/callback', 'code_challenge_method' => 'S256', 'state' => 'abc']));
$loc = (string) $r['headers']->get('Location');
check('missing code_challenge: redirects with error + state', $r['status'] === 302 && str_starts_with($loc, 'http://127.0.0.1:5555/callback?') && str_contains($loc, 'error=invalid_request') && str_contains($loc, 'state=abc'), $loc);
$r = call('GET', '/mcp/oauth/authorize?'.http_build_query(['response_type' => 'code', 'client_id' => $cid, 'redirect_uri' => 'http://127.0.0.1:5555/callback', 'code_challenge' => $challenge, 'code_challenge_method' => 'plain']));
check('plain PKCE refused', str_contains((string) $r['headers']->get('Location'), 'error=invalid_request'));
$r = call('GET', '/mcp/oauth/authorize?'.http_build_query(['response_type' => 'code', 'client_id' => $cid, 'redirect_uri' => 'http://127.0.0.1:5555/callback', 'code_challenge' => $challenge, 'code_challenge_method' => 'S256', 'resource' => 'https://other.test/mcp']));
check('wrong resource refused (invalid_target)', str_contains((string) $r['headers']->get('Location'), 'error=invalid_target'));
$r = call('GET', '/mcp/oauth/authorize?'.http_build_query(['response_type' => 'token', 'client_id' => $cid, 'redirect_uri' => 'http://127.0.0.1:5555/callback', 'code_challenge' => $challenge, 'code_challenge_method' => 'S256']));
check('implicit flow refused', str_contains((string) $r['headers']->get('Location'), 'error=unsupported_response_type'));
$reqId = startAuthorize($cid, $challenge);
check('valid authorize redirects to the SPA consent screen', strlen($reqId) === 40);
$r = call('GET', '/mcp/oauth/authorize?'.http_build_query(['response_type' => 'code', 'client_id' => $cid, 'redirect_uri' => 'http://127.0.0.1:9999/callback', 'code_challenge' => $challenge, 'code_challenge_method' => 'S256']));
check('loopback redirect with another port is accepted', $r['status'] === 302 && str_contains((string) $r['headers']->get('Location'), '/account/mcp/authorize/'));

// ---- consent ----------------------------------------------------------------------------------
echo "consent\n";
$show = (new OAuthRequestController)->show(sessionRequest($admin), $reqId)->getData(true);
check('consent details', $show['client_name'] === 'Test Agent' && $show['redirect_host'] === '127.0.0.1' && $show['redirect_kind'] === 'loopback' && $show['allowed'] === true && $show['can_approve'] === true && $show['connections']['max'] === 10, $show);
$showPlain = (new OAuthRequestController)->show(sessionRequest($plain), $reqId)->getData(true);
check('non-admin is told access is not allowed (default access_mode=admins)', $showPlain['allowed'] === false && str_contains((string) $showPlain['reason'], 'administrators'), $showPlain);
$key = ApiKey::query()->forceCreate(['user_id' => $admin->id, 'key_type' => ApiKey::TYPE_ACCOUNT, 'identifier' => 'ptlc_abcdefghijk', 'token' => encrypt('x'), 'memo' => 'agent']);
try {
    (new OAuthRequestController)->approve(keyRequest($admin, $key), $reqId);
    check('approve with an API key is refused', false);
} catch (HttpException $e) {
    check('approve with an API key is refused (403)', $e->getStatusCode() === 403);
}
try {
    (new OAuthRequestController)->deny(keyRequest($admin, $key), $reqId);
    check('deny with an API key is refused', false);
} catch (HttpException $e) {
    check('deny with an API key is refused (403)', $e->getStatusCode() === 403);
}
try {
    (new OAuthRequestController)->approve(sessionRequest($plain, 'POST'), $reqId);
    check('non-allowed user cannot approve', false);
} catch (HttpException $e) {
    check('non-allowed user cannot approve (403)', $e->getStatusCode() === 403);
}
check('refused attempts did not consume the request', PendingRequests::get($reqId) !== null);
$denyReq = startAuthorize($cid, $challenge, state: 'dn');
$d = (new OAuthRequestController)->deny(sessionRequest($admin, 'POST'), $denyReq)->getData(true);
check('deny returns redirect_to with access_denied + state', str_contains($d['redirect_to'], 'error=access_denied') && str_contains($d['redirect_to'], 'state=dn'), $d);
check('denied request cannot be reused', PendingRequests::get($denyReq) === null);
$key->delete();
// One rule for every access mode: root administrators always pass, others follow the mode (AccessGate -> Policy).
$coreSettings->update(['access_mode' => 'listed', 'allowed_users' => 'plain']);
check('listed mode: a listed non-admin passes', EmpireMcp\OAuth\AccessGate::denial($plain) === null);
$coreSettings->update(['allowed_users' => 'somebody-else']);
check('listed mode: a root admin passes although not listed', EmpireMcp\OAuth\AccessGate::denial($admin) === null);
check('listed mode: an unlisted non-admin is refused', EmpireMcp\OAuth\AccessGate::denial($plain) !== null);
$coreSettings->update(['enabled' => false]);
check('global switch off refuses even a root admin', EmpireMcp\OAuth\AccessGate::denial($admin) !== null);
$coreSettings->update(['enabled' => true, 'access_mode' => 'admins', 'allowed_users' => '']);

// ---- token: authorization_code ----------------------------------------------------------------
echo "token (authorization_code)\n";
$q = approve($admin, $reqId);
check('approve returns code and state', isset($q['code']) && ($q['state'] ?? null) === 'st4te');
check('approved request is single use', PendingRequests::get($reqId) === null);
$base = ['grant_type' => 'authorization_code', 'client_id' => $cid, 'redirect_uri' => 'http://127.0.0.1:5555/callback'];
$r = tokenCall($base + ['code' => $q['code'], 'code_verifier' => b64u(random_bytes(40))]);
check('wrong PKCE verifier: invalid_grant', $r['status'] === 400 && $r['json']['error'] === 'invalid_grant', $r);
$r = tokenCall($base + ['code' => $q['code'], 'code_verifier' => $verifier]);
check('...and the code was burned by that attempt', $r['status'] === 400 && $r['json']['error'] === 'invalid_grant');

[$verifier, $challenge] = pkce();
$q = approve($admin, startAuthorize($cid, $challenge));
$other = registerClient('Other', 'https://other.test/cb');
$r = tokenCall(['client_id' => $other] + $base + ['code' => $q['code'], 'code_verifier' => $verifier]);
check('code bound to its client (other client: invalid_grant)', $r['status'] === 400 && $r['json']['error'] === 'invalid_grant', $r);

[$verifier, $challenge] = pkce();
$q = approve($admin, startAuthorize($cid, $challenge));
$r = tokenCall(['redirect_uri' => 'http://127.0.0.1:5555/different'] + $base + ['code' => $q['code'], 'code_verifier' => $verifier]);
check('redirect_uri must match the authorize request', $r['status'] === 400 && $r['json']['error'] === 'invalid_grant', $r);

[$verifier, $challenge] = pkce();
$q = approve($admin, startAuthorize($cid, $challenge));
$r = tokenCall($base + ['code' => $q['code'], 'code_verifier' => $verifier]);
$tok = $r['json'];
check('token response shape', $r['status'] === 200 && ($tok['token_type'] ?? '') === 'Bearer' && $tok['expires_in'] === 3600 && str_starts_with($tok['access_token'], 'emcp_at_') && str_starts_with($tok['refresh_token'], 'emcp_rt_') && $tok['scope'] === 'mcp', $r);
check('token response is not cacheable', str_contains((string) $r['headers']->get('Cache-Control'), 'no-store'));
check('only hashes are stored', DB::table('ext_empire_mcp_tokens')->where('token_hash', $tok['access_token'])->doesntExist() && DB::table('ext_empire_mcp_tokens')->where('token_hash', Tokens::hash($tok['access_token']))->exists());
$conn = DB::table('ext_empire_mcp_connections')->where('user_id', $admin->id)->first();
$apiKey = ApiKey::query()->find($conn->api_key_id);
check('a real panel API key was created (memo, type)', $apiKey !== null && $apiKey->memo === 'MCP — Test Agent' && (int) $apiKey->key_type === ApiKey::TYPE_ACCOUNT && str_starts_with($apiKey->identifier, 'ptlc_'));
$resolved = TokenResolver::resolve($tok['access_token']);
check('resolver returns the user and a usable ptlc key', $resolved !== null && $resolved->userId === $admin->id && $resolved->clientName === 'Test Agent' && $resolved->connectionId === (int) $conn->id && ApiKey::findToken($resolved->apiKey)?->id === $apiKey->id, $resolved);
check('stored secret is encrypted', ! str_contains((string) $conn->api_key_secret, 'ptlc_'));
check('resolver rejects other bearers', TokenResolver::resolve('ptlc_abcdefghijk'.str_repeat('a', 32)) === null && TokenResolver::resolve('emcp_at_nope') === null && TokenResolver::resolve($tok['refresh_token']) === null);
check('last_used_at recorded by the resolver', DB::table('ext_empire_mcp_connections')->where('id', $conn->id)->value('last_used_at') !== null);

// replay of a redeemed code revokes the connection it created
[$verifier, $challenge] = pkce();
$q = approve($admin, startAuthorize($cid, $challenge));
$first = tokenCall($base + ['code' => $q['code'], 'code_verifier' => $verifier]);
$replay = tokenCall($base + ['code' => $q['code'], 'code_verifier' => $verifier]);
check('replayed code: invalid_grant', $replay['status'] === 400 && $replay['json']['error'] === 'invalid_grant');
check('replayed code revokes the connection and its key', TokenResolver::resolve($first['json']['access_token']) === null && ApiKey::query()->whereKey($apiKey->id)->doesntExist());

// ---- reconnect reuses the connection ---------------------------------------------------------
echo "reconnect\n";
$t1 = fullFlow($admin, $cid);
$t2 = fullFlow($admin, $cid);
check('same client re-authorizing reuses one connection', DB::table('ext_empire_mcp_connections')->where('user_id', $admin->id)->where('client_id', $cid)->count() === 1);
check('both token sets work', TokenResolver::resolve($t1['access_token']) !== null && TokenResolver::resolve($t2['access_token']) !== null);

// ---- refresh ----------------------------------------------------------------------------------
echo "refresh\n";
$r = tokenCall(['grant_type' => 'refresh_token', 'refresh_token' => $t2['refresh_token'], 'client_id' => $other]);
check('refresh token bound to its client', $r['status'] === 400 && $r['json']['error'] === 'invalid_grant');
$r = tokenCall(['grant_type' => 'refresh_token', 'refresh_token' => $t2['refresh_token'], 'client_id' => $cid]);
$t3 = $r['json'];
check('refresh rotates both tokens', $r['status'] === 200 && $t3['access_token'] !== $t2['access_token'] && $t3['refresh_token'] !== $t2['refresh_token'] && TokenResolver::resolve($t3['access_token']) !== null, $r);
$r = tokenCall(['grant_type' => 'refresh_token', 'refresh_token' => $t2['refresh_token'], 'client_id' => $cid]);
check('immediate reuse of a rotated token (retry race): refused, connection kept', $r['status'] === 400 && $r['json']['error'] === 'invalid_grant' && TokenResolver::resolve($t3['access_token']) !== null);
Carbon::setTestNow(now()->addSeconds(60));
$r = tokenCall(['grant_type' => 'refresh_token', 'refresh_token' => $t2['refresh_token'], 'client_id' => $cid]);
check('later reuse of a rotated token: invalid_grant', $r['status'] === 400 && $r['json']['error'] === 'invalid_grant');
check('...revokes the whole connection (all tokens, panel key)', TokenResolver::resolve($t3['access_token']) === null
    && DB::table('ext_empire_mcp_connections')->where('user_id', $admin->id)->where('client_id', $cid)->doesntExist()
    && ApiKey::query()->where('memo', 'MCP — Test Agent')->doesntExist());
Carbon::setTestNow();

// ---- expiry -----------------------------------------------------------------------------------
echo "expiry\n";
$t = fullFlow($admin, $cid);
Carbon::setTestNow(now()->addSeconds(3601));
check('access token expires after access_token_ttl', TokenResolver::resolve($t['access_token']) === null);
$r = tokenCall(['grant_type' => 'refresh_token', 'refresh_token' => $t['refresh_token'], 'client_id' => $cid]);
check('refresh still works after the access token expired', $r['status'] === 200);
Carbon::setTestNow(now()->addDays(31));
$r2 = tokenCall(['grant_type' => 'refresh_token', 'refresh_token' => $r['json']['refresh_token'], 'client_id' => $cid]);
check('refresh token expires after refresh_token_ttl_days (30)', $r2['status'] === 400 && $r2['json']['error'] === 'invalid_grant');
\EmpireMcp\OAuth\Pruner::run();
check('pruner removes the lapsed connection and its panel key', DB::table('ext_empire_mcp_connections')->where('user_id', $admin->id)->doesntExist() && ApiKey::query()->where('user_id', $admin->id)->doesntExist());
check('pruner removes clients unused for 30 days', DB::table('ext_empire_mcp_clients')->where('id', $cid)->doesntExist());
Carbon::setTestNow();
// The pruner (correctly) deleted the idle clients: register them again.
$cid = registerClient('Test Agent');
$other = registerClient('Other', 'https://other.test/cb');

// ---- other token endpoint errors ---------------------------------------------------------------
echo "token errors\n";
check('unknown client', tokenCall(['grant_type' => 'authorization_code', 'client_id' => 'x'])['json']['error'] === 'invalid_client');
check('unsupported grant', tokenCall(['grant_type' => 'password', 'client_id' => $cid])['json']['error'] === 'unsupported_grant_type');
check('missing grant_type', tokenCall(['client_id' => $cid])['json']['error'] === 'invalid_request');
check('missing code_verifier', tokenCall(['grant_type' => 'authorization_code', 'client_id' => $cid, 'code' => 'abc'])['json']['error'] === 'invalid_request');
check('bad scope on refresh', tokenCall(['grant_type' => 'refresh_token', 'client_id' => $cid, 'refresh_token' => 'x', 'scope' => 'admin'])['json']['error'] === 'invalid_scope');
RateLimiter::clear('empire-mcp:oauth:token:203.0.113.9');
$last = null;
for ($i = 0; $i < 62; $i++) {
    $last = call('POST', '/mcp/oauth/token', ['grant_type' => 'password', 'client_id' => $cid]);
}
check('token endpoint is rate limited (429 + Retry-After)', $last['status'] === 429 && $last['headers']->has('Retry-After'));
RateLimiter::clear('empire-mcp:oauth:token:203.0.113.9');

// ---- revocation -------------------------------------------------------------------------------
echo "revocation\n";
$t = fullFlow($admin, $cid);
$r = call('POST', '/mcp/oauth/revoke', ['token' => $t['access_token'], 'client_id' => $cid]);
check('revoking an access token invalidates only it', $r['status'] === 200 && TokenResolver::resolve($t['access_token']) === null
    && tokenCall(['grant_type' => 'refresh_token', 'refresh_token' => $t['refresh_token'], 'client_id' => $cid])['status'] === 200);
$t = fullFlow($admin, $cid);
$r = call('POST', '/mcp/oauth/revoke', ['token' => $t['refresh_token'], 'client_id' => $other]);
check('another client cannot revoke our token', TokenResolver::resolve($t['access_token']) !== null);
$r = call('POST', '/mcp/oauth/revoke', ['token' => $t['refresh_token'], 'client_id' => $cid]);
check('revoking a refresh token disconnects the agent', $r['status'] === 200 && TokenResolver::resolve($t['access_token']) === null && ApiKey::query()->where('memo', 'MCP — Test Agent')->doesntExist());
check('unknown token still answers 200', call('POST', '/mcp/oauth/revoke', ['token' => 'whatever'])['status'] === 200);

// ---- connection lists / deleting the panel key ----------------------------------------------------
echo "connections API\n";
$t = fullFlow($admin, $cid);
$list = (new AccountConnectionsController)->index(sessionRequest($admin))->getData(true);
check('account list', count($list) === 1 && $list[0]['client_name'] === 'Test Agent' && array_keys($list[0]) === ['id', 'client_name', 'created_at', 'last_used_at', 'last_ip'], $list);
check('other users see nothing', (new AccountConnectionsController)->index(sessionRequest($plain))->getData(true) === []);
$adm = (new AdminConnectionsController)->index(Request::create('/x?user=adm'))->getData(true);
check('admin list is paginated and filterable', $adm['meta']['total'] === 1 && $adm['data'][0]['user']['username'] === 'admin' && (new AdminConnectionsController)->index(Request::create('/x?user=nobody'))->getData(true)['meta']['total'] === 0, $adm);
try {
    (new AccountConnectionsController)->destroy(sessionRequest($plain, 'DELETE'), (int) $list[0]['id']);
    check('cannot delete someone else\'s connection', false);
} catch (HttpException $e) {
    check('cannot delete someone else\'s connection (404)', $e->getStatusCode() === 404);
}
// deleting the key in Account -> API Credentials revokes the connection (FK cascade)
ApiKey::query()->where('memo', 'MCP — Test Agent')->first()->delete();
check('deleting the panel API key revokes the connection', TokenResolver::resolve($t['access_token']) === null && DB::table('ext_empire_mcp_connections')->count() === 0);
$t = fullFlow($admin, $cid);
$cidConn = (int) DB::table('ext_empire_mcp_connections')->value('id');
$res = (new AccountConnectionsController)->destroy(sessionRequest($admin, 'DELETE'), $cidConn);
check('DELETE /connections/{id} revokes and removes the key', $res->getStatusCode() === 204 && TokenResolver::resolve($t['access_token']) === null && ApiKey::query()->count() === 0);
$t = fullFlow($admin, $cid);
$res = (new AdminConnectionsController)->destroy((int) DB::table('ext_empire_mcp_connections')->value('id'));
check('admin DELETE revokes', $res->getStatusCode() === 204 && TokenResolver::resolve($t['access_token']) === null);

// ---- limits -----------------------------------------------------------------------------------
echo "limits\n";
for ($i = 1; $i <= 10; $i++) {
    fullFlow($admin, registerClient("Agent $i", "https://agent$i.test/cb"), "https://agent$i.test/cb");
}
check('10 connections allowed', ConnectionManager::activeCount($admin->id) === 10);
[$verifier, $challenge] = pkce();
$req = startAuthorize(registerClient('Agent 11', 'https://agent11.test/cb'), $challenge, 'https://agent11.test/cb');
try {
    (new OAuthRequestController)->approve(sessionRequest($admin, 'POST'), $req);
    check('11th connection refused', false);
} catch (HttpException $e) {
    check('11th connection refused with a clear message (409)', $e->getStatusCode() === 409 && str_contains($e->getMessage(), '10'), $e->getMessage());
}
$show = (new OAuthRequestController)->show(sessionRequest($admin), $req)->getData(true);
check('consent screen reports can_approve=false with the reason', $show['can_approve'] === false && str_contains((string) $show['reason'], '10'));
// re-authorizing an existing client is still allowed at the limit
$req = startAuthorize(registerClient('Agent 1', 'https://agent1.test/cb'), $challenge, 'https://agent1.test/cb');
check('reconnecting an existing client works at the limit', isset(approve($admin, $req)['code']));

// ---- wave 2: RFC 9207 iss, strict resource, registration hygiene, rotation, purge, notice -------------------------
echo "wave 2\n";
$wave = makeUser('wave', true);
Illuminate\Support\Facades\Cache::flush(); // the panel's per-IP throttle on root routes is spent by now
$iss = 'https://panel.test/mcp';
$j = call('GET', '/mcp/.well-known/oauth-authorization-server')['json'];
check('metadata advertises authorization_response_iss_parameter_supported', ($j['authorization_response_iss_parameter_supported'] ?? null) === true);
check('protected resource metadata names the resource', ! empty(call('GET', '/mcp/.well-known/oauth-protected-resource')['json']['resource_name']));
function queryOf(string $url): array
{
    parse_str((string) parse_url($url, PHP_URL_QUERY), $q);

    return $q;
}
$cw = registerClient('Wave Two', 'http://127.0.0.1:5555/callback');
[$verifier, $challenge] = pkce();
$authorizeUrl = fn (array $extra = []): string => '/mcp/oauth/authorize?'.http_build_query($extra + ['response_type' => 'code', 'client_id' => $cw, 'redirect_uri' => 'http://127.0.0.1:5555/callback', 'code_challenge' => $challenge, 'code_challenge_method' => 'S256', 'state' => 's1']);
$loc = (string) call('GET', $authorizeUrl(['code_challenge_method' => 'plain']))['headers']->get('Location');
check('iss value is exactly the issuer', (queryOf($loc)['iss'] ?? '') === $iss, $loc);
$q = approve($wave, startAuthorize($cw, $challenge));
check('iss on the approval redirect', ($q['iss'] ?? '') === $iss && isset($q['code']) && ($q['state'] ?? '') === 'st4te', $q);
$d = (new OAuthRequestController)->deny(sessionRequest($wave, 'POST'), startAuthorize($cw, $challenge, state: 'dn2'))->getData(true);
check('iss on the denial redirect', (queryOf($d['redirect_to'])['iss'] ?? '') === $iss && str_contains($d['redirect_to'], 'access_denied'), $d);

// RFC 8707 resource: strict, arrays are refused, trailing slash tolerated
$loc = (string) call('GET', $authorizeUrl(['resource' => ['https://panel.test/mcp', 'https://evil.test']]))['headers']->get('Location');
check('repeated resource parameter -> invalid_target (not silently ignored)', (queryOf($loc)['error'] ?? '') === 'invalid_target', $loc);
$loc = (string) call('GET', $authorizeUrl(['resource' => 'https://panel.test/mcp/']))['headers']->get('Location');
check('resource with a trailing slash is accepted', str_contains($loc, '/account/mcp/authorize/'), $loc);
$q = approve($wave, startAuthorize($cw, $challenge));
$r = tokenCall(['grant_type' => 'authorization_code', 'code' => $q['code'], 'client_id' => $cw, 'redirect_uri' => 'http://127.0.0.1:5555/callback', 'code_verifier' => $verifier, 'resource' => ['https://panel.test/mcp', 'x']]);
check('token endpoint refuses an array resource (invalid_target)', $r['status'] === 400 && $r['json']['error'] === 'invalid_target', $r);
$r = tokenCall(['grant_type' => 'refresh_token', 'refresh_token' => 'emcp_rt_x', 'client_id' => $cw, 'resource' => 'https://evil.test/mcp']);
check('token endpoint refuses a foreign resource on refresh too', $r['status'] === 400 && $r['json']['error'] === 'invalid_target', $r);

// redirect URI hygiene
foreach (['https://a.test\\@evil.test/cb' => false, 'https://exa mple.test/cb' => false, 'https://bücher.test/cb' => false, 'https://xn--bcher-kva.test/cb' => true,
    'https://127.0.0.1/cb' => true, 'blob:https://a.test/x' => false, 'vbscript:x' => false, 'about:blank' => false, 'ws://a.test/cb' => false, 'ftp://a.test/cb' => false] as $uri => $ok) {
    check('redirect URI '.($ok ? 'accepted' : 'rejected').': '.$uri, (RedirectUris::validate($uri) === null) === $ok, RedirectUris::validate($uri));
}
$many = array_map(fn ($i) => "https://a$i.test/cb", range(1, 11));
RateLimiter::clear('empire-mcp:oauth:register:203.0.113.9');
check('more than 10 redirect URIs refused', call('POST', '/mcp/oauth/register', ['redirect_uris' => $many])['json']['error'] === 'invalid_redirect_uri');
check('exactly 10 redirect URIs accepted', call('POST', '/mcp/oauth/register', ['redirect_uris' => array_slice($many, 0, 10)])['status'] === 201);

// client_name is reduced to letters, digits, space and . _ ( ) -
RateLimiter::clear('empire-mcp:oauth:register:203.0.113.9');
$r = call('POST', '/mcp/oauth/register', ['client_name' => "Claude <b>Desk</b>\u{202E}: visit https://evil.test (now)\n", 'redirect_uris' => ['https://names.test/cb']]);
check('client_name keeps only a safe charset', $r['status'] === 201 && $r['json']['client_name'] === 'Claude bDeskb visit httpsevil.test (now)', $r['json']['client_name'] ?? $r);
RateLimiter::clear('empire-mcp:oauth:register:203.0.113.9');
$r = call('POST', '/mcp/oauth/register', ['client_name' => '<>:/', 'redirect_uris' => ['https://names2.test/cb']]);
check('a client_name with nothing left falls back to "MCP client"', $r['status'] === 201 && $r['json']['client_name'] === 'MCP client', $r);
RateLimiter::clear('empire-mcp:oauth:register:203.0.113.9');
$r = call('POST', '/mcp/oauth/register', ['client_name' => 'Claude Código — Çã', 'redirect_uris' => ['https://names3.test/cb']]);
check('accented letters survive', $r['status'] === 201 && str_starts_with($r['json']['client_name'], 'Claude Código'), $r['json']['client_name'] ?? $r);

// purge: never-used clients go after 2 days, used or connected ones stay
$clients = EmpireMcp\OAuth\ClientRepository::TABLE;
$fresh = registerClient('Purge fresh', 'https://purge1.test/cb');
$stale = registerClient('Purge stale', 'https://purge2.test/cb');
$usedStale = registerClient('Purge used', 'https://purge3.test/cb');
DB::table($clients)->whereIn('id', [$stale, $usedStale])->update(['created_at' => now()->subDays(3)]);
DB::table($clients)->where('id', $usedStale)->update(['last_used_at' => now()->subDays(3)]);
EmpireMcp\OAuth\Pruner::run();
check('purge: a never-used client older than 2 days is deleted', DB::table($clients)->where('id', $stale)->doesntExist());
check('purge: a fresh unused client and a recently used one stay', DB::table($clients)->where('id', $fresh)->exists() && DB::table($clients)->where('id', $usedStale)->exists());
$again = registerClient('Purge fresh', 'https://purge1.test/cb');
check('registering the same client again keeps the same id', $again === $fresh);

// refresh rotation expires the previous access token at once
$tr = fullFlow($wave, $cw);
$rot = tokenCall(['grant_type' => 'refresh_token', 'refresh_token' => $tr['refresh_token'], 'client_id' => $cw]);
check('after a refresh the previous access token stops working', $rot['status'] === 200 && TokenResolver::resolve($tr['access_token']) === null && TokenResolver::resolve($rot['json']['access_token']) !== null, $rot);

// notice on a NEW connection (notify_on_connect), through the panel's notification system
$coreSettings->update(['access_mode' => 'all']);
Illuminate\Support\Facades\Notification::fake();
// OAuthConfig reads admin settings through the panel's registry: register core's definition (backed by the in-memory store above).
$app->make(Pterodactyl\Services\Extensions\ExtensionSettingsRegistry::class)->register('empire-mcp', $coreSettings->definition());
check('notify_on_connect defaults to on', EmpireMcp\OAuth\OAuthConfig::notifyOnConnect() === true);
$np = makeUser('notified', false);
$cn = registerClient('Notice Agent', 'https://notice.test/cb');
fullFlow($np, $cn, 'https://notice.test/cb');
$sent = Illuminate\Support\Facades\Notification::sent($np, EmpireMcp\OAuth\AgentConnected::class);
check('a new connection e-mails the user once', count($sent) === 1);
$mail = $sent[0]->toMail();
$text = $mail->subject.' '.$mail->greeting.' '.implode(' ', $mail->introLines).' '.$mail->actionText.' '.$mail->actionUrl;
check('the e-mail names the agent and links to the account page', str_contains($text, 'Notice Agent') && $mail->actionUrl === 'https://panel.test/account/mcp', $text);
check('the e-mail holds no tokens or keys', ! preg_match('/emcp_|ptlc_|code=|Bearer/', $text), $text);
fullFlow($np, $cn, 'https://notice.test/cb');
check('a reconnect of the same agent does not e-mail again', count(Illuminate\Support\Facades\Notification::sent($np, EmpireMcp\OAuth\AgentConnected::class)) === 1);
$mem->data['notify_on_connect'] = false;
fullFlow($np, registerClient('Quiet Agent', 'https://quiet.test/cb'), 'https://quiet.test/cb');
check('notify_on_connect=false sends nothing', count(Illuminate\Support\Facades\Notification::sent($np, EmpireMcp\OAuth\AgentConnected::class)) === 1);
unset($mem->data['notify_on_connect']);
// a mail system that explodes must not break the token exchange
$app->instance(Illuminate\Notifications\ChannelManager::class, new class implements Illuminate\Contracts\Notifications\Dispatcher
{
    public function send($notifiables, $notification): void
    {
        throw new RuntimeException('smtp down');
    }

    public function sendNow($notifiables, $notification, ?array $channels = null): void
    {
        throw new RuntimeException('smtp down');
    }
});
$boom = fullFlow($np, registerClient('Boom Agent', 'https://boom.test/cb'), 'https://boom.test/cb');
check('a failing mail system never fails the token exchange', isset($boom['access_token']) && TokenResolver::resolve($boom['access_token']) !== null, $boom);
$coreSettings->update(['access_mode' => 'admins']);

echo "\n$pass passed, $fail failed\n";
exit($fail > 0 ? 1 : 0);
