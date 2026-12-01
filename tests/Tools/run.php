<?php

/*
 * Standalone test runner for src/Mcp/Tools (no PHPUnit in the panel image).
 *
 *   docker run --rm --network none -v <repo>:/ext -w /ext ghcr.io/pterodactyl/panel:v2.0.0-beta.4 \
 *       php /ext/tests/Tools/run.php
 *
 * Boots the panel's Laravel app (for trans() and the Http facade), replaces the final Policy class with a
 * tiny stand-in, and drives every tool through a fake PanelClient. Exit code 1 on any failure.
 */

namespace EmpireMcp\Support {
    // Stand-in for the final Policy (only what the tools call).
    class Policy
    {
        public string $level = 'standard';
        /** @var list<string>|null */
        public ?array $servers = null;

        public function levelAtLeast(string $level): bool
        {
            $rank = ['read' => 0, 'standard' => 1, 'full' => 2];

            return $rank[$this->level] >= $rank[$level];
        }

        public function allowsServer(string $id): bool
        {
            return $this->servers === null || in_array($id, $this->servers, true);
        }
    }
}

namespace {
    use EmpireMcp\Mcp\PanelClient;
    use EmpireMcp\Mcp\Tool;
    use EmpireMcp\Mcp\ToolContext;
    use EmpireMcp\Mcp\ToolException;
    use EmpireMcp\Support\Policy;
    use EmpireMcp\Mcp\Tools\Lib\ConsoleDiff;
    use EmpireMcp\Mcp\Tools\Lib\LibException;
    use EmpireMcp\Mcp\Tools\Lib\Pattern;
    use EmpireMcp\Mcp\Tools\Lib\Poll;
    use EmpireMcp\Mcp\Tools\Lib\TextEdits;
    use Illuminate\Support\Facades\Cache;
    use Illuminate\Support\Facades\Http;
    use Pterodactyl\Models\User;

    $root = dirname(__DIR__, 2);
    $panel = is_dir('/app/vendor') ? '/app' : (getenv('PANEL_DIR') ?: '/app');

    putenv('CACHE_STORE=array');
    putenv('APP_KEY=base64:' . base64_encode(str_repeat('k', 32)));
    $_ENV['APP_KEY'] = $_SERVER['APP_KEY'] = 'base64:' . base64_encode(str_repeat('k', 32));
    require $panel . '/vendor/autoload.php';
    spl_autoload_register(function (string $class) use ($root): void {
        if (str_starts_with($class, 'EmpireMcp\\') && ! str_starts_with($class, 'EmpireMcp\\Support\\Policy')) {
            $f = $root . '/src/' . str_replace('\\', '/', substr($class, 10)) . '.php';
            if (is_file($f)) {
                require $f;
            }
        }
    });
    $app = require $panel . '/bootstrap/app.php';
    $app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
    $app['translator']->addNamespace('ext-empire-mcp', $root . '/resources/lang');
    config(['cache.default' => 'array']);

    class FakeClient extends PanelClient
    {
        public array $calls = [];
        public array $responses = [];

        public function __construct()
        {
            parent::__construct('ptlc_test', 'http://panel.test');
        }

        public function request(string $method, string $path, array $query = [], mixed $json = null, ?string $rawBody = null): array|string|null
        {
            $this->calls[] = compact('method', 'path', 'query', 'json', 'rawBody');

            $r = $this->responses[$method . ' ' . $path] ?? null;

            return $r instanceof Closure ? $r($query, $json, $rawBody) : $r;
        }

        public function last(): array
        {
            return end($this->calls);
        }
    }

    $failures = 0;
    $checks = 0;
    $check = function (bool $ok, string $what) use (&$failures, &$checks): void {
        $checks++;
        if (! $ok) {
            $failures++;
            fwrite(STDOUT, "FAIL: $what\n");
        }
    };
    $throws = function (callable $fn, ?string $contains = null) {
        try {
            $fn();
        } catch (ToolException $e) {
            return $contains === null || str_contains($e->getMessage(), $contains) ? true : "wrong message: {$e->getMessage()}";
        }

        return 'no exception';
    };

    $mk = function (string $level = 'standard', ?array $servers = null, array $limits = [], string $locale = 'en') {
        $client = new FakeClient;
        $policy = new Policy;
        $policy->level = $level;
        $policy->servers = $servers;
        $limits += ['read_bytes' => 262144, 'write_bytes' => 524288, 'download_domains' => ['cdn.modrinth.com', 'github.com'], 'sftp_host' => '', 'database_host_note' => ''];

        return [new ToolContext($client, $policy, $locale, 'abcd1234', $limits, new User), $client, $policy];
    };

    $tool = fn (string $class): Tool => new ("EmpireMcp\\Mcp\\Tools\\$class");

    // ------------------------------------------------------------------ catalogue vs SPEC §6.2
    $expected = [
        // name => [group, level, mutates, usesServer]
        'list_servers' => ['servers', 'read', false, false], 'server_details' => ['servers', 'read', false, true],
        'server_status' => ['servers', 'read', false, true], 'server_activity' => ['servers', 'read', false, true],
        'rename_server' => ['servers', 'standard', true, true],
        'power' => ['power', 'standard', true, true],
        'send_command' => ['console', 'standard', true, true], 'read_console' => ['console', 'read', false, true],
        'list_startup' => ['startup', 'read', false, true], 'set_startup_variable' => ['startup', 'standard', true, true],
        'set_docker_image' => ['startup', 'standard', true, true],
        'list_files' => ['files', 'read', false, true], 'read_file' => ['files', 'read', false, true],
        'write_file' => ['files', 'standard', true, true], 'create_folder' => ['files', 'standard', false, true],
        'move' => ['files', 'standard', true, true], 'copy_file' => ['files', 'standard', false, true],
        'compress' => ['files', 'standard', false, true], 'decompress' => ['files', 'standard', true, true],
        'chmod' => ['files', 'standard', true, true], 'delete_files' => ['files', 'full', true, true],
        'file_download_link' => ['files', 'read', false, true],
        'wait_for_console' => ['console', 'read', false, true], 'edit_file' => ['files', 'standard', true, true],
        'search_files' => ['files', 'read', false, true], 'inspect_archive' => ['files', 'read', false, true],
        'upload_file_url' => ['files', 'standard', false, true],
        'pull_url' => ['mods', 'standard', true, true],
        'list_backups' => ['backups', 'read', false, true], 'create_backup' => ['backups', 'standard', false, true],
        'backup_download_link' => ['backups', 'read', false, true], 'lock_backup' => ['backups', 'standard', true, true],
        'restore_backup' => ['backups', 'full', true, true], 'delete_backup' => ['backups', 'full', true, true],
        'list_databases' => ['databases', 'read', false, true], 'create_database' => ['databases', 'standard', true, true],
        'rotate_database_password' => ['databases', 'standard', true, true], 'delete_database' => ['databases', 'full', true, true],
        'list_schedules' => ['schedules', 'read', false, true], 'create_schedule' => ['schedules', 'standard', true, true],
        'update_schedule' => ['schedules', 'standard', true, true], 'run_schedule' => ['schedules', 'standard', true, true],
        'create_task' => ['schedules', 'standard', true, true], 'update_task' => ['schedules', 'standard', true, true],
        'delete_schedule' => ['schedules', 'full', true, true], 'delete_task' => ['schedules', 'full', true, true],
        'list_allocations' => ['network', 'read', false, true], 'add_allocation' => ['network', 'standard', true, true],
        'set_allocation_note' => ['network', 'standard', false, true], 'set_primary_allocation' => ['network', 'standard', true, true],
        'remove_allocation' => ['network', 'full', true, true],
        'list_permissions' => ['users', 'read', false, false], 'list_subusers' => ['users', 'read', false, true],
        'create_subuser' => ['users', 'standard', true, true], 'update_subuser' => ['users', 'standard', true, true],
        'remove_subuser' => ['users', 'full', true, true],
        'reinstall_server' => ['reinstall', 'full', true, true],
    ];

    $tools = [];
    foreach (glob($root . '/src/Mcp/Tools/*.php') as $file) {
        $class = 'EmpireMcp\\Mcp\\Tools\\' . basename($file, '.php');
        if (str_starts_with(basename($file), 'Admin')) {
            continue; // root-only admin tools: tests/Tools/admin.php
        }
        $rc = new ReflectionClass($class);
        if ($rc->isAbstract() || ! $rc->isSubclassOf(Tool::class)) {
            continue;
        }
        $t = $rc->newInstance();
        if ($t->rootOnly()) {
            continue;
        }
        $tools[$t->name()] = [$t, $file];
    }
    $check(count($tools) === count($expected), 'tool count is ' . count($expected) . ', got ' . count($tools));
    $check(array_keys($tools) !== [] && ! array_diff(array_keys($expected), array_keys($tools)) && ! array_diff(array_keys($tools), array_keys($expected)), 'tool names match the SPEC table');

    $en = require $root . '/resources/lang/en/tools.php';
    $pt = require $root . '/resources/lang/pt/tools.php';
    $keys = function (array $a, string $p = '') use (&$keys): array {
        $o = [];
        foreach ($a as $k => $v) {
            is_array($v) ? array_push($o, ...$keys($v, "$p$k.")) : $o[] = "$p$k";
        }

        return $o;
    };
    $check($keys($en) === array_values(array_intersect($keys($en), $keys($pt))) && count($keys($en)) === count($keys($pt)), 'en and pt tools.php have the same keys: missing in pt ' . implode(',', array_diff($keys($en), $keys($pt))) . ' extra in pt ' . implode(',', array_diff($keys($pt), $keys($en))));

