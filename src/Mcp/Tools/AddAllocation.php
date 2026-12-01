<?php

namespace EmpireMcp\Mcp\Tools;

use EmpireMcp\Mcp\ToolContext;

class AddAllocation extends BaseTool
{
    public function name(): string { return 'add_allocation'; }
    public function group(): string { return 'network'; }
    public function level(): string { return 'standard'; }
    public function mutates(): bool { return true; }
    public function properties(): array { return []; }

    public function handle(array $args, ToolContext $ctx): string
    {
        $ctx->ensureServerReady();
        $r = $ctx->api->post($this->sv($ctx) . '/network/allocations');
        $p = $r['attributes'] ?? [];

        return $this->out($ctx, 'done', ['id' => $p['id'] ?? '-', 'address' => (($p['ip_alias'] ?? null) ?: ($p['ip'] ?? '')) . ':' . ($p['port'] ?? '')]);
    }
}
