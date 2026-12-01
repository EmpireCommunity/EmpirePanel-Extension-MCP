<?php

namespace EmpireMcp\Mcp\Tools;

use EmpireMcp\Mcp\ToolContext;

class ListServers extends BaseTool
{
    public function name(): string { return 'list_servers'; }
    public function group(): string { return 'servers'; }
    public function level(): string { return 'read'; }
    public function usesServer(): bool { return false; }
    public function properties(): array { return []; }

    public function handle(array $args, ToolContext $ctx): string
    {
        $r = $ctx->api->get('', ['per_page' => 100]);
        $lines = [];
        foreach (($r['data'] ?? []) as $item) {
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
            if (empty($a['server_owner'])) {
                $line .= ' — ' . $this->out($ctx, 'subuser');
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