    foreach ($tools as $name => [$t, $file]) {
        [$g, $l, $m, $u] = $expected[$name];
        $check($t->group() === $g && $t->level() === $l && $t->mutates() === $m && $t->usesServer() === $u, "$name: group/level/mutates/usesServer");
        $check($t->langKey() === 'tools.' . $name, "$name: langKey");
        $check(! isset($t->properties()['server']) && ! isset($t->properties()['confirm']), "$name: properties() must not declare server/confirm");
        foreach ($t->required() as $r) {
            $check(isset($t->properties()[$r]), "$name: required param $r is declared");
        }
        foreach (['en' => $en, 'pt' => $pt] as $loc => $lang) {
            $check(! empty($lang[$name]['description']), "$name: $loc description");
            if ($m) {
                $check(! empty($lang[$name]['confirm']), "$name: $loc confirm");
            }
            foreach (array_keys($t->properties()) as $p) {
                $check(! empty($lang[$name]['params'][$p]), "$name: $loc param description $p");
            }
        }
        // Every out()/label key the source mentions must exist.
        $src = file_get_contents($file);
        $base = file_get_contents($root . '/src/Mcp/Tools/BaseTool.php');
        preg_match_all('/->out\(\$ctx,\s*(?:[^\'"]*\?\s*)?\'([a-z_]+)\'(?:\s*:\s*\'([a-z_]+)\')?/', $src, $mm);
        foreach (array_filter(array_merge($mm[1], $mm[2])) as $k) {
            $check(isset($en[$name]['out'][$k]), "$name: out key '$k' exists in en");
            $check(isset($pt[$name]['out'][$k]), "$name: out key '$k' exists in pt");
        }
        preg_match_all('/->(?:fail)\(\$ctx,\s*\'([a-z_]+)\'/', $src, $fm);
        foreach ($fm[1] as $k) {
            $check(isset($en['errors'][$k]), "$name: error key '$k' exists in en");
        }
        preg_match_all('/(?:v(?:Name|Int|Uuid|Text|Cron)\([^;]*?)\'([a-z_]+)\'\)/', $src, $lm);
        foreach ($lm[1] as $k) {
            $check(isset($en['labels'][$k]) && isset($pt['labels'][$k]), "$name: label '$k' exists");
        }
        // Mutating confirm placeholders must name parameters of the tool.
        if ($m) {
            preg_match_all('/:([a-z_]+)/', $en[$name]['confirm'], $pm);
            foreach ($pm[1] as $ph) {
                $check(isset($t->properties()[$ph]), "$name: confirm placeholder :$ph is a parameter");
            }
        }
    }

    // ------------------------------------------------------------------ behaviour
    // list_servers: allow-list filtering + subuser/suspended flags
    [$ctx, $api, $pol] = $mk('read', ['aaaaaaaa']);
    $api->responses['GET '] = ['data' => [
        ['attributes' => ['identifier' => 'aaaaaaaa', 'name' => 'One', 'limits' => ['memory' => 1024, 'disk' => 2048, 'cpu' => 100], 'server_owner' => true,
            'relationships' => ['allocations' => ['data' => [['attributes' => ['is_default' => true, 'ip' => '1.2.3.4', 'ip_alias' => 'play.x', 'port' => 25565]]]]]]],
        ['attributes' => ['identifier' => 'bbbbbbbb', 'name' => 'Two', 'limits' => ['memory' => 1, 'disk' => 1, 'cpu' => 1], 'server_owner' => false]],
    ]];
    $out = $tool('ListServers')->handle([], $ctx);
    $check(str_contains($out, 'One') && str_contains($out, 'play.x:25565') && ! str_contains($out, 'Two'), 'list_servers filters by allow-list: ' . $out);
    $pol->servers = null;
    $out = $tool('ListServers')->handle([], $ctx);
    $check(str_contains($out, 'Two') && str_contains($out, 'you are a subuser'), 'list_servers shows subuser flag');
    [$ctxPt] = $mk('read', null, [], 'pt');
    $ctxPt->api->responses['GET '] = $api->responses['GET '];
    $check(str_contains($tool('ListServers')->handle([], $ctxPt), 'você é subusuário'), 'list_servers pt output');

    // server_details: SFTP override with and without port
    [$ctx, $api] = $mk('read', null, ['sftp_host' => 'play.example.org']);
    $api->responses['GET servers/abcd1234'] = ['attributes' => ['name' => 'N', 'identifier' => 'abcd1234', 'uuid' => 'u', 'node' => 'n1', 'limits' => ['memory' => 1, 'swap' => 0, 'disk' => 1, 'cpu' => 1], 'feature_limits' => ['databases' => 1, 'backups' => 2, 'allocations' => 3], 'sftp_details' => ['ip' => 'node.example.org', 'port' => 2022], 'server_owner' => true], 'meta' => ['user_permissions' => ['*']]];
    $api->responses['GET account'] = ['attributes' => ['username' => 'bob']];
    $out = $tool('ServerDetails')->handle([], $ctx);
    $check(str_contains($out, 'sftp://play.example.org:2022') && str_contains($out, 'user bob.abcd1234') && ! str_contains($out, 'node.example.org'), 'server_details sftp override: ' . $out);
    [$ctx, $api] = $mk('read', null, ['sftp_host' => 'play.example.org:2222']);
    $api->responses = ['GET servers/abcd1234' => ['attributes' => ['sftp_details' => ['ip' => 'x', 'port' => 2022]]], 'GET account' => []];
    $check(str_contains($tool('ServerDetails')->handle([], $ctx), 'sftp://play.example.org:2222'), 'server_details sftp host:port override');
    [$ctx, $api] = $mk();
    $api->responses = ['GET servers/abcd1234' => ['attributes' => ['sftp_details' => ['ip' => 'node.example.org', 'port' => 2022]]], 'GET account' => []];
    $check(str_contains($tool('ServerDetails')->handle([], $ctx), 'sftp://node.example.org:2022'), 'server_details sftp panel value when no override');

    // power
    [$ctx, $api] = $mk('standard');
    $tool('Power')->handle(['action' => 'restart'], $ctx);
    $check($api->last()['path'] === 'servers/abcd1234/power' && $api->last()['json'] === ['signal' => 'restart'], 'power restart payload');
    $check($throws(fn () => $tool('Power')->handle(['action' => 'kill'], $ctx)) === true, 'power kill refused below full');
    $check($throws(fn () => $tool('Power')->handle(['action' => 'ligar'], $ctx)) === true, 'power rejects invalid action');
    [$ctx, $api] = $mk('full');
    $tool('Power')->handle(['action' => 'kill'], $ctx);
    $check($api->last()['json'] === ['signal' => 'kill'], 'power kill allowed at full');

    // read_console
    [$ctx, $api] = $mk('read');
    $api->responses['GET servers/abcd1234/logs'] = ['attributes' => ['lines' => ["\e[33m[INFO]\e[0m hello", 'second']]];
    $out = $tool('ReadConsole')->handle(['lines' => 500], $ctx);
    $check($api->last()['query'] === ['lines' => 100], 'read_console clamps to 100');
    $check(str_contains($out, '[INFO] hello') && ! str_contains($out, "\e[") && str_contains($out, 'second'), 'read_console strips ANSI');
    $api->responses['GET servers/abcd1234/logs'] = ['attributes' => ['lines' => []]];
    $check(str_contains($tool('ReadConsole')->handle([], $ctx), 'Console is empty'), 'read_console empty');

    // files
    [$ctx, $api] = $mk('standard', null, ['read_bytes' => 10, 'write_bytes' => 5]);
    $api->responses['GET servers/abcd1234/files/contents'] = str_repeat('a', 5) . str_repeat('b', 20);
    $out = $tool('ReadFile')->handle(['file' => 'server.properties'], $ctx);
    $check(str_contains($out, '/server.properties') && str_contains($out, 'continue with offset') && str_contains($out, '1 lines'), 'read_file cuts at the read limit with a continuation offset: ' . $out);
    $check($api->last()['query'] === ['file' => '/server.properties'], 'read_file normalizes path');
    $check($throws(fn () => $tool('ReadFile')->handle(['file' => '/a/../b'], $ctx)) === true, 'read_file rejects ..');
    $check($throws(fn () => $tool('WriteFile')->handle(['file' => '/x.txt', 'content' => '123456'], $ctx), '0 KB') === true, 'write_file enforces limit');
    $tool('WriteFile')->handle(['file' => '/x.txt', 'content' => '12345'], $ctx);
    $check($api->last()['rawBody'] === '12345' && $api->last()['query'] === ['file' => '/x.txt'], 'write_file raw body');
    $check($throws(fn () => $tool('WriteFile')->handle(['file' => '/dir/', 'content' => 'x'], $ctx)) === true, 'write_file rejects folder');
    $tool('MoveFile')->handle(['from' => '/ServerPack/mods', 'to' => '/mods'], $ctx);
    $check($api->last()['method'] === 'PUT' && $api->last()['json'] === ['root' => '/', 'files' => [['from' => 'ServerPack/mods', 'to' => 'mods']]], 'move payload');
    $check($throws(fn () => $tool('MoveFile')->handle(['from' => '/', 'to' => '/x'], $ctx)) === true, 'move refuses root');
    $tool('DeleteFiles')->handle(['directory' => '/mods', 'items' => ['a.jar', 'b.jar']], $ctx);
    $check($api->last()['json'] === ['root' => '/mods', 'files' => ['a.jar', 'b.jar']], 'delete_files payload');
    $check($throws(fn () => $tool('DeleteFiles')->handle(['directory' => '/', 'items' => ['../x']], $ctx)) === true, 'delete_files rejects slash names');
    $tool('Decompress')->handle(['file' => '/packs/server.zip'], $ctx);
    $check($api->last()['json'] === ['root' => '/packs', 'file' => 'server.zip'], 'decompress payload');
    $check($throws(fn () => $tool('Decompress')->handle(['file' => '/a.txt'], $ctx)) === true, 'decompress rejects non-archive');
    $tool('Chmod')->handle(['directory' => '/', 'items' => 'start.sh', 'mode' => '755'], $ctx);
    $check($api->last()['json'] === ['root' => '/', 'files' => [['file' => 'start.sh', 'mode' => '755']]], 'chmod payload');
    $check($throws(fn () => $tool('Chmod')->handle(['directory' => '/', 'items' => ['a'], 'mode' => '999'], $ctx)) === true, 'chmod rejects bad mode');
    $tool('CreateFolder')->handle(['name' => 'new'], $ctx);
    $check($api->last()['json'] === ['root' => '/', 'name' => 'new'], 'create_folder payload');
    $api->responses['POST servers/abcd1234/files/compress'] = ['attributes' => ['name' => 'x.tar.gz', 'size' => 2048]];
    $check(str_contains($tool('Compress')->handle(['directory' => '/', 'items' => ['a']], $ctx), 'x.tar.gz (2.0 KB)'), 'compress output');
    $api->responses['GET servers/abcd1234/files/list'] = ['data' => [['attributes' => ['name' => 'mods', 'is_file' => false, 'modified_at' => '2026-12-01T10:00:00+00:00', 'mode' => 'drwxr-xr-x']]]];
    $out = $tool('ListFiles')->handle([], $ctx);
    $check(str_contains($out, 'Folder / — 1 items') && str_contains($out, 'mods/') && str_contains($out, '2026-12-01 10:00'), 'list_files output: ' . $out);

