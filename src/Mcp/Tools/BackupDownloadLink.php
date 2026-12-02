<?php

namespace EmpireMcp\Mcp\Tools;

use EmpireMcp\Mcp\ToolContext;

class BackupDownloadLink extends BaseTool
{
    public function name(): string { return 'backup_download_link'; }
    public function group(): string { return 'backups'; }
    public function level(): string { return 'read'; }
    public function properties(): array { return ['backup' => $this->pStr('backup')]; }
    public function required(): array { return ['backup']; }

    public function handle(array $args, ToolContext $ctx): string
    {
        $uuid = $this->vUuid($ctx, $args['backup'] ?? null, 'backup');
        $r = $ctx->api->get($this->sv($ctx) . '/backups/' . rawurlencode($uuid) . '/download');

        return $this->out($ctx, 'link', ['url' => $r['attributes']['url'] ?? '-']);
    }
}
