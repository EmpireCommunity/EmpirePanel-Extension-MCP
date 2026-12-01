<?php

declare(strict_types=1);

namespace EmpireMcp\Mcp\Tools;

use EmpireMcp\Mcp\ToolContext;

/** Application API: GET servers/{id}?include=allocations,user,node,egg. Environment values only on request. */
class AdminServerInfo extends AdminTool
{
    public function name(): string
    {
        return 'admin_server_info';
    }

    public function properties(): array
    {
        return ['server' => $this->pServer(), 'show_environment' => $this->pBool('show_environment')];
    }

    public function required(): array
    {
        return ['server'];
    }

    public function handle(array $args, ToolContext $ctx): string
    {
        $s = $this->server($ctx, $args['server'] ?? null, 'allocations,user,node,egg');
        $rel = $s['relationships'] ?? [];
        $lim = $s['limits'] ?? [];
        $feat = $s['feature_limits'] ?? [];
        $cont = $s['container'] ?? [];
        $u = $rel['user']['attributes'] ?? [];
        $unl = $this->out($ctx, 'unlimited');

        $lines = [
            $this->out($ctx, 'name', ['v' => $s['name'] ?? '-']),
            $this->out($ctx, 'id', ['id' => $s['id'] ?? '-', 'identifier' => $s['identifier'] ?? '-', 'uuid' => $s['uuid'] ?? '-']),
            $this->out($ctx, 'status', ['v' => ($s['status'] ?? null) ?: $this->out($ctx, 'status_ok')]),
            $this->out($ctx, 'owner', ['id' => $s['user'] ?? '-', 'username' => $u['username'] ?? '-', 'email' => $u['email'] ?? '-']),
            $this->out($ctx, 'node', ['id' => $s['node'] ?? '-', 'name' => $rel['node']['attributes']['name'] ?? '-']),
            $this->out($ctx, 'egg', ['id' => $s['egg'] ?? '-', 'name' => $rel['egg']['attributes']['name'] ?? '-']),
            $this->out($ctx, 'limits', [
                'ram' => $this->lim($lim['memory'] ?? 0, $unl), 'swap' => ((int) ($lim['swap'] ?? 0)) === -1 ? $unl : (string) (int) ($lim['swap'] ?? 0),
                'disk' => $this->lim($lim['disk'] ?? 0, $unl), 'cpu' => $this->lim($lim['cpu'] ?? 0, $unl), 'io' => $lim['io'] ?? '-',
            ]),
            $this->out($ctx, 'features', ['databases' => $feat['databases'] ?? '-', 'backups' => $feat['backups'] ?? '-', 'allocations' => $feat['allocations'] ?? '-']),
            $this->out($ctx, 'image', ['v' => $cont['image'] ?? '-']),
            $this->out($ctx, 'startup', ['v' => $cont['startup_command'] ?? '-']),
        ];

        $ports = [];
        foreach ((array) ($rel['allocations']['data'] ?? []) as $x) {
            $a = $x['attributes'] ?? [];
            $ports[] = ($a['alias'] ?: ($a['ip'] ?? '?')).':'.($a['port'] ?? '?').' (#'.($a['id'] ?? '?').')'.((int) ($a['id'] ?? 0) === (int) ($s['allocation'] ?? -1) ? ' *' : '');
        }
        $lines[] = $this->out($ctx, 'ports', ['v' => implode(', ', $ports) ?: '-']);

        $env = (array) ($cont['environment'] ?? []);
        if ($this->optBool($args, 'show_environment') === true) {
            $pairs = [];
            foreach ($env as $k => $v) {
                $pairs[] = $k.'='.(is_scalar($v) ? (string) $v : '');
            }
            $lines[] = $this->out($ctx, 'environment', ['v' => $pairs === [] ? '-' : $ctx->untrusted(implode("\n", $pairs))]);
        } else {
            $lines[] = $this->out($ctx, 'environment_names', ['v' => implode(', ', array_keys($env)) ?: '-']);
        }

        return implode("\n", $lines);
    }
}