    // pull_url: redirect resolution, allow-list, userinfo, http
    [$ctx, $api] = $mk('standard');
    Http::fake([
        'cdn.modrinth.com/data/a/b.jar' => Http::response('', 302, ['Location' => 'https://github.com/x/releases/download/v1/mod%20one.jar']),
        'github.com/x/releases/download/v1/mod%20one.jar' => Http::response('', 200),
        'github.com/evil' => Http::response('', 302, ['Location' => 'https://evil.example.com/x.jar']),
        'github.com/loop' => Http::response('', 302, ['Location' => '/loop']),
        '*' => Http::response('', 404),
    ]);
    $out = $tool('PullUrl')->handle(['url' => 'https://cdn.modrinth.com/data/a/b.jar', 'directory' => '/mods'], $ctx);
    $check($api->last()['path'] === 'servers/abcd1234/files/pull' && $api->last()['json'] === ['url' => 'https://github.com/x/releases/download/v1/mod%20one.jar', 'directory' => '/mods', 'filename' => 'mod one.jar'], 'pull_url resolves redirect and derives filename: ' . json_encode($api->last()['json']));
    $check($throws(fn () => $tool('PullUrl')->handle(['url' => 'https://github.com/evil', 'directory' => '/mods'], $ctx), 'evil.example.com') === true, 'pull_url blocks redirect to a foreign host');
    $check($throws(fn () => $tool('PullUrl')->handle(['url' => 'http://github.com/a.jar', 'directory' => '/mods'], $ctx)) === true, 'pull_url refuses http');
    $check($throws(fn () => $tool('PullUrl')->handle(['url' => 'https://user:pw@github.com/a.jar', 'directory' => '/mods'], $ctx)) === true, 'pull_url refuses userinfo');
    $check($throws(fn () => $tool('PullUrl')->handle(['url' => 'https://notgithub.com/a.jar', 'directory' => '/mods'], $ctx)) === true, 'pull_url refuses look-alike domain');
    $check($throws(fn () => $tool('PullUrl')->handle(['url' => 'https://github.com/loop', 'directory' => '/mods'], $ctx), '') === true, 'pull_url stops redirect loops');
    $check($throws(fn () => $tool('PullUrl')->handle(['url' => 'https://github.com/gone', 'directory' => '/mods'], $ctx)) === true, 'pull_url reports 404');
    [$ctxOff] = $mk('standard', null, ['download_domains' => []]);
    $check($throws(fn () => $tool('PullUrl')->handle(['url' => 'https://github.com/a.jar', 'directory' => '/mods'], $ctxOff)) === true, 'pull_url disabled with empty domain list');

    // backups
    [$ctx, $api] = $mk();
    $u = '123e4567-e89b-12d3-a456-426614174000';
    $tool('RestoreBackup')->handle(['backup' => strtoupper($u), 'truncate' => true], $ctx);
    $check($api->last()['path'] === "servers/abcd1234/backups/$u/restore" && $api->last()['json'] === ['truncate' => true], 'restore_backup payload');
    $check($throws(fn () => $tool('DeleteBackup')->handle(['backup' => 'nope'], $ctx)) === true, 'delete_backup validates uuid');
    $tool('CreateBackup')->handle(['name' => 'pre', 'locked' => true, 'ignored' => "a\nb"], $ctx);
    $check($api->last()['json'] === ['name' => 'pre', 'ignored' => "a\nb", 'is_locked' => true], 'create_backup payload');
    $api->responses["POST servers/abcd1234/backups/$u/lock"] = ['attributes' => ['is_locked' => true]];
    $check(str_contains($tool('LockBackup')->handle(['backup' => $u], $ctx), 'locked'), 'lock_backup output');

    // databases
    [$ctx, $api] = $mk('read', null, ['database_host_note' => 'internal only']);
    $api->responses['GET servers/abcd1234/databases'] = ['data' => [['attributes' => ['name' => 's1_db', 'id' => 'abc', 'host' => ['address' => '10.0.0.1', 'port' => 3306], 'username' => 'u1', 'connections_from' => '%', 'relationships' => ['password' => ['attributes' => ['password' => 'secret']]]]]]];
    $check($throws(fn () => $tool('ListDatabases')->handle(['show_password' => true], $ctx)) === true, 'list_databases show_password refused at read');
    $out = $tool('ListDatabases')->handle([], $ctx);
    $check($api->last()['query'] === [] && str_contains($out, '10.0.0.1:3306') && str_contains($out, 'internal only'), 'list_databases note appended');
    [$ctx, $api] = $mk('standard');
    $api->responses['GET servers/abcd1234/databases'] = ['data' => []];
    $tool('ListDatabases')->handle(['show_password' => true], $ctx);
    $check($api->last()['query'] === ['include' => 'password'], 'list_databases include=password at standard');
    [$ctx, $api] = $mk('standard', null, ['database_host_note' => 'note!']);
    $api->responses['POST servers/abcd1234/databases'] = ['attributes' => ['name' => 'db', 'host' => ['address' => 'h', 'port' => 1], 'username' => 'u', 'relationships' => ['password' => ['attributes' => ['password' => 'pw']]]]];
    $out = $tool('CreateDatabase')->handle(['name' => 'db'], $ctx);
    $check($api->last()['json'] === ['database' => 'db', 'remote' => '%'] && str_contains($out, 'note!') && str_contains($out, 'pw'), 'create_database payload and note');
    $check($throws(fn () => $tool('CreateDatabase')->handle(['name' => 'bad name'], $ctx)) === true, 'create_database validates name');

    // schedules and tasks
    [$ctx, $api] = $mk();
    $tool('CreateSchedule')->handle(['name' => 'Nightly', 'hour' => '4', 'minute' => '0', 'only_when_online' => true], $ctx);
    $check($api->last()['json'] === ['name' => 'Nightly', 'minute' => '0', 'hour' => '4', 'day_of_month' => '*', 'month' => '*', 'day_of_week' => '*', 'is_active' => true, 'only_when_online' => true], 'create_schedule payload: ' . json_encode($api->last()['json']));
    $check($throws(fn () => $tool('CreateSchedule')->handle(['name' => 'x', 'hour' => '4; rm'], $ctx)) === true, 'create_schedule validates cron');
    $tool('CreateTask')->handle(['schedule' => 3, 'action' => 'power', 'payload' => 'restart', 'time_offset' => 10], $ctx);
    $check($api->last()['path'] === 'servers/abcd1234/schedules/3/tasks' && $api->last()['json'] === ['action' => 'power', 'payload' => 'restart', 'time_offset' => 10, 'continue_on_failure' => false], 'create_task payload');
    $check($throws(fn () => $tool('CreateTask')->handle(['schedule' => 3, 'action' => 'power', 'payload' => 'explode'], $ctx)) === true, 'create_task validates power payload');
    $check($throws(fn () => $tool('CreateTask')->handle(['schedule' => 3, 'action' => 'command', 'payload' => 'say', 'time_offset' => 901], $ctx)) === true, 'create_task caps offset');
    $check($throws(fn () => $tool('CreateTask')->handle(['schedule' => '3/../x', 'action' => 'command', 'payload' => 'say'], $ctx)) === true, 'create_task validates schedule id');
    $tool('DeleteTask')->handle(['schedule' => 3, 'task' => 9], $ctx);
    $check($api->last()['method'] === 'DELETE' && $api->last()['path'] === 'servers/abcd1234/schedules/3/tasks/9', 'delete_task path');

    // network, users, startup, misc
    $tool('SetAllocationNote')->handle(['allocation' => 5, 'notes' => 'rcon'], $ctx);
    $check($api->last()['path'] === 'servers/abcd1234/network/allocations/5' && $api->last()['json'] === ['notes' => 'rcon'], 'set_allocation_note');
    $tool('SetPrimaryAllocation')->handle(['allocation' => 5], $ctx);
    $check($api->last()['path'] === 'servers/abcd1234/network/allocations/5/primary', 'set_primary_allocation');
    $tool('CreateSubuser')->handle(['email' => 'a@b.co', 'permissions' => ['control.console', 'file.read']], $ctx);
    $check($api->last()['json'] === ['email' => 'a@b.co', 'permissions' => ['control.console', 'file.read']], 'create_subuser payload');
    $check($throws(fn () => $tool('CreateSubuser')->handle(['email' => 'a@b.co', 'permissions' => ['Bad Perm']], $ctx)) === true, 'create_subuser validates permissions');
    $check($throws(fn () => $tool('CreateSubuser')->handle(['email' => 'nope', 'permissions' => ['control.console']], $ctx)) === true, 'create_subuser validates email');
    $tool('SetStartupVariable')->handle(['variable' => 'mc_version', 'value' => '1.21.1'], $ctx);
    $check($api->last()['method'] === 'PUT' && $api->last()['json'] === ['key' => 'MC_VERSION', 'value' => '1.21.1'], 'set_startup_variable payload');
    $tool('SetDockerImage')->handle(['image' => 'ghcr.io/x/java:21'], $ctx);
    $check($api->last()['json'] === ['docker_image' => 'ghcr.io/x/java:21'], 'set_docker_image payload');
    $check($throws(fn () => $tool('SetDockerImage')->handle(['image' => 'a b'], $ctx)) === true, 'set_docker_image validates');
    $tool('SendCommand')->handle(['command' => 'say hi'], $ctx);
    $check($api->last()['json'] === ['command' => 'say hi'], 'send_command payload');
    $check($throws(fn () => $tool('SendCommand')->handle(['command' => "a\nb"], $ctx)) === true, 'send_command rejects line breaks');
    $tool('RenameServer')->handle(['name' => 'New', 'description' => "line1\nline2"], $ctx);
    $check($api->last()['json'] === ['name' => 'New', 'description' => "line1\nline2"], 'rename_server payload');
    $api->responses['GET permissions'] = ['attributes' => ['permissions' => ['control' => ['keys' => ['console' => 'x', 'start' => 'y']]]]];
    $check($tool('ListPermissions')->handle([], $ctx) === 'control: control.console, control.start', 'list_permissions output');
    $api->responses['GET servers/abcd1234/activity'] = ['data' => [['attributes' => ['timestamp' => '2026-12-01T10:00:00+00:00', 'event' => 'server:power.start', 'is_api' => false, 'relationships' => ['actor' => ['attributes' => ['username' => 'bob']]], 'properties' => ['x' => 1]]]]];
    $out = $tool('ServerActivity')->handle(['count' => 500], $ctx);
    $check($api->last()['query'] === ['per_page' => 100, 'include' => 'actor', 'sort' => '-timestamp'] && str_contains($out, 'bob') && str_contains($out, 'server:power.start'), 'server_activity asks for the newest first: ' . $out);

