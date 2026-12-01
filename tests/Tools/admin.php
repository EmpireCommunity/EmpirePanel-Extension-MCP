<?php

/*
 * Standalone test runner for the root-admin tools (src/Mcp/Tools/Admin*.php), wave 2.
 *
 *   docker run --rm --network none -v <repo>:/ext -w /ext ghcr.io/pterodactyl/panel:v2.0.0-beta.4 \
 *       php /ext/tests/Tools/admin.php
 *
 * Boots the panel's Laravel app (for trans()), stands in for the final Policy class and drives every admin tool
 * through a fake Application-API PanelClient. Exit code 1 on any failure.
 */

namespace EmpireMcp\Support {
    class Policy
    {
    }
}

namespace {
    use EmpireMcp\Mcp\PanelClient;
    use EmpireMcp\Mcp\Tool;
    use EmpireMcp\Mcp\ToolContext;
    use EmpireMcp\Mcp\ToolException;
    use EmpireMcp\Support\Policy;
    use Pterodactyl\Models\User;

    $root = dirname(__DIR__, 2);
    $panel = is_dir('/app/vendor') ? '/app' : (getenv('PANEL_DIR') ?: '/app');

    putenv('APP_KEY=base64:'.base64_encode(str_repeat('k', 32)));
    $_ENV['APP_KEY'] = $_SERVER['APP_KEY'] = 'base64:'.base64_encode(str_repeat('k', 32));
    require $panel.'/vendor/autoload.php';
    spl_autoload_register(function (string $class) use ($root): void {
        if (str_starts_with($class, 'EmpireMcp\\') && ! str_starts_with($class, 'EmpireMcp\\Support\\Policy')) {
            $f = $root.'/src/'.str_replace('\\', '/', substr($class, 10)).'.php';
            if (is_file($f)) {
                require $f;
            }
        }
    });
    $app = require $panel.'/bootstrap/app.php';
    $app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
    $app['translator']->addNamespace('ext-empire-mcp', $root.'/resources/lang');

    /** Application-API stand-in: every request goes through $handler(method, path, query, json). */
    class FakeApp extends PanelClient
    {
        public array $calls = [];

        /** @var callable|null */
        public $handler = null;

        public function __construct()
        {
            parent::__construct('ptlc_test', 'http://panel.test');
        }

        public function request(string $method, string $path, array $query = [], mixed $json = null, ?string $rawBody = null): array|string|null
        {
            $this->calls[] = compact('method', 'path', 'query', 'json');

            return ($this->handler)($method, $path, array_filter($query, fn ($v) => $v !== null), $json);
        }

