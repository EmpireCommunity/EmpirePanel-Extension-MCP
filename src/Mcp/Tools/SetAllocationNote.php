<?php

namespace EmpireMcp\Mcp\Tools;

use EmpireMcp\Mcp\ToolContext;

class SetAllocationNote extends BaseTool
{
    public function name(): string { return 'set_allocation_note'; }
    public function group(): string { return 'network'; }
    public function level(): string { return 'standard'; }
    public function properties(): array { return ['allocation' => $this->pInt('allocation'), 'notes' => $this->pStr('notes')]; }
    public function required(): array { return ['allocation', 'notes']; }

    public function handle(array $args, ToolContext $ctx): string
    {
        $ctx->ensureServerReady();
        $id = $this->vInt($ctx, $args['allocation'] ?? null, 'allocation');
        $ctx->api->post($this->sv($ctx) . '/network/allocations/' . $id, [], ['notes' => $this->vText($ctx, $args['notes'] ?? '', 255, 'notes')]);

        return $this->out($ctx, 'done');
    }
}