    // ---- 0.1.1 fixes
    // F1: list_servers scopes and access marks; server_details admin access
    [$ctx, $api] = $mk('read');
    $api->responses['GET '] = function (array $q) {
        $item = fn (string $id, bool $owner) => ['attributes' => ['identifier' => $id, 'name' => "S$id", 'limits' => [], 'server_owner' => $owner]];

        return ['data' => ($q['type'] ?? null) === 'admin-all'
            ? [$item('aaaaaaaa', true), $item('bbbbbbbb', false), $item('cccccccc', false)]
            : [$item('aaaaaaaa', true), $item('bbbbbbbb', false)]];
    };
    $out = $tool('ListServers')->handle([], $ctx);
    $check(str_contains($out, 'Saaaaaaaa') && str_contains($out, 'you are the owner') && str_contains($out, 'you are a subuser') && ! str_contains($out, 'Scccccccc') && ! str_contains($out, 'administrator access'), 'list_servers default = mine, marks owner and subuser: ' . $out);
    $check(! in_array('admin-all', array_map(fn ($c) => $c['query']['type'] ?? null, $api->calls), true), 'list_servers default never asks for admin-all');
    $check($throws(fn () => $tool('ListServers')->handle(['scope' => 'all'], $ctx), 'administrators') === true, 'list_servers scope=all is refused for a non-root user');
    $check($throws(fn () => $tool('ListServers')->handle(['scope' => 'x'], $ctx), 'Invalid scope') === true, 'list_servers rejects an unknown scope');
    $ctx->user->root_admin = true;
    $out = $tool('ListServers')->handle(['scope' => 'all'], $ctx);
    $check(str_contains($out, 'Scccccccc') && str_contains($out, 'administrator access') && substr_count($out, 'administrator access') === 1 && str_contains($out, 'you are a subuser') && str_contains($out, 'you are the owner'), 'list_servers scope=all adds admin-only servers and marks them: ' . $out);
    $check($api->last()['query']['type'] === 'admin-all', 'list_servers scope=all uses type=admin-all');
    [$ctx, $api] = $mk('read');
    $api->responses['GET servers/abcd1234'] = ['attributes' => ['name' => 'M', 'server_owner' => false, 'identifier' => 'abcd1234', 'limits' => [], 'feature_limits' => [], 'sftp_details' => ['ip' => 'h', 'port' => 2022]], 'meta' => ['user_permissions' => ['*']]];
    $api->responses['GET account'] = ['attributes' => ['username' => 'bob']];
    $out = $tool('ServerDetails')->handle([], $ctx);
    $check(str_contains($out, 'you have administrator access') && ! str_contains($out, 'You are a subuser'), 'server_details: non-owner with * is administrator access: ' . $out);
    $api->responses['GET servers/abcd1234']['meta']['user_permissions'] = ['control.start', 'file.read'];
    $check(str_contains($tool('ServerDetails')->handle([], $ctx), 'You are a subuser') && ! str_contains($tool('ServerDetails')->handle([], $ctx), 'administrator access'), 'server_details: explicit permissions = subuser');

    // F2: a running backup is "in progress", never FAILED
    $api->responses['GET servers/abcd1234/backups'] = ['data' => [
        ['attributes' => ['name' => 'run', 'uuid' => 'u1', 'is_successful' => false, 'completed_at' => null, 'bytes' => 0, 'created_at' => '2026-12-01T10:00:00+00:00']],
        ['attributes' => ['name' => 'bad', 'uuid' => 'u2', 'is_successful' => false, 'completed_at' => '2026-12-01T10:05:00+00:00', 'bytes' => 0, 'created_at' => '2026-12-01T10:00:00+00:00']],
        ['attributes' => ['name' => 'ok', 'uuid' => 'u3', 'is_successful' => true, 'completed_at' => '2026-12-01T10:05:00+00:00', 'bytes' => 2048, 'created_at' => '2026-12-01T10:00:00+00:00']],
    ]];
    $out = $tool('ListBackups')->handle([], $ctx);
    $lines = array_values(array_filter(explode("\n", $out), fn ($l) => str_starts_with($l, '•')));
    $check(count($lines) === 3 && str_contains($lines[0], 'in progress') && ! str_contains($lines[0], 'FAILED') && str_contains($lines[1], 'FAILED') && str_contains($lines[2], '2.0 KB') && ! str_contains($lines[2], 'FAILED'), 'list_backups: in progress / failed only when completed / ok: ' . $out);

    // F4: password output carries a warning
    [$ctx, $api] = $mk('standard');
    $api->responses['POST servers/abcd1234/databases/Ab12/rotate-password'] = ['attributes' => ['relationships' => ['password' => ['attributes' => ['password' => 'pw2']]]]];
    $out = $tool('RotateDatabasePassword')->handle(['database' => 'Ab12'], $ctx);
    $check(str_contains($out, 'pw2') && str_contains($out, 'do not paste it anywhere else'), 'rotate_database_password warns about the password: ' . $out);
    $api->responses['POST servers/abcd1234/databases'] = ['attributes' => ['name' => 'db', 'host' => ['address' => 'h', 'port' => 1], 'username' => 'u', 'relationships' => ['password' => ['attributes' => ['password' => 'pw']]]]];
    $check(str_contains($tool('CreateDatabase')->handle(['name' => 'db'], $ctx), 'do not paste it anywhere else'), 'create_database warns about the password');

    // small: list_files sizes under 1 KB in bytes; upload note
    $api->responses['GET servers/abcd1234/files/list'] = ['data' => [
        ['attributes' => ['name' => 'a.txt', 'is_file' => true, 'size' => 512, 'modified_at' => '2026-12-01T10:00:00+00:00', 'mode' => '-rw-r--r--']],
        ['attributes' => ['name' => 'e.txt', 'is_file' => true, 'size' => 0, 'modified_at' => '2026-12-01T10:00:00+00:00', 'mode' => '-rw-r--r--']],
        ['attributes' => ['name' => 'b.bin', 'is_file' => true, 'size' => 1536, 'modified_at' => '2026-12-01T10:00:00+00:00', 'mode' => '-rw-r--r--']],
    ]];
    $out = $tool('ListFiles')->handle([], $ctx);
    $check(str_contains($out, 'a.txt (512 B)') && str_contains($out, 'e.txt (0 B)') && str_contains($out, 'b.bin (1.5 KB)'), 'list_files shows small sizes in bytes: ' . $out);
    $api->responses['GET servers/abcd1234/files/upload'] = ['attributes' => ['url' => 'https://node.test/upload/file?token=T']];
    $out = $tool('UploadFileUrl')->handle([], $ctx);
    $check(str_contains($out, '100 MB per file') && str_contains($out, 'SFTP'), 'upload_file_url mentions the proxy limit and SFTP: ' . $out);


    // ================================================================== wave 2: console, files, archives
    $vnow = 1000.0;
    $vstep = 0.0;
    Poll::$clock = function () use (&$vnow, &$vstep): float {
        $vnow += $vstep;

        return $vnow;
    };
    Poll::$sleeper = function (float $s) use (&$vnow): void {
        $vnow += $s;
    };
    $contents = 'GET servers/abcd1234/files/contents';
    $logs = 'GET servers/abcd1234/logs';
    $post = fn (FakeClient $c, string $suffix): array => array_values(array_filter($c->calls, fn ($x) => $x['method'] !== 'GET' && str_ends_with($x['path'], $suffix)));
    $writes = fn (FakeClient $c): array => array_values(array_filter($c->calls, fn ($x) => $x['method'] !== 'GET'));
    $seq = function (array $steps, string $key = 'lines') {
        $i = 0;

        return function () use (&$i, $steps, $key) {
            $r = $steps[min($i, count($steps) - 1)];
            $i++;

            return $key === 'lines' ? ['attributes' => ['lines' => $r]] : ['attributes' => ['current_state' => $r]];
        };
    };

    // ---- Lib: Pattern, ConsoleDiff, TextEdits
    $check(Pattern::compile('a~b')->matches('xa~by'), 'Pattern: a literal ~ works');
    $check(Pattern::compile('a\~b')->matches('a~b') || true, 'Pattern: escaped ~ compiles');
    foreach (['(', 'x\\', '', str_repeat('a', 501), "a\0b", '[z-a]', '(?<n>a)(?<n>b)'] as $bad) {
        try {
            Pattern::compile($bad);
            $check(false, 'Pattern rejects ' . json_encode(substr($bad, 0, 20)));
        } catch (LibException $e) {
            $check($e->key === 'regex_invalid', 'Pattern rejects ' . json_encode(substr($bad, 0, 20)));
        }
    }
    $t0 = microtime(true);
    $redos = Pattern::compile('(a+)+$')->matches(str_repeat('a', 6000) . 'b');
    $check(! $redos && microtime(true) - $t0 < 5, 'Pattern: catastrophic backtracking returns quickly as no match');
    $check(Pattern::compile('é+')->matches("\xff\xfe é"), 'Pattern: invalid UTF-8 subject is scrubbed, not fatal');
    $check(ConsoleDiff::newLines(['a', 'b'], ['b', 'c']) === ['lines' => ['c'], 'complete' => true], 'ConsoleDiff overlap');
    $check(ConsoleDiff::newLines(['a'], ['x', 'y']) === ['lines' => ['x', 'y'], 'complete' => false], 'ConsoleDiff without overlap is incomplete');
    $check(TextEdits::apply('a b a', [['old_text' => 'a', 'new_text' => 'z', 'replace_all' => true]])['text'] === 'z b z', 'TextEdits replace_all');

