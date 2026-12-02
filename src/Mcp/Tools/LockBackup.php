<?php

namespace EmpireMcp\Mcp\Tools;

use EmpireMcp\Mcp\ToolContext;

class LockBackup extends BaseTool
{
    public function name(): string { return 'lock_backup'; }
    public function group(): string { return 'backups'; }
    public function level(): string { return 'standard'; }
    public function mutates(): bool { return true; }
    public function properties(): array { return ['backup' => $this->pStr('backup')]; }
    public function required(): array { return ['backup']; }

    public function handle(array $args, ToolContext $ctx): string
    {
        $ctx->ensureServerReady();
        $uuid = $this->vUuid($ctx, $args['backup'] ?? null, 'backup');
        $r = $ctx->api->post($this->sv($ctx) . '/backups/' . rawurlencode($uuid) . '/lock');

        return $this->out($ctx, ! empty($r['attributes']['is_locked']) ? 'locked' : 'unlocked');
    }
}
