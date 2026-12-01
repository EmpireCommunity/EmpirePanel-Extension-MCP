<?php

namespace EmpireMcp\Mcp\Tools;

use EmpireMcp\Mcp\ToolContext;

class ListBackups extends BaseTool
{
    public function name(): string { return 'list_backups'; }
    public function group(): string { return 'backups'; }
    public function level(): string { return 'read'; }
    public function properties(): array { return []; }

    public function handle(array $args, ToolContext $ctx): string
    {
        $r = $ctx->api->get($this->sv($ctx) . '/backups');
        $lines = [];
        foreach (($r['data'] ?? []) as $item) {
            $b = $item['attributes'] ?? [];
            $lines[] = '• ' . ($b['name'] ?? '') . ' — UUID ' . ($b['uuid'] ?? '') . ' — '
                . (! empty($b['completed_at']) ? $this->size($b['bytes'] ?? 0) : $this->out($ctx, 'in_progress'))
                . ' — ' . $this->date($b['created_at'] ?? null)
                . (! empty($b['is_locked']) ? ' — ' . $this->out($ctx, 'locked') : '')
                . (($b['is_successful'] ?? null) === false ? ' — ' . $this->out($ctx, 'failed') : '');
        }

        return $lines ? $this->untrusted($ctx, implode("\n", $lines)) : $this->out($ctx, 'none');
    }
}