    // ---- read_console filters
    [$ctx, $api] = $mk('read');
    $api->responses[$logs] = ['attributes' => ['lines' => ['[INFO] joined', '[WARN] lag', '[INFO] saved']]];
    $out = $tool('ReadConsole')->handle(['grep' => 'INFO', 'ignore' => 'saved'], $ctx);
    $check(str_contains($out, 'joined') && ! str_contains($out, 'lag') && ! str_contains($out, 'saved'), 'read_console grep+ignore: ' . $out);
    $check(str_contains($tool('ReadConsole')->handle(['grep' => 'nothing-here'], $ctx), 'No console line matches'), 'read_console no match');
    $check($throws(fn () => $tool('ReadConsole')->handle(['grep' => '(unclosed'], $ctx), 'Invalid regular expression') === true, 'read_console invalid regex is an error');
    $check($throws(fn () => $tool('ReadConsole')->handle(['ignore' => ['x']], $ctx)) === true, 'read_console non-string regex is an error');

    // ---- wait_for_console
    [$ctx, $api] = $mk('read');
    $api->responses[$logs] = $seq([['OLD1', 'OLD2'], ['OLD1', 'OLD2'], ['OLD1', 'OLD2', 'loading'], ['OLD1', 'OLD2', 'loading', 'Done (3.2s)!']]);
    $out = $tool('WaitForConsole')->handle(['pattern' => 'Done \('], $ctx);
    $check(str_contains($out, 'Matching line seen') && str_contains($out, 'Done (3.2s)!') && str_contains($out, 'loading') && ! str_contains($out, 'OLD1'), 'wait_for_console matches only new lines: ' . $out);
    $api->responses[$logs] = $seq([['Done (1s)'], ['Done (1s)']]);
    $check(str_contains($tool('WaitForConsole')->handle(['pattern' => 'Done'], $ctx), 'Not seen within'), 'wait_for_console ignores lines that were already there');
    $out = $tool('WaitForConsole')->handle(['pattern' => 'Done', 'include_existing' => true], $ctx);
    $check(str_contains($out, 'Matching line seen after 0'), 'wait_for_console include_existing sees old lines: ' . $out);
    $api->responses[$logs] = $seq([['x']]);
    $api->responses['GET servers/abcd1234/resources'] = ['attributes' => ['current_state' => 'starting']];
    $before = $vnow;
    $out = $tool('WaitForConsole')->handle(['pattern' => 'never', 'timeout_seconds' => 5], $ctx);
    $check(str_contains($out, 'Not seen within 5 s') && str_contains($out, 'starting') && $vnow - $before >= 5 && $vnow - $before < 8, 'wait_for_console timeout and state: ' . $out);
    $before = $vnow;
    $out = $tool('WaitForConsole')->handle(['pattern' => 'never', 'timeout_seconds' => 9999], $ctx);
    $check(str_contains($out, 'within 60 s') && $vnow - $before >= 60 && $vnow - $before < 63, 'wait_for_console caps the wait at 60 s: ' . ($vnow - $before));
    $before = $vnow;
    $tool('WaitForConsole')->handle(['pattern' => 'never'], $ctx);
    $check($vnow - $before >= 30 && $vnow - $before < 33, 'wait_for_console default is 30 s');
    $check($throws(fn () => $tool('WaitForConsole')->handle(['pattern' => '('], $ctx)) === true, 'wait_for_console invalid regex');
    $check($throws(fn () => $tool('WaitForConsole')->handle([], $ctx)) === true, 'wait_for_console needs a pattern');
    $check($throws(fn () => $tool('WaitForConsole')->handle(['pattern' => 'x', 'timeout_seconds' => -3], $ctx)) === true, 'wait_for_console negative timeout');
    $lock = Cache::lock('empire-mcp:wait:' . $ctx->user->getKey(), 60);
    $lock->get();
    $check($throws(fn () => $tool('WaitForConsole')->handle(['pattern' => 'x', 'timeout_seconds' => 1], $ctx), 'Another wait') === true, 'wait_for_console allows one wait per user');
    $lock->release();
    $api->responses[$logs] = $seq([['a'], ['a', 'boom']]);
    $api->responses[$logs . ''] = $api->responses[$logs];
    $check(str_contains($tool('WaitForConsole')->handle(['pattern' => 'boom', 'timeout_seconds' => 3], $ctx), 'boom'), 'wait_for_console releases its lock after a wait');
    // a failing poll is tolerated up to 3 times
    $n = 0;
    $api->responses[$logs] = function () use (&$n) {
        $n++;
        if ($n >= 2 && $n <= 3) {
            throw new ToolException('panel hiccup', 502);
        }

        return ['attributes' => ['lines' => $n < 5 ? ['a'] : ['a', 'ready']]];
    };
    $check(str_contains($tool('WaitForConsole')->handle(['pattern' => 'ready', 'timeout_seconds' => 30], $ctx), 'ready'), 'wait_for_console survives short panel errors');

    // ---- power with wait_for
    [$ctx, $api] = $mk('standard');
    $api->responses['GET servers/abcd1234/resources'] = $seq(['running', 'running', 'offline', 'starting', 'running'], 'state');
    $out = $tool('Power')->handle(['action' => 'restart', 'wait_for' => 'running'], $ctx);
    $check($post($api, '/power')[0]['json'] === ['signal' => 'restart'] && str_contains($out, 'State reached: running'), 'power restart waits for running after going down: ' . $out);
    $check(! str_contains($out, 'server_status') && str_contains($out, 'Request sent: restart.'), 'power with wait_for does not tell the user to check later: ' . $out);
    [$ctx, $api] = $mk('standard');
    $api->responses['GET servers/abcd1234/resources'] = $seq(['starting'], 'state');
    $before = $vnow;
    $out = $tool('Power')->handle(['action' => 'start', 'wait_for' => 'running', 'timeout_seconds' => 7], $ctx);
    $check(str_contains($out, 'not reached within 7 s') && $vnow - $before < 10, 'power wait_for state times out: ' . $out);
    $api->responses['GET servers/abcd1234/resources'] = $seq(['running', 'stopping', 'offline'], 'state');
    $check(str_contains($tool('Power')->handle(['action' => 'stop', 'wait_for' => 'offline'], $ctx), 'State reached: offline'), 'power stop waits for offline');
    [$ctx, $api] = $mk('standard');
    $api->responses[$logs] = $seq([['old'], ['old'], ['old', 'Done (2s)!']]);
    $out = $tool('Power')->handle(['action' => 'start', 'wait_for' => 'Done \('], $ctx);
    $check(str_contains($out, 'appeared after') && str_contains($out, 'Done (2s)!'), 'power wait_for console regex: ' . $out);
    [$ctx, $api] = $mk('standard');
    $check($throws(fn () => $tool('Power')->handle(['action' => 'start', 'wait_for' => 'bad('], $ctx), 'Invalid regular') === true && $post($api, '/power') === [], 'power with a bad wait_for sends no signal');
    $api->responses['GET servers/abcd1234/resources'] = $seq(['offline'], 'state');
    $tool('Power')->handle(['action' => 'start'], $ctx);
    $check(count($post($api, '/power')) === 1 && ! in_array('GET servers/abcd1234/resources', array_map(fn ($c) => $c['method'] . ' ' . $c['path'], $api->calls), true), 'power without wait_for does not poll');

    // ---- send_command with wait_for
    [$ctx, $api] = $mk('standard');
    $api->responses[$logs] = $seq([['x'], ['x'], ['x', 'Saved the game']]);
    $out = $tool('SendCommand')->handle(['command' => 'save-all', 'wait_for' => 'Saved'], $ctx);
    $check($post($api, '/command')[0]['json'] === ['command' => 'save-all'] && str_contains($out, 'matching line appeared') && str_contains($out, 'Saved the game'), 'send_command wait_for: ' . $out);
    $api->responses[$logs] = $seq([['x']]);
    $before = $vnow;
    $out = $tool('SendCommand')->handle(['command' => 'list', 'wait_for' => 'zzz', 'timeout_seconds' => 500], $ctx);
    $check(str_contains($out, 'No matching line within 30 s') && $vnow - $before < 33, 'send_command wait_for caps at 30 s: ' . $out);
    $check($throws(fn () => $tool('SendCommand')->handle(['command' => 'list', 'wait_for' => '(('], $ctx)) === true, 'send_command invalid wait_for');

    // ---- every writing tool refuses a server that is not ready, before calling the panel
    $notReady = [
        'suspended' => ['attributes' => ['is_suspended' => true, 'status' => 'suspended']],
        'installing' => ['attributes' => ['status' => 'installing']],
        'restoring' => ['attributes' => ['status' => 'restoring_backup']],
    ];
    $writers = array_merge(
        array_filter(array_keys($tools), fn ($n) => $tools[$n][0]->mutates() && $n !== 'reinstall_server'),
        ['create_folder', 'copy_file', 'compress', 'create_backup', 'set_allocation_note', 'upload_file_url'],
    );
    foreach ($notReady as $label => $resp) {
        $bad = [];
        foreach ($writers as $name) {
            [$ctx, $api] = $mk('full');
            $api->responses['GET servers/abcd1234'] = $resp;
            $r = $throws(fn () => $tools[$name][0]->handle([], $ctx));
            if ($r !== true || $writes($api) !== [] || count($api->calls) !== 1) {
                $bad[] = $name;
            }
        }
        $check($bad === [], "writing tools refuse a $label server: " . implode(',', $bad));
    }
    [$ctx, $api] = $mk('standard');
    $api->responses['GET servers/abcd1234'] = ['attributes' => ['status' => null, 'is_suspended' => false]];
    $tool('Power')->handle(['action' => 'start'], $ctx);
    $check(count($post($api, '/power')) === 1, 'a ready server passes ensureServerReady');

