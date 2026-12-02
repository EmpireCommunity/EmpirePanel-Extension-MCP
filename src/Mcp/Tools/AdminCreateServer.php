<?php

declare(strict_types=1);

namespace EmpireMcp\Mcp\Tools;

use EmpireMcp\Mcp\ToolContext;

/**
 * Application API: POST servers. The owner is resolved by id/e-mail/username, the egg's variables are filled with
 * their defaults (the panel validates every variable), the node is picked from GET nodes/deployable (capacity,
 * maintenance and egg tags are honoured) and the allocation is the lowest free port of that node.
 *
 * Idea (resolve node by the panel's own deployment rules, defaults from the egg): izuna AdminTool CreateServer,
 * see src/Tools/Admin/CreateServer.php:44-133 (MIT) — rewritten here on top of the Application API.
 */
class AdminCreateServer extends AdminTool
{
    public function name(): string
    {
        return 'admin_create_server';
    }

    public function mutates(): bool
    {
        return true;
    }

    public function properties(): array
    {
        return [
            'name' => $this->pStr('name'),
            'owner' => $this->pStr('owner'),
            'egg' => $this->pInt('egg'),
            'node' => $this->pInt('node'),
            'port' => $this->pInt('port'),
            'memory' => $this->pInt('memory'),
            'disk' => $this->pInt('disk'),
            'cpu' => $this->pInt('cpu'),
            'swap' => $this->pInt('swap'),
            'io' => $this->pInt('io'),
            'threads' => $this->pStr('threads'),
            'databases' => $this->pInt('databases'),
            'backups' => $this->pInt('backups'),
            'allocations' => $this->pInt('allocations'),
            'image' => $this->pStr('image'),
            'startup' => $this->pStr('startup'),
            'environment' => $this->pObj('environment'),
            'description' => $this->pStr('description'),
            'oom_disabled' => $this->pBool('oom_disabled'),
            'start_on_completion' => $this->pBool('start_on_completion'),
        ];
    }

    public function required(): array
    {
        return ['name', 'owner', 'egg', 'memory', 'disk', 'cpu'];
    }

