<?php

namespace EmpireMcp\Mcp\Tools;

use EmpireMcp\Mcp\ToolContext;

class DeleteFiles extends BaseTool
{
    public function name(): string { return 'delete_files'; }
    public function group(): string { return 'files'; }
    public function level(): string { return 'full'; }
    public function mutates(): bool { return true; }
    public function properties(): array { return ['directory' => $this->pStr('directory'), 'items' => $this->pArr('items')]; }
    public function required(): array { return ['directory', 'items']; }

    public function handle(array $args, ToolContext $ctx): string
    {
        $ctx->ensureServerReady();
        $dir = $this->vPath($ctx, $args['directory'] ?? null);
        $items = $this->vNames($ctx, $args['items'] ?? null);
        $ctx->api->post($this->sv($ctx) . '/files/delete', [], ['root' => $dir, 'files' => $items]);

        return $this->out($ctx, 'done', ['dir' => $dir, 'items' => implode(', ', $items)]);
    }
}
