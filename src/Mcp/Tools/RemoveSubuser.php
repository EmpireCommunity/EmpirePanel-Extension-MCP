<?php

namespace EmpireMcp\Mcp\Tools;

use EmpireMcp\Mcp\ToolContext;

class RemoveSubuser extends UserTool
{
    public function name(): string { return 'remove_subuser'; }
    public function group(): string { return 'users'; }
    public function level(): string { return 'full'; }
    public function mutates(): bool { return true; }
    public function properties(): array { return ['subuser' => $this->pStr('subuser')]; }
    public function required(): array { return ['subuser']; }

    public function handle(array $args, ToolContext $ctx): string
    {
        $ctx->ensureServerReady();
        $uuid = $this->vUuid($ctx, $args['subuser'] ?? null, 'subuser');
        $ctx->api->delete($this->sv($ctx) . '/users/' . rawurlencode($uuid));

        return $this->out($ctx, 'done');
    }
}
