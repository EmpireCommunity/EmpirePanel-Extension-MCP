<?php

namespace EmpireMcp\Mcp\Tools;

use EmpireMcp\Mcp\ToolContext;

class Chmod extends BaseTool
{
    public function name(): string { return 'chmod'; }
    public function group(): string { return 'files'; }
    public function level(): string { return 'standard'; }
    public function mutates(): bool { return true; }
    public function properties(): array
    {
        return ['directory' => $this->pStr('directory'), 'items' => $this->pArr('items'), 'mode' => $this->pStr('mode')];
    }
    public function required(): array { return ['directory', 'items', 'mode']; }

    public function handle(array $args, ToolContext $ctx): string
    {
        $ctx->ensureServerReady();
        $mode = trim((string) ($args['mode'] ?? ''));
        if (! preg_match('/^[0-7]{3,4}$/', $mode)) {
            throw $this->fail($ctx, 'mode');
        }
        $files = array_map(fn ($f) => ['file' => $f, 'mode' => $mode], $this->vNames($ctx, $args['items'] ?? null));
        $ctx->api->post($this->sv($ctx) . '/files/chmod', [], ['root' => $this->vPath($ctx, $args['directory'] ?? null), 'files' => $files]);

        return $this->out($ctx, 'done', ['mode' => $mode]);
    }
}
