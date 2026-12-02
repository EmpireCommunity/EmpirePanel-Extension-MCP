<?php

namespace EmpireMcp\Mcp\Tools;

use EmpireMcp\Mcp\ToolContext;

class ListAllocations extends BaseTool
{
    public function name(): string { return 'list_allocations'; }
    public function group(): string { return 'network'; }
    public function level(): string { return 'read'; }
    public function properties(): array { return []; }

    public function handle(array $args, ToolContext $ctx): string
    {
        $r = $ctx->api->get($this->sv($ctx) . '/network/allocations');
        $lines = [];
        foreach (($r['data'] ?? []) as $item) {
            $p = $item['attributes'] ?? [];
            $lines[] = $this->out($ctx, 'line', ['id' => $p['id'] ?? '', 'address' => (($p['ip_alias'] ?? null) ?: ($p['ip'] ?? '')) . ':' . ($p['port'] ?? '')])
                . (! empty($p['is_default']) ? ' — ' . $this->out($ctx, 'primary') : '')
                . (! empty($p['notes']) ? ' — ' . $this->out($ctx, 'note', ['v' => $p['notes']]) : '');
        }

        return $lines ? implode("\n", $lines) : $this->out($ctx, 'none');
    }
}
