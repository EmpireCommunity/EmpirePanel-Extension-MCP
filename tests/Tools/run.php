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
    use Illuminate\Support\Facades\Http;
    use Pterodactyl\Models\User;

    $root = dirname(__DIR__, 2);
    $panel = is_dir('/app/vendor') ? '/app' : (getenv('PANEL_DIR') ?: '/app');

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

            return $this->responses[$method . ' ' . $path] ?? null;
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
        $rc = new ReflectionClass($class);
        if ($rc->isAbstract() || ! $rc->isSubclassOf(Tool::class)) {
            continue;
        }
        $t = $rc->newInstance();
        $tools[$t->name()] = [$t, $file];
    }
    $check(count($tools) === 52, 'tool count is 52, got ' . count($tools));
    $check(array_keys($tools) !== [] && ! array_diff(array_keys($expected), array_keys($tools)) && ! array_diff(array_keys($tools), array_keys($expected)), 'tool names match the SPEC table');

    $en = require $root . '/resources/lang/en/tools.php';
    $pt = require $root . '/resources/lang/pt_BR/tools.php';
    $keys = function (array $a, string $p = '') use (&$keys): array {
        $o = [];
        foreach ($a as $k => $v) {
            is_array($v) ? array_push($o, ...$keys($v, "$p$k.")) : $o[] = "$p$k";
        }

        return $o;
    };
    $check($keys($en) === array_values(array_intersect($keys($en), $keys($pt))) && count($keys($en)) === count($keys($pt)), 'en and pt_BR tools.php have the same keys: missing in pt ' . implode(',', array_diff($keys($en), $keys($pt))) . ' extra in pt ' . implode(',', array_diff($keys($pt), $keys($en))));

    foreach ($tools as $name => [$t, $file]) {
        [$g, $l, $m, $u] = $expected[$name];
        $check($t->group() === $g && $t->level() === $l && $t->mutates() === $m && $t->usesServer() === $u, "$name: group/level/mutates/usesServer");
        $check(! isset($t->properties()['server']) && ! isset($t->properties()['confirm']), "$name: properties() must not declare server/confirm");
        foreach ($t->required() as $r) {
            $check(isset($t->properties()[$r]), "$name: required param $r is declared");
        }
        foreach (['en' => $en, 'pt_BR' => $pt] as $loc => $lang) {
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
            $check(isset($pt[$name]['out'][$k]), "$name: out key '$k' exists in pt_BR");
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
    [$ctxPt] = $mk('read', null, [], 'pt_BR');
    $ctxPt->api->responses['GET '] = $api->responses['GET '];
    $check(str_contains($tool('ListServers')->handle([], $ctxPt), 'você é subusuário'), 'list_servers pt_BR output');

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
    $check(str_contains($out, '/server.properties') && str_contains($out, 'bbbbbbbbbb') && ! str_contains($out, 'aaaaa') && str_contains($out, 'end of the file only'), 'read_file truncates to the tail');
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
    $check($api->last()['query'] === ['per_page' => 100, 'include' => 'actor'] && str_contains($out, 'bob') && str_contains($out, 'server:power.start'),'server_activity output: ' . $out);

    echo "\n$checks checks, $failures failures\n";
    exit($failures === 0 ? 0 : 1);
}
