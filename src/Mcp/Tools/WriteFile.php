<?php

namespace EmpireMcp\Mcp\Tools;

use EmpireMcp\Mcp\ToolContext;

class WriteFile extends BaseTool
{
    public function name(): string { return 'write_file'; }
    public function group(): string { return 'files'; }
    public function level(): string { return 'standard'; }
    public function mutates(): bool { return true; }
    public function properties(): array { return ['file' => $this->pStr('file'), 'content' => $this->pStr('content')]; }
    public function required(): array { return ['file', 'content']; }

    public function handle(array $args, ToolContext $ctx): string
    {
        $file = $this->vFile($ctx, $args['file'] ?? null);
        if (str_ends_with($file, '/')) {
            throw $this->fail($ctx, 'not_a_file');
        }
        $text = (string) ($args['content'] ?? '');
        $max = (int) $this->limit($ctx, 'write_bytes', 512 * 1024);
        if (strlen($text) > $max) {
            throw $this->fail($ctx, 'too_big', ['kb' => (int) floor($max / 1024)]);
        }
        $ctx->api->post($this->sv($ctx) . '/files/write', ['file' => $file], null, $text);

        return $this->out($ctx, 'done', ['file' => $file, 'bytes' => strlen($text)]);
    }
}