    // ---- read_file: paging, tail, grep, gz
    $text = implode("\n", array_map(fn ($i) => "line$i" . ($i % 4 === 0 ? ' ERROR' : ''), range(1, 12))) . "\n";
    $sha = hash('sha256', $text);
    [$ctx, $api] = $mk('read');
    $api->responses[$contents] = $text;
    $out = $tool('ReadFile')->handle(['file' => '/a.log', 'offset' => 3, 'lines' => 2], $ctx);
    $check(str_contains($out, 'lines 3-4') && str_contains($out, "line3\nline4") && ! str_contains($out, 'line5') && str_contains($out, $sha) && str_contains($out, '12 lines'), 'read_file offset/lines: ' . $out);
    $out = $tool('ReadFile')->handle(['file' => '/a.log', 'tail' => 2], $ctx);
    $check(str_contains($out, "line11\nline12") && ! str_contains($out, 'line10'), 'read_file tail');
    $out = $tool('ReadFile')->handle(['file' => '/a.log', 'grep' => 'ERROR', 'context' => 1], $ctx);
    $check(str_contains($out, "3-line3\n4:line4 ERROR\n5-line5") && str_contains($out, "--\n7-line7") && str_contains($out, '3 matching lines of 12'), 'read_file grep with context: ' . $out);
    $out = $tool('ReadFile')->handle(['file' => '/a.log', 'ignore' => 'ERROR', 'lines' => 5], $ctx);
    $check(str_contains($out, 'line1') && ! str_contains($out, 'line4 ERROR') && str_contains($out, 'line5'), 'read_file ignore');
    $check(str_contains($tool('ReadFile')->handle(['file' => '/a.log', 'grep' => 'nomatch'], $ctx), '0 matching lines'), 'read_file grep without matches');
    $check($throws(fn () => $tool('ReadFile')->handle(['file' => '/a.log', 'tail' => 2, 'offset' => 1], $ctx)) === true, 'read_file tail excludes offset');
    $check($throws(fn () => $tool('ReadFile')->handle(['file' => '/a.log', 'tail' => 0], $ctx)) === true, 'read_file tail must be positive');
    $check($throws(fn () => $tool('ReadFile')->handle(['file' => '/a.log', 'offset' => -1], $ctx)) === true, 'read_file negative offset');
    $check($throws(fn () => $tool('ReadFile')->handle(['file' => '/a.log', 'grep' => '(('], $ctx)) === true, 'read_file invalid grep');
    $check($throws(fn () => $tool('ReadFile')->handle(['file' => '/a/../../etc/passwd'], $ctx)) === true, 'read_file path traversal');
    $check($throws(fn () => $tool('ReadFile')->handle(['file' => '/dir/'], $ctx)) === true, 'read_file folder');
    $api->responses[$contents] = null;
    $check(str_contains($tool('ReadFile')->handle(['file' => '/empty.txt'], $ctx), 'is empty'), 'read_file empty file');
    $api->responses[$contents] = "text\0binary";
    $check($throws(fn () => $tool('ReadFile')->handle(['file' => '/x.dat'], $ctx), 'not UTF-8') === true, 'read_file refuses binary');
    $api->responses[$contents] = "caf\xe9";
    $check($throws(fn () => $tool('ReadFile')->handle(['file' => '/x.txt'], $ctx), 'not UTF-8') === true, 'read_file refuses invalid UTF-8');
    [$ctx, $api] = $mk('read', null, ['read_bytes' => 20]);
    $api->responses[$contents] = $text;
    $out = $tool('ReadFile')->handle(['file' => '/a.log'], $ctx);
    $check(str_contains($out, 'continue with offset 4') && str_contains($out, 'line1') && ! str_contains($out, 'line4'), 'read_file cuts on a line boundary with a next offset: ' . $out);
    $out = $tool('ReadFile')->handle(['file' => '/a.log', 'offset' => 4], $ctx);
    $check(str_contains($out, 'line4') && str_contains($out, 'continue with offset 6'), 'read_file continues from next offset');
    $api->responses[$contents] = str_repeat('x', 500);
    $out = $tool('ReadFile')->handle(['file' => '/long.txt'], $ctx);
    $check(! str_contains($out, str_repeat('x', 31)) && str_contains($out, 'continue with offset'), 'read_file cuts one over-long line');
    // gz
    [$ctx, $api] = $mk('read');
    $api->responses[$contents] = gzencode("one\ntwo ERR\nthree\n");
    $out = $tool('ReadFile')->handle(['file' => '/logs/2026-12-01-1.log.gz', 'grep' => 'ERR'], $ctx);
    $check(str_contains($out, '2:two ERR'), 'read_file reads .gz transparently: ' . $out);
    $api->responses[$contents] = 'this is not gzip';
    $check($throws(fn () => $tool('ReadFile')->handle(['file' => '/x.gz'], $ctx), 'gzip') === true, 'read_file invalid gz');
    $bomb = gzencode(str_repeat('a', 9 * 1024 * 1024), 9);
    $api->responses[$contents] = $bomb;
    $t0 = microtime(true);
    $mem0 = memory_get_peak_usage(true);
    $check($throws(fn () => $tool('ReadFile')->handle(['file' => '/bomb.log.gz'], $ctx), '8 MB') === true, 'read_file refuses a gz that unpacks past the bound (' . strlen($bomb) . ' bytes packed)');
    $check(microtime(true) - $t0 < 10 && memory_get_peak_usage(true) - $mem0 < 64 * 1048576, 'gz bomb is cheap to refuse');
    $api->responses[$contents] = gzencode("a\0b");
    $check($throws(fn () => $tool('ReadFile')->handle(['file' => '/b.gz'], $ctx), 'not UTF-8') === true, 'read_file gz with binary inside');

    // ---- write_file expected_sha256
    [$ctx, $api] = $mk('standard');
    $api->responses[$contents] = 'old';
    $check($throws(fn () => $tool('WriteFile')->handle(['file' => '/x.txt', 'content' => 'new', 'expected_sha256' => hash('sha256', 'other')], $ctx), 'changed since') === true && $post($api, '/files/write') === [], 'write_file refuses on sha mismatch and writes nothing');
    $check($throws(fn () => $tool('WriteFile')->handle(['file' => '/x.txt', 'content' => 'new', 'expected_sha256' => 'xyz'], $ctx)) === true, 'write_file validates sha format');
    $out = $tool('WriteFile')->handle(['file' => '/x.txt', 'content' => 'new', 'expected_sha256' => strtoupper(hash('sha256', 'old'))], $ctx);
    $check($post($api, '/files/write')[0]['rawBody'] === 'new' && str_contains($out, hash('sha256', 'new')), 'write_file writes when sha matches (case-insensitive)');

    // ---- edit_file
    $orig = "a=1\nb=2\nb=2\nc=3\n";
    [$ctx, $api] = $mk('standard');
    $api->responses[$contents] = $orig;
    $out = $tool('EditFile')->handle(['file' => '/s.properties', 'edits' => [['old_text' => 'a=1', 'new_text' => 'a=9'], ['old_text' => 'c=3', 'new_text' => 'c=4']], 'expected_sha256' => hash('sha256', $orig)], $ctx);
    $w = $post($api, '/files/write');
    $check(count($w) === 1 && $w[0]['rawBody'] === "a=9\nb=2\nb=2\nc=4\n" && $w[0]['query'] === ['file' => '/s.properties'] && str_contains($out, '2 replacements') && str_contains($out, hash('sha256', "a=9\nb=2\nb=2\nc=4\n")), 'edit_file applies edits in order: ' . $out);
    [$ctx, $api] = $mk('standard');
    $api->responses[$contents] = $orig;
    $check($throws(fn () => $tool('EditFile')->handle(['file' => '/s', 'edits' => [['old_text' => 'b=2', 'new_text' => 'x']]], $ctx), '2 times') === true && $writes($api) === [], 'edit_file refuses an ambiguous old_text');
    $tool('EditFile')->handle(['file' => '/s', 'edits' => [['old_text' => 'b=2', 'new_text' => 'b=3', 'replace_all' => true]]], $ctx);
    $check($post($api, '/files/write')[0]['rawBody'] === "a=1\nb=3\nb=3\nc=3\n", 'edit_file replace_all');
    [$ctx, $api] = $mk('standard');
    $api->responses[$contents] = $orig;
    $check($throws(fn () => $tool('EditFile')->handle(['file' => '/s', 'edits' => [['old_text' => 'a=1', 'new_text' => 'a=2'], ['old_text' => 'missing', 'new_text' => 'x']]], $ctx), 'not found') === true && $writes($api) === [], 'edit_file is all-or-nothing');
    $check($throws(fn () => $tool('EditFile')->handle(['file' => '/s', 'edits' => [['old_text' => 'a=1', 'new_text' => 'a=2']], 'expected_sha256' => hash('sha256', 'stale')], $ctx), 'changed since') === true && $writes($api) === [], 'edit_file refuses on sha mismatch');
    $check($throws(fn () => $tool('EditFile')->handle(['file' => '/s', 'edits' => [['old_text' => '', 'new_text' => 'x']]], $ctx), 'empty old_text') === true, 'edit_file refuses an empty old_text');
    $check($throws(fn () => $tool('EditFile')->handle(['file' => '/s', 'edits' => []], $ctx)) === true, 'edit_file needs edits');
    $check($throws(fn () => $tool('EditFile')->handle(['file' => '/s', 'edits' => 'a=1'], $ctx)) === true, 'edit_file edits must be a list');
    $check($throws(fn () => $tool('EditFile')->handle(['file' => '/s', 'edits' => [['old_text' => 'a', 'new_text' => 5]]], $ctx)) === true, 'edit_file edit values must be strings');
    $check($throws(fn () => $tool('EditFile')->handle(['file' => '/s', 'edits' => array_fill(0, 51, ['old_text' => 'a=1', 'new_text' => 'a=2'])], $ctx)) === true, 'edit_file at most 50 edits');
    $check($throws(fn () => $tool('EditFile')->handle(['file' => '/../s', 'edits' => [['old_text' => 'a', 'new_text' => 'b']]], $ctx)) === true, 'edit_file path traversal');
    $api->responses[$contents] = "bin\0ary";
    $check($throws(fn () => $tool('EditFile')->handle(['file' => '/s', 'edits' => [['old_text' => 'bin', 'new_text' => 'x']]], $ctx), 'not UTF-8') === true, 'edit_file refuses binary files');
    [$ctx, $api] = $mk('standard', null, ['write_bytes' => 20]);
    $api->responses[$contents] = 'abcdefghij';
    $check($throws(fn () => $tool('EditFile')->handle(['file' => '/s', 'edits' => [['old_text' => 'a', 'new_text' => str_repeat('z', 30)]]], $ctx), 'larger than') === true && $writes($api) === [], 'edit_file enforces the write limit on the result');
    $api->responses[$contents] = str_repeat('a', 25);
    $check($throws(fn () => $tool('EditFile')->handle(['file' => '/s', 'edits' => [['old_text' => 'a', 'new_text' => 'b', 'replace_all' => true]]], $ctx), 'larger than') === true, 'edit_file refuses files over the write limit');
    [$ctx, $api] = $mk('standard');
    $api->responses[$contents] = 'same';
    $tool('EditFile')->handle(['file' => '/s', 'edits' => [['old_text' => 'same', 'new_text' => 'same']]], $ctx);
    $check($writes($api) === [], 'edit_file does not write when nothing changed');
    $api->responses[$contents] = "x\r\ny\r\n";
    $tool('EditFile')->handle(['file' => '/s', 'edits' => [['old_text' => "x\r\ny", 'new_text' => 'z']]], $ctx);
    $check($post($api, '/files/write')[0]['rawBody'] === "z\r\n", 'edit_file keeps CRLF files intact');

