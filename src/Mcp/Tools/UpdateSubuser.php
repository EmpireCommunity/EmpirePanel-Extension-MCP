<?php

namespace EmpireMcp\Mcp\Tools;

use EmpireMcp\Mcp\ToolContext;

class UpdateSubuser extends UserTool
{
    public function name(): string { return 'update_subuser'; }
    public function group(): string { return 'users'; }
    public function level(): string { return 'standard'; }
    public function mutates(): bool { return true; }
    public function properties(): array { return ['subuser' => $this->pStr('subuser'), 'permissions' => $this->pArr('permissions')]; }
    public function required(): array { return ['subuser', 'permissions']; }

    public function handle(array $args, ToolContext $ctx): string
    {
        $ctx->ensureServerReady();
        $uuid = $this->vUuid($ctx, $args['subuser'] ?? null, 'subuser');
        $ctx->api->post($this->sv($ctx) . '/users/' . rawurlencode($uuid), [], ['permissions' => $this->vPermissions($ctx, $args['permissions'] ?? null)]);

        return $this->out($ctx, 'done');
    }
}