        /** @return list<array> calls that are not GET */
        public function writes(): array
        {
            return array_values(array_filter($this->calls, fn ($c) => $c['method'] !== 'GET'));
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
    /** true when the callable throws a ToolException containing $contains (or any when null). */
    $throws = function (callable $fn, ?string $contains = null) {
        try {
            $fn();
        } catch (ToolException $e) {
            return $contains === null || str_contains($e->getMessage(), $contains) ? true : "wrong message: {$e->getMessage()}";
        }

        return 'no exception';
    };

    $mk = function (bool $root_admin = true, string $locale = 'en') {
        $app = new FakeApp;
        $user = new User;
        $user->forceFill(['root_admin' => $root_admin]);
        $dummy = new PanelClient('ptlc_x', 'http://panel.test');

        return [new ToolContext($dummy, new Policy, $locale, null, ['read_bytes' => 1, 'write_bytes' => 1, 'download_domains' => [], 'sftp_host' => '', 'database_host_note' => ''], $user, $app), $app];
    };
    $tool = fn (string $class): Tool => new ("EmpireMcp\\Mcp\\Tools\\$class");

    $item = fn (string $object, array $attributes) => ['object' => $object, 'attributes' => $attributes];
    $lst = fn (array $items, ?array $pagination = null) => ['object' => 'list', 'data' => $items] + ($pagination ? ['meta' => ['pagination' => $pagination]] : []);
    $pg = fn (int $total, int $cur = 1, int $pages = 1) => ['total' => $total, 'count' => $total, 'per_page' => 50, 'current_page' => $cur, 'total_pages' => $pages, 'links' => []];

    // ------------------------------------------------------------------ catalogue
    $expected = [
        // class => [name, mutates]
        'AdminListNodes' => ['admin_list_nodes', false], 'AdminListEggs' => ['admin_list_eggs', false],
        'AdminListUsers' => ['admin_list_users', false], 'AdminListAllServers' => ['admin_list_all_servers', false],
        'AdminServerInfo' => ['admin_server_info', false], 'AdminCreateServer' => ['admin_create_server', true],
        'AdminUpdateBuild' => ['admin_update_build', true], 'AdminUpdateStartup' => ['admin_update_startup', true],
        'AdminSuspendServer' => ['admin_suspend_server', true], 'AdminUnsuspendServer' => ['admin_unsuspend_server', true],
        'AdminReinstallServer' => ['admin_reinstall_server', true], 'AdminDeleteServer' => ['admin_delete_server', true],
    ];
    $found = [];
    foreach (glob($root.'/src/Mcp/Tools/Admin*.php') as $file) {
        $class = basename($file, '.php');
        $rc = new ReflectionClass("EmpireMcp\\Mcp\\Tools\\$class");
        if (! $rc->isAbstract()) {
            $found[$class] = $file;
        }
    }
    $check(count($found) === 12 && ! array_diff_key($expected, $found) && ! array_diff_key($found, $expected), 'the 12 admin tool classes exist: '.implode(',', array_keys($found)));

    $en = require $root.'/resources/lang/en/tools_admin.php';
    $pt = require $root.'/resources/lang/pt_BR/tools_admin.php';
    $flat = function (array $a, string $p = '') use (&$flat): array {
        $o = [];
        foreach ($a as $k => $v) {
            is_array($v) ? ($o += $flat($v, "$p$k.")) : ($o["$p$k"] = $v);
        }

        return $o;
    };
    $fen = $flat($en);
    $fpt = $flat($pt);
    $diff = array_keys(array_diff_key($fen, $fpt) + array_diff_key($fpt, $fen));
    $check($diff === [], 'en and pt_BR tools_admin.php have the same keys: '.implode(',', $diff));
    foreach ($fen as $k => $v) {
        preg_match_all('/:([a-z_]+)/', (string) $v, $a);
        preg_match_all('/:([a-z_]+)/', (string) ($fpt[$k] ?? ''), $b);
        $x = array_unique($a[1]);
        $y = array_unique($b[1]);
        sort($x);
        sort($y);
        $check($x === $y, "same :placeholders in en/pt_BR for $k");
        $check(trim((string) $v) !== '' && trim((string) ($fpt[$k] ?? '')) !== '', "$k is not empty");
    }

    foreach ($found as $class => $file) {
        [$name, $mutates] = $expected[$class];
        $t = $tool($class);
        $check($t->name() === $name, "$class name");
        $check($t->group() === 'admin' && $t->level() === 'full', "$name: group admin, level full");
        $check($t->rootOnly() === true, "$name: rootOnly");
        $check($t->usesServer() === false, "$name: usesServer false");
        $check($t->mutates() === $mutates, "$name: mutates");
        $check($t->langKey() === 'tools_admin.'.$name, "$name: langKey");
        $check(! isset($t->properties()['confirm']), "$name: properties() must not declare confirm");
        foreach ($t->required() as $r) {
            $check(isset($t->properties()[$r]), "$name: required $r is declared");
        }
        $check(! empty($en[$name]['description']) && ! empty($pt[$name]['description']), "$name: descriptions");
        foreach (array_keys($t->properties()) as $p) {
            $isServer = $p === 'server';
            $check($isServer || ! empty($en[$name]['params'][$p]), "$name: en param description $p");
            $check($isServer || ! empty($pt[$name]['params'][$p]), "$name: pt_BR param description $p");
        }
        $check(! $t->mutates() || ! empty($en[$name]['confirm']), "$name: confirm text");
        if ($t->mutates()) {
            preg_match_all('/:([a-z_]+)/', $en[$name]['confirm'], $pm);
            foreach ($pm[1] as $ph) {
                $check(isset($t->properties()[$ph]), "$name: confirm placeholder :$ph is a parameter");
            }
        }
        $src = file_get_contents($file).file_get_contents($root.'/src/Mcp/Tools/AdminTool.php');
        preg_match_all('/->out\(\$ctx, (?:[^\'"]*\? )?\'([a-z_]+)\'/', file_get_contents($file), $om);
        foreach ($om[1] as $k) {
            $check(isset($fen["$name.out.$k"]), "$name: out key '$k' exists");
        }
        preg_match_all('/->err\(\$ctx, (?:[^\'"]*\? )?\'([a-z_]+)\'/', $src, $em);
        foreach ($em[1] as $k) {
            $check(isset($fen["errors.$k"]), "$name: error key '$k' exists");
        }
        preg_match_all('/(?:optInt|optSigned|reqInt|optText)\(\$ctx, \$args, \'([a-z_]+)\'|(?:id|reqText)\(\$ctx, [^;]*?\'([a-z_]+)\'\)|label\(\$ctx, \'([a-z_]+)\'\)/', file_get_contents($file), $lm);
        foreach (array_filter(array_merge($lm[1], $lm[2], $lm[3])) as $k) {
            $check(isset($fen["labels.$k"]), "$name: label '$k' exists");
        }
    }

    // ------------------------------------------------------------------ root only
    [$ctx, $app] = $mk(false);
    $check($throws(fn () => $tool('AdminListNodes')->handle([], $ctx)) === true, 'non-root admin tool call is refused by application()');
    $check($app->calls === [], 'no request is sent for a non-root user');

    // ------------------------------------------------------------------ admin_list_nodes
    [$ctx, $app] = $mk();
    $node = ['id' => 1, 'name' => 'node1', 'fqdn' => 'node1.example.org', 'memory' => 1000, 'memory_overallocate' => 20, 'disk' => 5000, 'disk_overallocate' => 0, 'allocated_resources' => ['memory' => 400, 'disk' => 1000], 'maintenance_mode' => true, 'public' => true, 'daemon_token' => 'SECRET', 'relationships' => ['location' => $item('location', ['short' => 'gyn'])]];
    $app->handler = function ($m, $p, $q) use ($item, $lst, $pg, $node) {
        if ($p === 'nodes') {
            return $lst([$item('node', $node)], $pg(1));
        }
        if ($p === 'nodes/1/allocations') {
            return isset($q['filter[server_id]'])
                ? $lst([$item('allocation', ['id' => 7, 'ip' => '10.0.0.101', 'alias' => 'play.x', 'port' => 25566])], $pg(30))
                : $lst([], $pg(100));
        }

        return null;
    };
    $out = $tool('AdminListNodes')->handle([], $ctx);
    $check(str_contains($out, 'node1') && str_contains($out, 'RAM 400/1000 MB (max 1200)') && str_contains($out, 'free ports 30 of 100') && str_contains($out, 'MAINTENANCE') && str_contains($out, 'gyn') && ! str_contains($out, 'SECRET'), 'list_nodes output: '.$out);
    $check($app->calls[0]['query'] === ['include' => 'location', 'per_page' => 100], 'list_nodes query');
    $app->handler = function ($m, $p, $q) use ($item, $lst, $pg, $node) {
        return $p === 'nodes/1' ? $item('node', $node) : ($p === 'nodes/1/allocations' ? $lst(isset($q['filter[server_id]']) ? [$item('allocation', ['id' => 7, 'ip' => '1.1.1.1', 'alias' => null, 'port' => 25566])] : [], $pg(1)) : null);
    };
    $out = $tool('AdminListNodes')->handle(['node' => 1, 'ports' => 5], $ctx);
    $check(str_contains($out, 'Free ports: 1.1.1.1:25566 (#7)'), 'list_nodes single node shows free ports: '.$out);
    $check($throws(fn () => $tool('AdminListNodes')->handle(['node' => 0], $ctx)) === true && $throws(fn () => $tool('AdminListNodes')->handle(['node' => 1, 'ports' => 500], $ctx)) === true, 'list_nodes validates ids');

    // ------------------------------------------------------------------ admin_list_eggs
    [$ctx, $app] = $mk();
    $app->handler = fn () => $lst([$item('egg', ['id' => 3, 'name' => 'Paper', 'docker_images' => ['Java 21' => 'ghcr.io/x/java:21'], 'startup' => 'java -jar', 'script' => ['install' => 'SECRETSCRIPT'], 'relationships' => ['tags' => $lst([$item('tag', ['slug' => 'minecraft'])]), 'variables' => $lst([$item('egg_variable', ['env_variable' => 'MC_VERSION', 'default_value' => 'latest', 'rules' => 'required|string'])])]])], $pg(1));
    $out = $tool('AdminListEggs')->handle(['tag' => 'minecraft', 'search' => 'Pap', 'variables' => true], $ctx);
    $check($app->calls[0]['query']['filter[tag]'] === 'minecraft' && $app->calls[0]['query']['filter[name]'] === 'Pap' && $app->calls[0]['query']['include'] === 'tags,variables' && $app->calls[0]['query']['per_page'] === 25, 'list_eggs query: '.json_encode($app->calls[0]['query']));
    $check(str_contains($out, 'Paper (ID 3) — tags: minecraft') && str_contains($out, 'Java 21 = ghcr.io/x/java:21') && str_contains($out, 'MC_VERSION (default latest)') && ! str_contains($out, 'SECRETSCRIPT'), 'list_eggs output: '.$out);
    $check($throws(fn () => $tool('AdminListEggs')->handle(['tag' => 'a b;c'], $ctx)) === true, 'list_eggs validates tag');

    // ------------------------------------------------------------------ admin_list_users
    [$ctx, $app] = $mk();
    $app->handler = fn () => $lst([$item('user', ['id' => 1, 'username' => 'root', 'email' => 'r@x.co', 'first_name' => 'R', 'last_name' => 'T', 'root_admin' => true, '2fa' => true])], $pg(1));
    $out = $tool('AdminListUsers')->handle(['email' => 'x.co'], $ctx);
    $check($app->calls[0]['query']['filter[email]'] === 'x.co' && str_contains($out, 'ID 1 — root — r@x.co — R T') && str_contains($out, 'ADMIN') && str_contains($out, '2FA'), 'list_users: '.$out);

    // ------------------------------------------------------------------ admin_list_all_servers
    [$ctx, $app] = $mk();
    $srv = fn (int $id, string $name, int $user, int $node) => $item('server', ['id' => $id, 'identifier' => sprintf('%08x', $id), 'name' => $name, 'user' => $user, 'node' => $node, 'status' => null, 'limits' => ['memory' => 1024, 'disk' => 2048, 'cpu' => 100]]);
    $app->handler = function ($m, $p, $q) use ($lst, $pg, $srv, $item) {
        if ($p === 'users') {
            return $lst([$item('user', ['id' => 9, 'username' => 'bob', 'email' => 'bob@x.co'])]);
        }

        return $lst([$srv(1, 'A', 9, 1), $srv(2, 'B', 8, 1), $srv(3, 'C', 9, 2)], $pg(3));
    };
    $out = $tool('AdminListAllServers')->handle(['name' => 'x', 'page' => 2], $ctx);
    $check(array_filter($app->calls[0]['query'], fn ($v) => $v !== null) === ['filter[name]' => 'x', 'sort' => 'id', 'per_page' => 50, 'page' => 2] && str_contains($out, '• A') && str_contains($out, '• B'), 'list_all_servers plain query: '.json_encode($app->calls[0]['query']));
    $out = $tool('AdminListAllServers')->handle(['owner' => 'bob', 'node' => 2], $ctx);
    $check(str_contains($out, '• C — ID 3') && ! str_contains($out, '• A') && ! str_contains($out, '• B'), 'list_all_servers filters by owner and node: '.$out);
    $check(end($app->calls)['query']['per_page'] === 100, 'owner scan uses 100 per page');

    // ------------------------------------------------------------------ admin_server_info
    [$ctx, $app] = $mk();
    $full = ['id' => 5, 'identifier' => 'abcd1234', 'uuid' => 'abcd1234-0000-0000-0000-000000000000', 'name' => 'Survival', 'status' => 'suspended', 'user' => 2, 'node' => 1, 'egg' => 3, 'allocation' => 11,
        'limits' => ['memory' => 0, 'swap' => -1, 'disk' => 1000, 'io' => 500, 'cpu' => 200], 'feature_limits' => ['databases' => 1, 'allocations' => 2, 'backups' => 3],
        'container' => ['startup_command' => 'java -jar', 'image' => 'img', 'environment' => ['RCON_PASS' => 'hunter2', 'MC' => '1.21']],
        'relationships' => ['allocations' => $lst([$item('allocation', ['id' => 11, 'ip' => '1.1.1.1', 'alias' => 'play.x', 'port' => 25565]), $item('allocation', ['id' => 12, 'ip' => '1.1.1.1', 'alias' => null, 'port' => 25566])]), 'user' => $item('user', ['username' => 'bob', 'email' => 'b@x.co']), 'node' => $item('node', ['name' => 'node1']), 'egg' => $item('egg', ['name' => 'Paper'])]];
    $app->handler = fn ($m, $p, $q) => $p === 'servers/5' ? $item('server', $full) : null;
    $out = $tool('AdminServerInfo')->handle(['server' => '5'], $ctx);
    $check($app->calls[0]['query'] === ['include' => 'allocations,user,node,egg'], 'server_info include');
    $check(str_contains($out, 'Status: suspended') && str_contains($out, 'bob (ID 2, b@x.co)') && str_contains($out, 'RAM unlimited MB, swap unlimited MB, disk 1000 MB') && str_contains($out, 'play.x:25565 (#11) *, 1.1.1.1:25566 (#12)'), 'server_info output: '.$out);
    $check(str_contains($out, 'RCON_PASS, MC') && ! str_contains($out, 'hunter2'), 'server_info hides environment values by default');
    $check(str_contains($tool('AdminServerInfo')->handle(['server' => '5', 'show_environment' => true], $ctx), 'RCON_PASS=hunter2'), 'server_info shows environment on request');
    $app->handler = fn ($m, $p, $q) => $p === 'servers' && ($q['filter[uuidShort]'] ?? '') === 'abcd1234' ? $lst([$item('server', ['id' => 99, 'identifier' => 'zzzzzzzz', 'name' => 'Other']), $item('server', $full)]) : null;
    $out = $tool('AdminServerInfo')->handle(['server' => 'ABCD1234'], $ctx);
    $check(str_contains($out, 'Survival'), 'server resolved by identifier (exact match among results)');
    $app->handler = fn () => $lst([]);
    $check($throws(fn () => $tool('AdminServerInfo')->handle(['server' => 'abcd1234'], $ctx), 'No server found') === true, 'server not found');
    $check($throws(fn () => $tool('AdminServerInfo')->handle(['server' => '../users'], $ctx)) === true && $throws(fn () => $tool('AdminServerInfo')->handle(['server' => 'name with spaces'], $ctx)) === true, 'invalid server reference');

    // ------------------------------------------------------------------ admin_create_server
    [$ctx, $app] = $mk();
    $nodeA = ['id' => 1, 'name' => 'node1', 'memory' => 1000, 'memory_overallocate' => 0, 'allocated_resources' => ['memory' => 900, 'disk' => 0]];
    $nodeB = ['id' => 2, 'name' => 'node2', 'memory' => 4000, 'memory_overallocate' => 0, 'allocated_resources' => ['memory' => 1000, 'disk' => 0]];
    $eggAttrs = ['id' => 3, 'name' => 'Paper', 'docker_images' => ['Java 21' => 'ghcr.io/x/java:21', 'Java 17' => 'ghcr.io/x/java:17'], 'startup' => 'java -jar {{SERVER_JARFILE}}',
        'relationships' => ['variables' => $lst([$item('egg_variable', ['env_variable' => 'MC_VERSION', 'default_value' => 'latest']), $item('egg_variable', ['env_variable' => 'SERVER_JARFILE', 'default_value' => 'server.jar'])])]];
    $viable = [$item('node', $nodeA), $item('node', $nodeB)];
    $app->handler = function ($m, $p, $q, $j) use ($item, $lst, $eggAttrs, &$viable) {
        return match (true) {
            $p === 'users' => $lst([$item('user', ['id' => 2, 'username' => 'bob', 'email' => 'bob@x.co'])]),
            $p === 'eggs/3' => $item('egg', $eggAttrs),
            $p === 'nodes/deployable' => $lst($viable),
            str_ends_with($p, '/allocations') => $lst([$item('allocation', ['id' => 40, 'ip' => '10.0.0.101', 'alias' => 'play.x', 'port' => $q['filter[port]'] ?? 25570])]),
            $m === 'POST' && $p === 'servers' => $item('server', ['id' => 77, 'identifier' => 'deadbeef', 'name' => $j['name']]),
            default => null,
        };
    };
    $args = ['name' => 'Fresh', 'owner' => 'bob@x.co', 'egg' => 3, 'memory' => 2048, 'disk' => 10240, 'cpu' => 200, 'environment' => ['MC_VERSION' => '1.21.1']];
    $out = $tool('AdminCreateServer')->handle($args, $ctx);
    $post = $app->writes()[0];
    $check($post['path'] === 'servers' && $post['method'] === 'POST', 'create_server posts to servers');
    $check($post['json'] === [
        'name' => 'Fresh', 'description' => '', 'user' => 2, 'egg' => 3, 'docker_image' => 'ghcr.io/x/java:21', 'startup' => 'java -jar {{SERVER_JARFILE}}',
        'environment' => ['MC_VERSION' => '1.21.1', 'SERVER_JARFILE' => 'server.jar'],
        'limits' => ['memory' => 2048, 'swap' => 0, 'disk' => 10240, 'io' => 500, 'cpu' => 200, 'threads' => null],
        'feature_limits' => ['databases' => 0, 'allocations' => 0, 'backups' => 0], 'allocation' => ['default' => 40], 'start_on_completion' => false,
    ], 'create_server payload: '.json_encode($post['json']));
    $check(str_contains($out, 'node2') && str_contains($out, 'play.x:25570') && str_contains($out, 'deadbeef'), 'create_server picks the node with the most free memory: '.$out);
    $dep = array_values(array_filter($app->calls, fn ($c) => $c['path'] === 'nodes/deployable'))[0];
    $check($dep['query'] === ['memory' => 2048, 'disk' => 10240, 'egg' => 3], 'create_server asks the deployable nodes endpoint');
    $out = $tool('AdminCreateServer')->handle($args + ['node' => 1, 'port' => 25599, 'swap' => -1, 'oom_disabled' => false, 'start_on_completion' => true, 'image' => 'ghcr.io/x/java:17'], $ctx);
    $post = $app->writes()[1];
    $check($post['json']['limits']['swap'] === -1 && $post['json']['oom_disabled'] === false && $post['json']['start_on_completion'] === true && $post['json']['docker_image'] === 'ghcr.io/x/java:17', 'create_server optional fields');
    $lastAlloc = array_values(array_filter($app->calls, fn ($c) => str_ends_with($c['path'], '/allocations')))[1];
    $check($lastAlloc['path'] === 'nodes/1/allocations' && $lastAlloc['query']['filter[port]'] === 25599 && $lastAlloc['query']['filter[server_id]'] === 'none', 'create_server looks for a free allocation on the chosen node/port');
    $n = count($app->writes());
    $bad = [
        'unknown variable' => [array_replace($args, ['environment' => ['NOPE' => 'x']]), 'no variable "NOPE"'],
        'node not viable' => [$args + ['node' => 9], 'cannot host'],
        'bad owner' => [['owner' => ''] + $args, null],
        'negative memory' => [['memory' => -1] + $args, null],
        'io range' => [$args + ['io' => 5], null],
        'bad threads' => [$args + ['threads' => 'a b'], null],
        'bad image' => [$args + ['image' => 'x;rm -rf'], null],
        'missing name' => [['name' => ''] + $args, null],
        'missing cpu' => [array_diff_key($args, ['cpu' => 1]), null],
        'environment not object' => [array_replace($args, ['environment' => 'x']), null],
        'environment bad name' => [array_replace($args, ['environment' => ['a b' => 'x']]), null],
    ];
    foreach ($bad as $what => [$a, $msg]) {
        $check($throws(fn () => $tool('AdminCreateServer')->handle($a, $ctx), $msg) === true, "create_server rejects: $what");
    }
    $check(count($app->writes()) === $n, 'create_server sends no POST for invalid input');
    $viable = [];
    $check($throws(fn () => $tool('AdminCreateServer')->handle($args, $ctx), 'No node can host') === true, 'create_server with no viable node');
    $viable = [$item('node', $nodeB)];
    $app->handler = (function ($h) use ($item, $lst) {
        return function ($m, $p, $q, $j) use ($h, $item, $lst) {
            return str_ends_with($p, '/allocations') ? $lst([]) : $h($m, $p, $q, $j);
        };
    })($app->handler);
    $check($throws(fn () => $tool('AdminCreateServer')->handle($args, $ctx), 'no free port') === true, 'create_server with no free allocation');

    // ------------------------------------------------------------------ admin_update_build
    [$ctx, $app] = $mk();
    $cur = ['id' => 5, 'identifier' => 'abcd1234', 'name' => 'Survival', 'status' => null, 'limits' => ['memory' => 1024, 'swap' => 0, 'disk' => 2048, 'io' => 500, 'cpu' => 100, 'threads' => '0-1'], 'feature_limits' => ['databases' => 1, 'allocations' => null, 'backups' => 2]];
    $app->handler = function ($m, $p, $q, $j) use ($item, &$cur) {
        if ($p === 'servers/5' && $m === 'GET') {
            return $item('server', $cur);
        }
        if ($p === 'servers/5/build') {
            return $item('server', array_replace($cur, ['limits' => $j['limits']]));
        }

        return null;
    };
    $out = $tool('AdminUpdateBuild')->handle(['server' => 5, 'memory' => 4096, 'backups' => 5], $ctx);
    $w = $app->writes()[0];
    $check($w['method'] === 'PATCH' && $w['path'] === 'servers/5/build' && $w['json'] === ['limits' => ['memory' => 4096, 'swap' => 0, 'disk' => 2048, 'io' => 500, 'cpu' => 100, 'threads' => '0-1'], 'feature_limits' => ['databases' => 1, 'allocations' => null, 'backups' => 5]], 'update_build merges current limits: '.json_encode($w['json']));
    $check(str_contains($out, 'RAM 4096 MB'), 'update_build output: '.$out);
    $tool('AdminUpdateBuild')->handle(['server' => 5, 'threads' => '', 'oom_disabled' => true, 'swap' => -1], $ctx);
    $w = $app->writes()[1];
    $check($w['json']['limits']['threads'] === null && $w['json']['limits']['swap'] === -1 && $w['json']['oom_disabled'] === true, 'update_build clears threads, swap -1, oom');
    $n = count($app->writes());
    foreach ([['server' => 5], ['server' => 5, 'io' => 9], ['server' => 5, 'memory' => -5], ['server' => 5, 'swap' => -2], ['server' => 5, 'threads' => 'x y'], ['server' => 'zz']] as $i => $a) {
        $check($throws(fn () => $tool('AdminUpdateBuild')->handle($a, $ctx)) === true, "update_build rejects invalid input #$i");
    }
    $check(count($app->writes()) === $n, 'update_build sends nothing for invalid input');
    $cur['status'] = 'installing';
    $check($throws(fn () => $tool('AdminUpdateBuild')->handle(['server' => 5, 'memory' => 1], $ctx), 'installing') === true, 'update_build refuses a busy server');

    // ------------------------------------------------------------------ admin_update_startup
    [$ctx, $app] = $mk();
    $cur = ['id' => 5, 'identifier' => 'abcd1234', 'name' => 'Survival', 'status' => null, 'egg' => 3, 'container' => ['startup_command' => 'java -jar', 'image' => 'img:1', 'skip_scripts' => false, 'environment' => ['MC_VERSION' => 'x', 'P_SERVER_UUID' => 'internal']],
        'relationships' => ['variables' => $lst([$item('server_variable', ['env_variable' => 'MC_VERSION', 'server_value' => '1.20', 'default_value' => 'latest']), $item('server_variable', ['env_variable' => 'SERVER_JARFILE', 'server_value' => null, 'default_value' => 'server.jar'])])]];
    $app->handler = function ($m, $p, $q, $j) use ($item, &$cur) { return in_array($p, ['servers/5', 'servers/5/startup'], true) ? $item('server', $cur) : null; };
    $tool('AdminUpdateStartup')->handle(['server' => 5, 'environment' => ['MC_VERSION' => '1.21.1'], 'image' => 'img:2'], $ctx);
    $w = $app->writes()[0];
    $check($app->calls[0]['query'] === ['include' => 'variables'], 'update_startup reads the variables');
    $check($w['method'] === 'PATCH' && $w['path'] === 'servers/5/startup' && $w['json'] === ['startup' => 'java -jar', 'image' => 'img:2', 'egg' => 3, 'skip_scripts' => false, 'environment' => ['MC_VERSION' => '1.21.1', 'SERVER_JARFILE' => 'server.jar']], 'update_startup merges the whole environment: '.json_encode($w['json']));
    foreach ([['server' => 5], ['server' => 5, 'environment' => ['UNKNOWN' => '1']], ['server' => 5, 'image' => 'a b;']] as $i => $a) {
        $check($throws(fn () => $tool('AdminUpdateStartup')->handle($a, $ctx)) === true, "update_startup rejects invalid input #$i");
    }
    $check(count($app->writes()) === 1, 'update_startup sends nothing for invalid input');

    // ------------------------------------------------------------------ suspend / unsuspend / reinstall
    [$ctx, $app] = $mk();
    $state = ['id' => 5, 'identifier' => 'abcd1234', 'name' => 'Survival', 'status' => null];
    $app->handler = function ($m, $p) use ($item, &$state) { return $p === 'servers/5' ? $item('server', $state) : null; };
    $tool('AdminSuspendServer')->handle(['server' => 5], $ctx);
    $check($app->writes()[0]['method'] === 'POST' && $app->writes()[0]['path'] === 'servers/5/suspend', 'suspend path');
    $check(str_contains($tool('AdminUnsuspendServer')->handle(['server' => 5], $ctx), 'not suspended') && count($app->writes()) === 1, 'unsuspend on a running server does nothing');
    $tool('AdminReinstallServer')->handle(['server' => 5], $ctx);
    $check($app->writes()[1]['path'] === 'servers/5/reinstall', 'reinstall path');
    $state['status'] = 'suspended';
    $check(str_contains($tool('AdminSuspendServer')->handle(['server' => 5], $ctx), 'already suspended') && count($app->writes()) === 2, 'suspend on a suspended server does nothing');
    $tool('AdminUnsuspendServer')->handle(['server' => 5], $ctx);
    $check($app->writes()[2]['path'] === 'servers/5/unsuspend', 'unsuspend path');
    $check($throws(fn () => $tool('AdminReinstallServer')->handle(['server' => 5], $ctx), 'suspended') === true, 'reinstall refuses a suspended server');
    $state['status'] = 'installing';
    $check($throws(fn () => $tool('AdminReinstallServer')->handle(['server' => 5], $ctx), 'installing') === true, 'reinstall refuses an installing server');

    // ------------------------------------------------------------------ admin_delete_server
    [$ctx, $app] = $mk();
    $app->handler = fn ($m, $p) => $p === 'servers/5' ? $item('server', ['id' => 5, 'identifier' => 'abcd1234', 'name' => 'Survival']) : null;
    $t = $tool('AdminDeleteServer');
    foreach ([['server' => 5], ['server' => 5, 'server_name' => ''], ['server' => 5, 'server_name' => 'survival'], ['server' => 5, 'server_name' => 'Survival '], ['server' => 5, 'server_name' => 'Other'], ['server_name' => 'Survival']] as $i => $a) {
        $check($throws(fn () => $t->handle($a, $ctx)) === true, "delete_server refuses without the exact name #$i");
    }
    $check($app->writes() === [], 'delete_server sent no DELETE without the exact name');
    $check($throws(fn () => $t->handle(['server' => 5, 'server_name' => 'Other'], $ctx), 'Survival') === true, 'delete_server mismatch message names the real server');
    $out = $t->handle(['server' => 5, 'server_name' => 'Survival'], $ctx);
    $check($app->writes() === [['method' => 'DELETE', 'path' => 'servers/5', 'query' => [], 'json' => null]] && str_contains($out, 'deleted'), 'delete_server normal route');
    $app->calls = [];
    $out = $t->handle(['server' => 5, 'server_name' => 'Survival', 'force' => true], $ctx);
    $check($app->writes()[0]['path'] === 'servers/5/force' && str_contains($out, 'force'), 'delete_server force route only with force');
    $app->calls = [];
    $t->handle(['server' => 5, 'server_name' => 'Survival', 'force' => 'false'], $ctx);
    $check($app->writes()[0]['path'] === 'servers/5', 'delete_server force "false" is not force');

    // ------------------------------------------------------------------ pt_BR output
    [$ctxPt, $appPt] = $mk(true, 'pt_BR');
    $appPt->handler = fn () => $lst([]);
    $check(str_contains($tool('AdminListUsers')->handle([], $ctxPt), 'Nenhum usuário'), 'pt_BR output');
    $check($throws(fn () => $tool('AdminServerInfo')->handle(['server' => '??'], $ctxPt), 'Servidor inválido') === true, 'pt_BR error');

    echo "\n$checks checks, $failures failures\n";
    exit($failures === 0 ? 0 : 1);
}
