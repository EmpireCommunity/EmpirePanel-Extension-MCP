<?php

namespace EmpireMcp\Mcp\Tools;

use EmpireMcp\Mcp\ToolContext;

class Decompress extends BaseTool
{
    public function name(): string { return 'decompress'; }
    public function group(): string { return 'files'; }
    public function level(): string { return 'standard'; }
    public function mutates(): bool { return true; }
    public function properties(): array { return ['file' => $this->pStr('file')]; }
    public function required(): array { return ['file']; }

    public function handle(array $args, ToolContext $ctx): string
    {
        $ctx->ensureServerReady();
        $file = $this->vFile($ctx, $args['file'] ?? null);
        if (! preg_match('/\.(zip|tar|tar\.gz|tgz|tar\.bz2|tar\.xz|gz|rar|7z)$/i', $file)) {
            throw $this->fail($ctx, 'not_archive');
        }
        [$root, $name] = $this->splitPath($file);
        $ctx->api->post($this->sv($ctx) . '/files/decompress', [], ['root' => $root, 'file' => $name]);

        return $this->out($ctx, 'done', ['file' => $file, 'root' => $root]);
    }
}
