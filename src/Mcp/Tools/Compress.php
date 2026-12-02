<?php

namespace EmpireMcp\Mcp\Tools;

use EmpireMcp\Mcp\ToolContext;

class Compress extends BaseTool
{
    public function name(): string { return 'compress'; }
    public function group(): string { return 'files'; }
    public function level(): string { return 'standard'; }
    public function properties(): array { return ['directory' => $this->pStr('directory'), 'items' => $this->pArr('items')]; }
    public function required(): array { return ['directory', 'items']; }

    public function handle(array $args, ToolContext $ctx): string
    {
        $ctx->ensureServerReady();
        $r = $ctx->api->post($this->sv($ctx) . '/files/compress', [], [
            'root' => $this->vPath($ctx, $args['directory'] ?? null),
            'files' => $this->vNames($ctx, $args['items'] ?? null),
        ]);

        return $this->out($ctx, 'done', [
            'name' => $r['attributes']['name'] ?? $this->out($ctx, 'see_list'),
            'size' => $this->size($r['attributes']['size'] ?? 0),
        ]);
    }
}