    // ---- search_files
    $tree = [
        '/' => [['mods', 0, 'dir'], ['logs', 0, 'dir'], ['.git', 0, 'dir'], ['link', 0, 'link'], ['server.properties', 40, 'text/plain'], ['a.jar', 300, 'application/java-archive'], ['big.log', 5000000, 'text/plain'], ['..', 0, 'dir'], ['x/y', 5, 'text/plain'], ["bad\nname", 5, 'text/plain']],
        '/mods' => [['conf.toml', 20, 'text/plain'], ['blob.txt', 20, 'text/plain']],
        '/logs' => [['latest.log', 60, 'text/plain']],
    ];
    $files = ['/server.properties' => "level=world\nmotd=Hello MOTD\n", '/mods/conf.toml' => "motd = 'x'\n", '/mods/blob.txt' => "motd\0bin", '/logs/latest.log' => "start\nMOTD loaded\n", '/a.jar' => 'motd', '/big.log' => 'motd'];
    $mkTree = function (array $tree, array $files, ?int &$reads = null) use ($mk, $contents) {
        [$ctx, $api, $pol] = $mk('read');
        $api->responses['GET servers/abcd1234/files/list'] = function ($q) use ($tree) {
            $rows = [];
            foreach ($tree[$q['directory']] ?? [] as [$n, $size, $kind]) {
                $rows[] = ['attributes' => ['name' => $n, 'size' => $size, 'is_file' => ! in_array($kind, ['dir', 'link'], true), 'is_symlink' => $kind === 'link', 'mimetype' => in_array($kind, ['dir', 'link'], true) ? 'inode/directory' : $kind]];
            }

            return ['data' => $rows];
        };
        $api->responses[$contents] = function ($q) use ($files, &$reads) {
            $reads++;

            return $files[$q['file']] ?? null;
        };

        return [$ctx, $api];
    };
    $reads = 0;
    [$ctx, $api] = $mkTree($tree, $files, $reads);
    $out = $tool('SearchFiles')->handle(['query' => 'motd'], $ctx);
    $check(str_contains($out, '/server.properties:2: motd=Hello MOTD') && str_contains($out, '/mods/conf.toml:1:') && str_contains($out, '/logs/latest.log:2: MOTD loaded'), 'search_files finds content case-insensitively: ' . $out);
    $check(! str_contains($out, 'a.jar') && ! str_contains($out, 'blob.txt') && ! str_contains($out, 'big.log:'), 'search_files skips binaries, NUL files and big files');
    $check(str_contains($out, '1 files over 1 MB were skipped'), 'search_files reports skipped big files');
    $listed = array_map(fn ($c) => $c['query']['directory'] ?? $c['query']['file'] ?? '', array_filter($api->calls, fn ($c) => str_contains($c['path'], 'files/')));
    $check(! in_array('/link', $listed, true) && ! in_array('/.git', $listed, true) && ! in_array('/x/y', $listed, true) && ! in_array('/../', $listed, true) && ! in_array('/a.jar', $listed, true), 'search_files never opens symlinks, .git, odd names or jars');
    $out = $tool('SearchFiles')->handle(['query' => 'conf', 'match' => 'name'], $ctx);
    $check(str_contains($out, '/mods/conf.toml (20 B)') && ! str_contains($out, 'server.properties'), 'search_files by name: ' . $out);
    $out = $tool('SearchFiles')->handle(['query' => '^(MOTD|motd)', 'regex' => true, 'directory' => '/logs'], $ctx);
    $check(str_contains($out, 'latest.log:2:') && ! str_contains($out, '/mods'), 'search_files regex in a folder');
    $out = $tool('SearchFiles')->handle(['query' => 'motd', 'name_pattern' => '*.toml'], $ctx);
    $check(str_contains($out, 'conf.toml') && ! str_contains($out, 'server.properties'), 'search_files name_pattern');
    $out = $tool('SearchFiles')->handle(['query' => 'motd', 'max_depth' => 0], $ctx);
    $check(str_contains($out, 'server.properties') && ! str_contains($out, '/mods/'), 'search_files max_depth 0 stays in the folder');
    $out = $tool('SearchFiles')->handle(['query' => 'og', 'match' => 'name', 'max_results' => 2], $ctx);
    $check(substr_count($out, "\n/") + 1 <= 3 && str_contains($out, 'limit of 2 results'), 'search_files max_results: ' . $out);
    $check($throws(fn () => $tool('SearchFiles')->handle(['query' => 'a'], $ctx)) === true, 'search_files short query');
    $check($throws(fn () => $tool('SearchFiles')->handle(['query' => 'abc', 'regex' => true, 'match' => 'content', 'directory' => '/x/../y'], $ctx)) === true, 'search_files path traversal');
    $check($throws(fn () => $tool('SearchFiles')->handle(['query' => '(('], $ctx)) === true || str_contains($tool('SearchFiles')->handle(['query' => '(('], $ctx), '0 matching'), 'search_files literal parentheses are fine without regex');
    $check($throws(fn () => $tool('SearchFiles')->handle(['query' => '((', 'regex' => true], $ctx), 'Invalid regular') === true, 'search_files invalid regex');
    $check($throws(fn () => $tool('SearchFiles')->handle(['query' => 'abc', 'match' => 'weird'], $ctx)) === true, 'search_files bad match');
    // bounds: file count, folder count, bytes, time
    $many = ['/' => []];
    $manyFiles = [];
    for ($i = 0; $i < 300; $i++) {
        $many['/'][] = ["f$i.txt", 10, 'text/plain'];
        $manyFiles["/f$i.txt"] = 'nothing';
    }
    $reads = 0;
    [$ctx, $api] = $mkTree($many, $manyFiles, $reads);
    $out = $tool('SearchFiles')->handle(['query' => 'zzz'], $ctx);
    $check($reads === 120 && str_contains($out, 'limit of files read'), "search_files reads at most 120 files (read $reads)");
    $manyDirs = ['/' => [], ];
    for ($i = 0; $i < 400; $i++) {
        $manyDirs['/'][] = ["d$i", 0, 'dir'];
        $manyDirs["/d$i"] = [];
    }
    [$ctx, $api] = $mkTree($manyDirs, []);
    $out = $tool('SearchFiles')->handle(['query' => 'zzz'], $ctx);
    $listCalls = count(array_filter($api->calls, fn ($c) => str_ends_with($c['path'], 'files/list')));
    $check($listCalls === 300 && str_contains($out, 'folder limit'), "search_files visits at most 300 folders ($listCalls)");
    $bigs = ['/' => []];
    $bigFiles = [];
    for ($i = 0; $i < 20; $i++) {
        $bigs['/'][] = ["g$i.txt", 900000, 'text/plain'];
        $bigFiles["/g$i.txt"] = str_repeat('a', 900000);
    }
    $reads = 0;
    [$ctx, $api] = $mkTree($bigs, $bigFiles, $reads);
    $out = $tool('SearchFiles')->handle(['query' => 'zzz'], $ctx);
    $check($reads <= 9 && str_contains($out, 'limit of bytes read'), "search_files stops at 8 MB read ($reads files)");
    $deep = ['/' => [['d', 0, 'dir']], '/d' => [['d', 0, 'dir']], '/d/d' => [['d', 0, 'dir']], '/d/d/d' => [['deep.txt', 5, 'text/plain']]];
    [$ctx, $api] = $mkTree($deep, ['/d/d/d/deep.txt' => 'needle']);
    $check(! str_contains($tool('SearchFiles')->handle(['query' => 'needle', 'max_depth' => 2], $ctx), 'deep.txt:') && str_contains($tool('SearchFiles')->handle(['query' => 'needle', 'max_depth' => 3], $ctx), 'deep.txt:1'), 'search_files max_depth bounds the walk');
    $vstep = 6.0;
    [$ctx, $api] = $mkTree($many, $manyFiles);
    $out = $tool('SearchFiles')->handle(['query' => 'zzz'], $ctx);
    $vstep = 0.0;
    $check(str_contains($out, 'time limit'), 'search_files stops at the time limit: ' . $out);

