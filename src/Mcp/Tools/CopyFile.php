<?php

namespace EmpireMcp\Mcp\Tools;

use EmpireMcp\Mcp\ToolContext;

class CopyFile extends BaseTool
{
    public function name(): string { return 'copy_file'; }
    public function group(): string { return 'files'; }
    public function level(): string { return 'standard'; }
    public function properties(): array { return ['file' => $this->pStr('file')]; }
    public function required(): array { return ['file']; }

    public function handle(array $args, ToolContext $ctx): string
    {
        $ctx->ensureServerReady();
        $file = $this->vFile($ctx, $args['file'] ?? null);
        $ctx->api->post($this->sv($ctx) . '/files/copy', [], ['location' => $file]);

        return $this->out($ctx, 'done', ['file' => $file]);
    }
}
