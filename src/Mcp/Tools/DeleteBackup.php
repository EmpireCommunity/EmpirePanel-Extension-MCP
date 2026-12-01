<?php

namespace EmpireMcp\Mcp\Tools;

use EmpireMcp\Mcp\ToolContext;

class DeleteBackup extends BaseTool
{
    public function name(): string { return 'delete_backup'; }
    public function group(): string { return 'backups'; }
    public function level(): string { return 'full'; }
    public function mutates(): bool { return true; }
    public function properties(): array { return ['backup' => $this->pStr('backup')]; }
    public function required(): array { return ['backup']; }

    public function handle(array $args, ToolContext $ctx): string
    {
        $ctx->ensureServerReady();
        $uuid = $this->vUuid($ctx, $args['backup'] ?? null, 'backup');
        $ctx->api->delete($this->sv($ctx) . '/backups/' . rawurlencode($uuid));

        return $this->out($ctx, 'done');
    }
}
