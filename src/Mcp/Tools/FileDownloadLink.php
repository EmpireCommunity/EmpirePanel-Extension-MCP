<?php

namespace EmpireMcp\Mcp\Tools;

use EmpireMcp\Mcp\ToolContext;

class FileDownloadLink extends BaseTool
{
    public function name(): string { return 'file_download_link'; }
    public function group(): string { return 'files'; }
    public function level(): string { return 'read'; }
    public function properties(): array { return ['file' => $this->pStr('file')]; }
    public function required(): array { return ['file']; }

    public function handle(array $args, ToolContext $ctx): string
    {
        $r = $ctx->api->get($this->sv($ctx) . '/files/download', ['file' => $this->vFile($ctx, $args['file'] ?? null)]);

        return $this->out($ctx, 'link', ['url' => $r['attributes']['url'] ?? '-']);
    }
}
