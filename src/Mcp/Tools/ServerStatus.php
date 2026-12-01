<?php

namespace EmpireMcp\Mcp\Tools;

use EmpireMcp\Mcp\ToolContext;

class ServerStatus extends BaseTool
{
    public function name(): string { return 'server_status'; }
    public function group(): string { return 'servers'; }
    public function level(): string { return 'read'; }
    public function properties(): array { return []; }

    public function handle(array $args, ToolContext $ctx): string
    {
        $r = $ctx->api->get($this->sv($ctx) . '/resources')['attributes'] ?? [];
        $u = $r['resources'] ?? [];

        return implode("\n", [
            $this->out($ctx, 'state', ['v' => $r['current_state'] ?? '-']),
            $this->out($ctx, 'cpu', ['v' => sprintf('%.1f', (float) ($u['cpu_absolute'] ?? 0))]),
            $this->out($ctx, 'memory', ['v' => $this->size($u['memory_bytes'] ?? 0)]),
            $this->out($ctx, 'disk', ['v' => $this->size($u['disk_bytes'] ?? 0)]),
            $this->out($ctx, 'network', ['rx' => $this->size($u['network_rx_bytes'] ?? 0), 'tx' => $this->size($u['network_tx_bytes'] ?? 0)]),
            $this->out($ctx, 'uptime', ['v' => (int) floor(($u['uptime'] ?? 0) / 60000)]),
        ]);
    }
}