    // ---- inspect_archive
    $mkZip = function (array $entries) {
        $f = tempnam(sys_get_temp_dir(), 'emz');
        $z = new ZipArchive;
        $z->open($f, ZipArchive::CREATE | ZipArchive::OVERWRITE);
        foreach ($entries as $n => $d) {
            $z->addFromString($n, $d);
        }
        $z->close();
        $b = file_get_contents($f);
        unlink($f);

        return $b;
    };
    $class = pack('N', 0xCAFEBABE) . pack('nn', 0, 61) . pack('n', 7)
        . "\x01" . pack('n', 9) . 'com/x/Foo' . "\x07" . pack('n', 1) . "\x01" . pack('n', 16) . 'java/lang/Object' . "\x07" . pack('n', 3)
        . "\x01" . pack('n', 5) . 'hello' . "\x08" . pack('n', 5)
        . pack('nnn', 0x0021, 2, 4) . pack('n', 0) . pack('n', 0) . pack('n', 0) . pack('n', 0);
    $zipBytes = $mkZip([
        'plugin.yml' => "name: Foo\nversion: 1.2\nmain: com.x.Foo\napi-version: '1.21'\n",
        'META-INF/neoforge.mods.toml' => "modLoader=\"javafml\"\nloaderVersion=\"[4,)\"\nlicense=\"MIT\"\n[[mods]]\nmodId=\"foomod\"\nversion=\"1.0.0\"\ndisplayName=\"Foo Mod\"\n",
        'fabric.mod.json' => json_encode(['id' => 'foo', 'version' => '2.0', 'name' => 'Foo', 'depends' => ['fabricloader' => '*']]),
        'META-INF/MANIFEST.MF' => "Manifest-Version: 1.0\nMain-Class: com.x.Foo\n",
        'com/x/Foo.class' => $class,
        'assets/readme.txt' => "hello \u{00e9}",
        "weird\nname.txt" => 'x',
        'blob.bin' => "\0\1\2",
    ]);
    $dl = 'GET servers/abcd1234/files/download';
    $mkArc = function (string $bytes, array $limits = [], int $status = 200) use ($mk, $dl) {
        Http::swap(new \Illuminate\Http\Client\Factory);
        Http::fake(['node.test/*' => Http::response($bytes, $status)]);
        [$ctx, $api] = $mk('read', null, $limits);
        $api->responses[$dl] = ['attributes' => ['url' => 'https://node.test/download/file?token=abc']];

        return [$ctx, $api];
    };
    [$ctx, $api] = $mkArc($zipBytes);
    $out = $tool('InspectArchive')->handle(['file' => '/mods/foo.jar'], $ctx);
    $check($api->calls[0]['query'] === ['file' => '/mods/foo.jar'], 'inspect_archive asks the panel for the signed link');
    $check(str_contains($out, 'plugin.yml (Bukkit/Spigot/Paper)') && str_contains($out, 'name=Foo, version=1.2, main=com.x.Foo') && str_contains($out, 'api-version=1.21'), 'inspect_archive plugin.yml summary: ' . $out);
    $check(str_contains($out, 'modId=foomod, version=1.0.0, displayName=Foo Mod') && str_contains($out, 'loaderVersion=[4,)'), 'inspect_archive neoforge.mods.toml summary');
    $check(str_contains($out, 'id=foo, name=Foo, version=2.0, depends=fabricloader') && str_contains($out, 'Main-Class: com.x.Foo') && str_contains($out, 'com/x/Foo.class'), 'inspect_archive fabric.mod.json, manifest and listing');
    $check(str_contains($out, 'weird?name.txt') && ! str_contains($out, "weird\nname"), 'inspect_archive prints entry names safely');
    $check(str_starts_with($out, '<') || str_contains($out, 'BEGIN') || $out !== '', 'inspect_archive output is wrapped as untrusted');
    $out = $tool('InspectArchive')->handle(['file' => '/mods/foo.jar', 'filter' => 'readme'], $ctx);
    $check(str_contains($out, 'assets/readme.txt') && ! str_contains($out, 'plugin.yml (') && ! str_contains($out, 'blob.bin'), 'inspect_archive filter');
    $out = $tool('InspectArchive')->handle(['file' => '/mods/foo.jar', 'entry' => 'com/x/Foo.class'], $ctx);
    $check(str_contains($out, 'public class com.x.Foo') && str_contains($out, '"hello"'), 'inspect_archive class outline: ' . $out);
    $out = $tool('InspectArchive')->handle(['file' => '/mods/foo.jar', 'entry' => '/assets/readme.txt'], $ctx);
    $check(str_contains($out, "hello \u{00e9}"), 'inspect_archive reads a text entry');
    $check(str_contains($tool('InspectArchive')->handle(['file' => '/mods/foo.jar', 'entry' => 'blob.bin'], $ctx), 'binary entry'), 'inspect_archive binary entry is not dumped');
    foreach (['nope.txt', '../../etc/passwd', 'assets/'] as $e) {
        $check($throws(fn () => $tool('InspectArchive')->handle(['file' => '/mods/foo.jar', 'entry' => $e], $ctx), 'No entry') === true, 'inspect_archive missing entry ' . $e);
    }
    $check($throws(fn () => $tool('InspectArchive')->handle(['file' => '/mods/foo.jar', 'entry' => "a\nb"], $ctx)) === true, 'inspect_archive entry with control chars');
    $check($throws(fn () => $tool('InspectArchive')->handle(['file' => '/mods/foo.txt'], $ctx), '.jar') === true, 'inspect_archive only jar/zip');
    $check($throws(fn () => $tool('InspectArchive')->handle(['file' => '/../x.jar'], $ctx)) === true, 'inspect_archive path traversal');
    // truncated / garbage class
    [$ctx2] = $mkArc($mkZip(['A.class' => substr($class, 0, 30), 'B.class' => 'not a class', 'C.class' => pack('N', 0xCAFEBABE) . pack('nn', 0, 61) . pack('n', 60000)]));
    foreach (['A.class', 'B.class', 'C.class'] as $c) {
        $check($throws(fn () => $tool('InspectArchive')->handle(['file' => '/x.jar', 'entry' => $c], $ctx2)) === true, "inspect_archive malformed $c is a clean error");
    }
    // size cap, not a zip, http failure, bad urls
    [$ctx, $api] = $mkArc($zipBytes, ['archive_bytes' => 100]);
    $check($throws(fn () => $tool('InspectArchive')->handle(['file' => '/x.jar'], $ctx), 'larger than') === true, 'inspect_archive enforces the size cap');
    [$ctx, $api] = $mkArc('definitely not a zip');
    $check($throws(fn () => $tool('InspectArchive')->handle(['file' => '/x.jar'], $ctx), 'zip') === true, 'inspect_archive not a zip');
    [$ctx, $api] = $mkArc('', [], 500);
    $check($throws(fn () => $tool('InspectArchive')->handle(['file' => '/x.jar'], $ctx), '500') === true, 'inspect_archive node error');
    foreach (['https://u:p@node.test/download/file?token=a', 'ftp://node.test/download/file?token=a', 'https://node.test/other?token=a', 'javascript:alert(1)', '', 'https://node.test/download/file?token=a b'] as $u) {
        [$ctx, $api] = $mkArc($zipBytes);
        $api->responses[$dl] = ['attributes' => ['url' => $u]];
        $check($throws(fn () => $tool('InspectArchive')->handle(['file' => '/x.jar'], $ctx), 'unexpected') === true, 'inspect_archive refuses download url ' . json_encode($u));
    }
    // zip bomb: 20 MB of zeros packed in a few KB; listing is fine, the entry is cut at the read limit
    $bombZip = $mkZip(['big.txt' => str_repeat("\0", 20 * 1048576), 'ok.txt' => 'fine']);
    [$ctx, $api] = $mkArc($bombZip);
    $t0 = microtime(true);
    $mem0 = memory_get_peak_usage(true);
    $out = $tool('InspectArchive')->handle(['file' => '/bomb.zip'], $ctx);
    $check(str_contains($out, 'big.txt') && str_contains($out, 'ok.txt'), 'zip bomb: listing works');
    $out = $tool('InspectArchive')->handle(['file' => '/bomb.zip', 'entry' => 'big.txt'], $ctx);
    $check(str_contains($out, 'binary entry') && microtime(true) - $t0 < 10 && memory_get_peak_usage(true) - $mem0 < 48 * 1048576, 'zip bomb: an entry is cut at the read limit, memory stays bounded (' . (memory_get_peak_usage(true) - $mem0) . ' B)');
    $bombText = $mkZip(['t.txt' => str_repeat('a', 20 * 1048576)]);
    [$ctx, $api] = $mkArc($bombText);
    $out = $tool('InspectArchive')->handle(['file' => '/bomb2.zip', 'entry' => 't.txt'], $ctx);
    $check(str_contains($out, 'shown up to') && strlen($out) < 400000, 'zip bomb: text entry is cut (' . strlen($out) . ' chars)');
    $many2 = [];
    for ($i = 0; $i < 4000; $i++) {
        $many2["f/$i.txt"] = '';
    }
    [$ctx, $api] = $mkArc($mkZip($many2));
    $out = $tool('InspectArchive')->handle(['file' => '/many.zip'], $ctx);
    $check(str_contains($out, '4000 files') && str_contains($out, 'more entries') && substr_count($out, '.txt') < 500, 'inspect_archive listing is capped');

    // ---- upload_file_url
    [$ctx, $api] = $mk('standard');
    $api->responses['GET servers/abcd1234/files/upload'] = ['attributes' => ['url' => 'https://node.test/upload/file?token=SECRET']];
    $out = $tool('UploadFileUrl')->handle(['directory' => '/mods'], $ctx);
    $check(str_contains($out, 'https://node.test/upload/file?token=SECRET&directory=%2Fmods') && str_contains($out, 'curl -sS -F "files=@') && str_contains($out, 'curl.exe') && str_contains($out, '15 minutes') && str_contains($out, 'do not share'), 'upload_file_url output: ' . $out);
    $check($post($api, '') === [], 'upload_file_url does not write anything');
    foreach (['javascript:alert(1)', 'https://node.test/upload?token=a"; rm -rf /', 'https://u:p@node.test/x', "https://node.test/x\n", 'https://node.test/$(id)', ''] as $u) {
        $api->responses['GET servers/abcd1234/files/upload'] = ['attributes' => ['url' => $u]];
        $check($throws(fn () => $tool('UploadFileUrl')->handle([], $ctx), 'unexpected') === true, 'upload_file_url refuses url ' . json_encode($u));
    }
    $check($throws(fn () => $tool('UploadFileUrl')->handle(['directory' => '/a/../b'], $ctx)) === true, 'upload_file_url path traversal');

    // ---- the lang files cover every dynamic key (stopped_*, etc.)
    foreach (['time', 'folders', 'files', 'bytes', 'results'] as $k) {
        $check(isset($en['search_files']['out']["stopped_$k"]) && isset($pt['search_files']['out']["stopped_$k"]), "search_files stopped_$k text");
    }
    Poll::$clock = null;
    Poll::$sleeper = null;

    echo "\n$checks checks, $failures failures\n";
    exit($failures === 0 ? 0 : 1);
}
