<?php

namespace EmpireMcp\Mcp\Tools;

use EmpireMcp\Mcp\ToolContext;

class ListServers extends BaseTool
{
    public function name(): string { return 'list_servers'; }
    public function group(): string { return 'servers'; }
    public function level(): string { return 'read'; }
    public function usesServer(): bool { return false; }
    public function properties(): array { return ['scope' => $this->pEnum('scope', ['mine', 'all'])]; }

    /** Up to 5 pages (100 servers each) of `GET /api/client`. @return list<array> */
    private function fetch(ToolContext $ctx, array $query): array
    {
        $items = [];
        for ($page = 1; $page <= 5; $page++) {
            $r = $ctx->api->get('', $query + ['per_page' => 100, 'page' => $page]);
            foreach (($r['data'] ?? []) as $item) {
                $items[] = $item;
            }
            if ($page >= (int) ($r['meta']['pagination']['total_pages'] ?? 1)) {
                break;
            }
        }

        return $items;
    }

    public function handle(array $args, ToolContext $ctx): string
    {
        $scope = (string) ($args['scope'] ?? 'mine') ?: 'mine';
        if (! in_array($scope, ['mine', 'all'], true)) {
            throw $this->fail($ctx, 'bad_scope');
        }
        if ($scope === 'all' && ! $ctx->user->root_admin) {
            throw $this->fail($ctx, 'scope_all_root');
        }

        $mine = $this->fetch($ctx, []);
        $mineIds = [];
        foreach ($mine as $item) {
            $mineIds[(string) ($item['attributes']['identifier'] ?? '')] = true;
        }
        // `type=admin-all`: every server of the panel (root administrators only).
        $items = $scope === 'all' ? $this->fetch($ctx, ['type' => 'admin-all']) : $mine;

        $lines = [];
        foreach ($items as $item) {
            $a = $item['attributes'] ?? [];
            if (! $this->serverAllowed($ctx, (string) ($a['identifier'] ?? ''))) {
                continue;
            }
            $alloc = null;
            foreach (($a['relationships']['allocations']['data'] ?? []) as $x) {
                if (! empty($x['attributes']['is_default'])) {
                    $alloc = $x['attributes'];
                    break;
                }
            }
            $lim = $a['limits'] ?? [];
            $line = $this->out($ctx, 'line', [
                'name' => $a['name'] ?? '-',
                'id' => $a['identifier'] ?? '-',
                'address' => $alloc ? (($alloc['ip_alias'] ?? null) ?: $alloc['ip']) . ':' . $alloc['port'] : '-',
                'ram' => $lim['memory'] ?? 0,
                'disk' => $lim['disk'] ?? 0,
                'cpu' => $lim['cpu'] ?? 0,
            ]);
            if (! empty($a['server_owner'])) {
                $line .= ' — ' . $this->out($ctx, 'owner');
            } elseif (isset($mineIds[(string) ($a['identifier'] ?? '')])) {
                $line .= ' — ' . $this->out($ctx, 'subuser');
            } else {
                $line .= ' — ' . $this->out($ctx, 'admin');
            }
            if (! empty($a['is_suspended'])) {
                $line .= ' — ' . $this->out($ctx, 'suspended');
            }
            if (! empty($a['status'])) {
                $line .= ' — ' . $a['status'];
            }
            $lines[] = $line;
        }

        return $lines ? implode("\n", $lines) : $this->out($ctx, 'none');
    }
}