    public function handle(array $args, ToolContext $ctx): string
    {
        $name = $this->reqText($ctx, $args['name'] ?? null, 191, 'name');
        $eggId = $this->id($ctx, $args['egg'] ?? null, 'egg');
        $nodeId = isset($args['node']) ? $this->id($ctx, $args['node'], 'node') : null;
        $port = $this->optInt($ctx, $args, 'port', 1, 65535);
        $memory = $this->reqInt($ctx, $args, 'memory', 0, 2147483647);
        $disk = $this->reqInt($ctx, $args, 'disk', 0, 2147483647);
        $cpu = $this->reqInt($ctx, $args, 'cpu', 0, 100000);
        $swap = $this->optSigned($ctx, $args, 'swap', -1, 2147483647) ?? 0;
        $io = $this->optInt($ctx, $args, 'io', 10, 1000) ?? 500;
        $threads = $this->optText($ctx, $args, 'threads', 191);
        if ($threads !== null && preg_match('/^[0-9\-,]+$/', $threads) !== 1) {
            throw $this->err($ctx, 'threads');
        }
        $databases = $this->optInt($ctx, $args, 'databases', 0, 100000) ?? 0;
        $backups = $this->optInt($ctx, $args, 'backups', 0, 100000) ?? 0;
        $allocations = $this->optInt($ctx, $args, 'allocations', 0, 100000) ?? 0;
        $image = isset($args['image']) && $args['image'] !== '' ? $this->image($ctx, $args['image']) : null;
        $startup = $this->optText($ctx, $args, 'startup', 4096);
        $env = $this->environment($ctx, $args['environment'] ?? null);
        $description = trim($ctx->text($args['description'] ?? '', 1000, $this->label($ctx, 'description'), true));
        $oom = $this->optBool($args, 'oom_disabled');
        $start = $this->optBool($args, 'start_on_completion') === true;

        $api = $ctx->application();
        $owner = $this->user($ctx, $args['owner'] ?? null);
        $egg = $this->attrs($api->get('eggs/'.$eggId, ['include' => 'variables']), $ctx);

        // Every variable of the egg with its default, then the values given. Unknown names are refused.
        $environment = [];
        foreach ((array) ($egg['relationships']['variables']['data'] ?? []) as $v) {
            $a = $v['attributes'] ?? [];
            if (isset($a['env_variable'])) {
                $environment[(string) $a['env_variable']] = (string) ($a['default_value'] ?? '');
            }
        }
        foreach ($env as $k => $v) {
            if (! array_key_exists($k, $environment)) {
                throw $this->err($ctx, 'unknown_variable', ['name' => $k, 'list' => implode(', ', array_keys($environment)) ?: '-']);
            }
            $environment[$k] = $v;
        }

        if ($image === null) {
            $images = array_values((array) ($egg['docker_images'] ?? []));
            $image = isset($images[0]) && is_string($images[0]) ? $images[0] : throw $this->err($ctx, 'egg_no_image');
        }
        if ($startup === null) {
            $startup = (string) ($egg['startup'] ?? '');
            if ($startup === '') {
                throw $this->err($ctx, 'egg_no_startup');
            }
        }

        // The panel's own deployment rules: capacity (with overallocation), maintenance mode and egg tags.
        $viable = $api->get('nodes/deployable', ['memory' => $memory, 'disk' => $disk, 'egg' => $eggId]);
        $nodes = [];
        foreach ((array) ($viable['data'] ?? []) as $n) {
            $a = (array) ($n['attributes'] ?? []);
            if (isset($a['id'])) {
                $nodes[(int) $a['id']] = $a;
            }
        }
        if ($nodes === []) {
            throw $this->err($ctx, 'no_viable_node');
        }
        if ($nodeId !== null) {
            if (! isset($nodes[$nodeId])) {
                throw $this->err($ctx, 'node_not_viable', ['node' => $nodeId]);
            }
        } else {
            $best = null;
            $room = -1;
            foreach ($nodes as $id => $a) {
                $free = (int) round(((int) ($a['memory'] ?? 0)) * (1 + ((int) ($a['memory_overallocate'] ?? 0)) / 100)) - (int) ($a['allocated_resources']['memory'] ?? 0);
                if ($free > $room) {
                    $room = $free;
                    $best = $id;
                }
            }
            $nodeId = (int) $best;
        }

        $free = $api->get('nodes/'.$nodeId.'/allocations', ['filter[server_id]' => 'none', 'filter[port]' => $port, 'per_page' => 1]);
        $alloc = ((array) ($free['data'] ?? []))[0]['attributes'] ?? null;
        if (! is_array($alloc) || ! isset($alloc['id'])) {
            throw $this->err($ctx, $port === null ? 'no_free_allocation' : 'port_not_free', ['node' => $nodeId, 'port' => $port]);
        }

        $payload = [
            'name' => $name,
            'description' => $description,
            'user' => (int) $owner['id'],
            'egg' => $eggId,
            'docker_image' => $image,
            'startup' => $startup,
            'environment' => $environment,
            'limits' => ['memory' => $memory, 'swap' => $swap, 'disk' => $disk, 'io' => $io, 'cpu' => $cpu, 'threads' => $threads],
            'feature_limits' => ['databases' => $databases, 'allocations' => $allocations, 'backups' => $backups],
            'allocation' => ['default' => (int) $alloc['id']],
            'start_on_completion' => $start,
        ];
        if ($oom !== null) {
            $payload['oom_disabled'] = $oom;
        }

        $created = $this->attrs($api->post('servers', [], $payload), $ctx);

        return $this->out($ctx, 'done', [
            'name' => $created['name'] ?? $name,
            'id' => $created['id'] ?? '-',
            'identifier' => $created['identifier'] ?? '-',
            'node' => $nodes[$nodeId]['name'] ?? $nodeId,
            'address' => (($alloc['alias'] ?? null) ?: ($alloc['ip'] ?? '?')).':'.($alloc['port'] ?? '?'),
        ]);
    }
}
