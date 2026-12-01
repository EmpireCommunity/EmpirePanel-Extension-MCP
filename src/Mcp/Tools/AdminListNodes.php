<?php

declare(strict_types=1);

namespace EmpireMcp\Mcp\Tools;

use EmpireMcp\Mcp\ToolContext;

/** Application API: GET nodes (+ nodes/{id}/allocations for the usage counts). Never prints daemon tokens. */
class AdminListNodes extends AdminTool
{
    public function name(): string
    {
        return 'admin_list_nodes';
    }

    public function properties(): array
    {
        return ['node' => $this->pInt('node'), 'ports' => $this->pInt('ports')];
    }

    public function handle(array $args, ToolContext $ctx): string
    {
        $api = $ctx->application();
        $one = isset($args['node']) ? $this->id($ctx, $args['node'], 'node') : null;
        $ports = $this->optInt($ctx, $args, 'ports', 1, 100) ?? 20;

        if ($one !== null) {
            $nodes = [$this->attrs($api->get('nodes/'.$one, ['include' => 'location']), $ctx)];
            $head = '';
        } else {
            $r = $api->get('nodes', ['include' => 'location', 'per_page' => 100]);
            $nodes = array_map(fn ($i): array => (array) ($i['attributes'] ?? []), (array) ($r['data'] ?? []));
            $head = $this->pagination($ctx, $r);
        }
        if ($nodes === []) {
            return $this->out($ctx, 'none');
        }

        $lines = [];
        foreach ($nodes as $n) {
            $id = (int) ($n['id'] ?? 0);
            $used = $n['allocated_resources'] ?? [];
            $total = $api->get('nodes/'.$id.'/allocations', ['per_page' => 1]);
            $free = $api->get('nodes/'.$id.'/allocations', ['per_page' => $one !== null ? $ports : 1, 'filter[server_id]' => 'none']);
            $allocTotal = (int) ($total['meta']['pagination']['total'] ?? 0);
            $allocFree = (int) ($free['meta']['pagination']['total'] ?? 0);
            $memMax = (int) round(((int) ($n['memory'] ?? 0)) * (1 + ((int) ($n['memory_overallocate'] ?? 0)) / 100));
            $diskMax = (int) round(((int) ($n['disk'] ?? 0)) * (1 + ((int) ($n['disk_overallocate'] ?? 0)) / 100));

            $lines[] = $this->out($ctx, 'line', [
                'id' => $id,
                'name' => $n['name'] ?? '-',
                'fqdn' => $n['fqdn'] ?? '-',
                'location' => $n['relationships']['location']['attributes']['short'] ?? '-',
                'ram_used' => (int) ($used['memory'] ?? 0),
                'ram_total' => (int) ($n['memory'] ?? 0),
                'ram_max' => $memMax,
                'disk_used' => (int) ($used['disk'] ?? 0),
                'disk_total' => (int) ($n['disk'] ?? 0),
                'disk_max' => $diskMax,
                'free' => $allocFree,
                'total' => $allocTotal,
            ]).(! empty($n['maintenance_mode']) ? ' — '.$this->out($ctx, 'maintenance') : '').(isset($n['public']) && ! $n['public'] ? ' — '.$this->out($ctx, 'private') : '');

            if ($one !== null) {
                $list = [];
                foreach ((array) ($free['data'] ?? []) as $item) {
                    $a = $item['attributes'] ?? [];
                    $list[] = ($a['alias'] ?: ($a['ip'] ?? '?')).':'.($a['port'] ?? '?').' (#'.($a['id'] ?? '?').')';
                }
                $lines[] = $list === [] ? $this->out($ctx, 'no_free_ports') : $this->out($ctx, 'free_ports', ['list' => implode(', ', $list)]);
            }
        }

        return trim(implode("\n", $lines)."\n".$head);
    }
}
