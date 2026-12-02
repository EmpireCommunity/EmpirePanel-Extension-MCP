<?php

/*
 * Proves that the extension serves the root-level OAuth discovery documents itself (docs/reverse-proxy.md: the proxy
 * step is optional): the plain routes added from the provider
 *   /.well-known/oauth-protected-resource[/mcp], /.well-known/oauth-authorization-server[/mcp], /.well-known/openid-configuration/mcp
 * must win over the panel's SPA catch-all `/{react}` and must survive `php artisan route:cache`.
 *
 * It boots the real panel twice with a file-backed sqlite database and the extension enabled the way the panel
 * loads an installed one (a package directory + a row in `extensions`): once with live routes, once after
 * `route:cache` (in a child process, because the route cache changes how the whole application boots).
 *
 *   docker run --rm --network none --entrypoint php -v <repo>:/ext -w /ext \
 *       ghcr.io/pterodactyl/panel:v2.0.0-beta.4 tests/OAuth/discovery.php
 *
 * Exit code 0 = everything passed. The cache file it creates in the (throw-away) container is removed at the end.
 */

declare(strict_types=1);

$child = ($argv[1] ?? '') === 'cached';
$work = $child ? (string) getenv('EMCP_DISCOVERY_WORK') : sys_get_temp_dir().'/empire-mcp-discovery-'.bin2hex(random_bytes(4));
$src = dirname(__DIR__, 2);

if (! $child) {
    mkdir($work.'/empire-mcp', 0777, true);
    touch($work.'/db.sqlite');
    foreach (['extension.json', 'routes', 'database', 'resources', 'src'] as $item) {
        $copy = static function (string $from, string $to) use (&$copy): void {
            if (is_file($from)) {
                copy($from, $to);

                return;
            }
            @mkdir($to, 0777, true);
            foreach (scandir($from) ?: [] as $entry) {
                if ($entry !== '.' && $entry !== '..') {
                    $copy("$from/$entry", "$to/$entry");
                }
            }
        };
        $copy("$src/$item", "$work/empire-mcp/$item");
    }
    mkdir($work.'/empire-mcp/dist');
    file_put_contents($work.'/empire-mcp/dist/client.js', "// placeholder\n");
    putenv('EMCP_DISCOVERY_WORK='.$work);
}

$key = (string) (getenv('APP_KEY') ?: 'base64:'.base64_encode(random_bytes(32)));
foreach ([
    'APP_ENV' => 'local', 'APP_DEBUG' => 'false', 'APP_KEY' => $key, 'APP_URL' => 'https://panel.test',
    'DB_CONNECTION' => 'sqlite', 'DB_DATABASE' => $work.'/db.sqlite', 'CACHE_STORE' => 'array', 'CACHE_DRIVER' => 'array',
    'SESSION_DRIVER' => 'array', 'QUEUE_CONNECTION' => 'sync', 'LOG_CHANNEL' => 'stderr',
    'PTERODACTYL_EXTENSIONS_ENABLED' => 'true', 'PTERODACTYL_EXTENSIONS_DIRECTORY' => $work,
] as $k => $v) {
    putenv("$k=$v");
    $_ENV[$k] = $_SERVER[$k] = $v;
}

require '/app/vendor/autoload.php';

use Illuminate\Contracts\Console\Kernel;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schema;
use Pterodactyl\Models\Extension;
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

if (! $child) {
    foreach (glob('/app/database/migrations/*extension*') ?: [] as $migration) {
        Artisan::call('migrate', ['--force' => true, '--realpath' => true, '--path' => $migration]);
    }
    $repository = $app->make(ExtensionRepository::class);
    $repository->flushDiscovery();
    $manifest = $repository->discovered()->get('empire-mcp');
    check('the panel discovers the extension', $manifest !== null, $repository->discoveryErrors());
    Extension::query()->create(['identifier' => 'empire-mcp', 'version' => $manifest?->version ?? '0', 'enabled' => true]);
    $repository->flushDiscovery();
    // The panel itself does this when an extension is enabled: it loads the provider after boot.
    $app->make(Pterodactyl\Services\Extensions\ExtensionProviderLoader::class)->registerProviders($repository->enabled());
    check('the provider booted without an error', Extension::query()->where('identifier', 'empire-mcp')->value('error') === null);
    Artisan::call('migrate', ['--force' => true, '--realpath' => true, '--path' => "$work/empire-mcp/database/migrations"]);
}

