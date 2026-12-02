<?php

namespace EmpireMcp\Mcp\Tools;

use EmpireMcp\Mcp\ToolContext;

class RemoveAllocation extends BaseTool
{
    public function name(): string { return 'remove_allocation'; }
    public function group(): string { return 'network'; }
    public function level(): string { return 'full'; }
    public function mutates(): bool { return true; }
    public function properties(): array { return ['allocation' => $this->pInt('allocation')]; }
    public function required(): array { return ['allocation']; }

    public function handle(array $args, ToolContext $ctx): string
    {
        $ctx->ensureServerReady();
        $id = $this->vInt($ctx, $args['allocation'] ?? null, 'allocation');
        $ctx->api->delete($this->sv($ctx) . '/network/allocations/' . $id);

        return $this->out($ctx, 'done');
    }
}
