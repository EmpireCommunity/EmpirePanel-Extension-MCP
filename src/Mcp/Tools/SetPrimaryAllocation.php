<?php

namespace EmpireMcp\Mcp\Tools;

use EmpireMcp\Mcp\ToolContext;

class SetPrimaryAllocation extends BaseTool
{
    public function name(): string { return 'set_primary_allocation'; }
    public function group(): string { return 'network'; }
    public function level(): string { return 'standard'; }
    public function mutates(): bool { return true; }
    public function properties(): array { return ['allocation' => $this->pInt('allocation')]; }
    public function required(): array { return ['allocation']; }

    public function handle(array $args, ToolContext $ctx): string
    {
        $ctx->ensureServerReady();
        $id = $this->vInt($ctx, $args['allocation'] ?? null, 'allocation');
        $ctx->api->post($this->sv($ctx) . '/network/allocations/' . $id . '/primary');

        return $this->out($ctx, 'done');
    }
}
