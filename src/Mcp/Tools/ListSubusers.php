<?php

namespace EmpireMcp\Mcp\Tools;

use EmpireMcp\Mcp\ToolContext;

class ListSubusers extends BaseTool
{
    public function name(): string { return 'list_subusers'; }
    public function group(): string { return 'users'; }
    public function level(): string { return 'read'; }
    public function properties(): array { return []; }

    public function handle(array $args, ToolContext $ctx): string
    {
        $r = $ctx->api->get($this->sv($ctx) . '/users');
        $lines = [];
        foreach (($r['data'] ?? []) as $item) {
            $u = $item['attributes'] ?? [];
            $lines[] = '• ' . ($u['username'] ?? '') . ' <' . ($u['email'] ?? '') . '> — UUID ' . ($u['uuid'] ?? '')
                . (! empty($u['2fa_enabled']) ? ' — 2FA' : '') . "\n    " . implode(', ', $u['permissions'] ?? []);
        }

        return $lines ? implode("\n", $lines) : $this->out($ctx, 'none');
    }
}
