<?php

namespace EmpireMcp\Mcp\Tools;

use EmpireMcp\Mcp\ToolContext;

class CreateSubuser extends UserTool
{
    public function name(): string { return 'create_subuser'; }
    public function group(): string { return 'users'; }
    public function level(): string { return 'standard'; }
    public function mutates(): bool { return true; }
    public function properties(): array { return ['email' => $this->pStr('email'), 'permissions' => $this->pArr('permissions')]; }
    public function required(): array { return ['email', 'permissions']; }

    public function handle(array $args, ToolContext $ctx): string
    {
        $ctx->ensureServerReady();
        $email = trim((string) ($args['email'] ?? ''));
        if (! preg_match('/^[^\s@]{1,64}@[^\s@]{1,190}\.[^\s@]{2,}$/', $email)) {
            throw $this->fail($ctx, 'email');
        }
        $r = $ctx->api->post($this->sv($ctx) . '/users', [], ['email' => $email, 'permissions' => $this->vPermissions($ctx, $args['permissions'] ?? null)]);

        return $this->out($ctx, 'done', ['who' => $r['attributes']['username'] ?? $email, 'uuid' => $r['attributes']['uuid'] ?? '-']);
    }
}