function get(string $method, string $uri, array $headers = []): array
{
    global $app;
    $response = $app->handle(Request::create($uri, $method, [], [], [], ['HTTP_ACCEPT' => '*/*', 'REMOTE_ADDR' => '203.0.113.9'] + $headers));

    return ['status' => $response->getStatusCode(), 'type' => (string) $response->headers->get('Content-Type'), 'cors' => $response->headers->get('Access-Control-Allow-Origin'),
        'json' => json_decode((string) $response->getContent(), true), 'raw' => (string) $response->getContent()];
}

$label = $child ? 'route:cache' : 'live routes';
echo "[$label] routes cached: ".($app->routesAreCached() ? 'yes' : 'no')."\n";
check("[$label] routes cached state is what this run expects", $app->routesAreCached() === $child);

$resource = ['resource' => 'https://panel.test/mcp', 'authorization_servers' => ['https://panel.test/mcp']];
foreach ([
    '/.well-known/oauth-protected-resource' => 'resource',
    '/.well-known/oauth-protected-resource/mcp' => 'resource',
    '/.well-known/oauth-authorization-server' => 'server',
    '/.well-known/oauth-authorization-server/mcp' => 'server',
    '/.well-known/openid-configuration/mcp' => 'server',
    '/mcp/.well-known/oauth-protected-resource' => 'resource',
    '/mcp/.well-known/oauth-authorization-server' => 'server',
    '/mcp/.well-known/openid-configuration' => 'server',
] as $uri => $kind) {
    $r = get('GET', $uri);
    $json = $r['json'];
    $ok = $r['status'] === 200 && str_contains($r['type'], 'json') && is_array($json) && $r['cors'] === '*'
        && ($kind === 'resource'
            ? ($json['resource'] ?? null) === $resource['resource'] && ($json['authorization_servers'] ?? null) === $resource['authorization_servers']
            : ($json['issuer'] ?? null) === 'https://panel.test/mcp' && ($json['authorization_response_iss_parameter_supported'] ?? null) === true && ($json['registration_endpoint'] ?? null) === 'https://panel.test/mcp/oauth/register');
    check("[$label] GET $uri -> JSON ($kind metadata), CORS *", $ok, [$r['status'], $r['type'], substr($r['raw'], 0, 120)]);
}
$r = get('OPTIONS', '/.well-known/oauth-authorization-server/mcp', ['HTTP_ORIGIN' => 'https://inspector.test', 'HTTP_ACCESS_CONTROL_REQUEST_METHOD' => 'GET']);
check("[$label] CORS preflight on a root discovery path -> 204", $r['status'] === 204 && $r['cors'] === '*', [$r['status'], $r['cors']]);

// For contrast: any other /.well-known path is still the panel's catch-all (the HTML app), so the SPA fallback is alive.
$r = get('GET', '/.well-known/some-other-thing');
check("[$label] other /.well-known paths still reach the SPA catch-all (HTML, not our JSON)", str_contains($r['type'], 'html') || $r['status'] === 404, [$r['status'], $r['type']]);
echo "  info [$label] GET /.well-known/some-other-thing -> {$r['status']} {$r['type']}\n";

Artisan::call('route:list', ['--path' => 'well-known', '--json' => true]);
$listed = json_decode(trim(Artisan::output()), true) ?: [];
echo "  route:list --path=well-known [$label]:
";
$uris = [];
foreach ($listed as $row) {
    $uris[] = $row['uri'];
    echo '      '.str_pad($row['method'], 18).' '.str_pad('/'.ltrim($row['uri'], '/'), 52).' '.$row['name']."
";
}
check("[$label] route:list shows the five root discovery routes (plus the three under /mcp)", count($listed) === 8 && in_array('.well-known/openid-configuration/mcp', $uris, true) && in_array('.well-known/oauth-protected-resource/mcp', $uris, true), $uris);

if ($child) {
    echo "\n$pass passed, $fail failed\n";
    exit($fail === 0 ? 0 : 1);
}

// Second run: cache the routes of this panel (extension enabled), then repeat the checks in a fresh process.
$out = [];
exec('php /app/artisan route:cache 2>&1', $out, $code);
echo '  route:cache -> exit '.$code.': '.implode(' | ', $out)."\n";
check('php artisan route:cache succeeds with the extension enabled (no closures in our routes)', $code === 0, implode("\n", $out));
$cacheFile = '/app/bootstrap/cache/routes-v7.php';
check('the route cache file exists', is_file($cacheFile));

$outChild = [];
exec('php '.escapeshellarg(__FILE__).' cached 2>&1', $outChild, $codeChild);
echo implode("\n", $outChild)."\n";
check('the cached-routes run passed', $codeChild === 0);

@unlink($cacheFile);
exec('rm -rf '.escapeshellarg($work));
echo "\n$pass passed, $fail failed (plus the cached-routes run above)\n";
exit($fail === 0 ? 0 : 1);
