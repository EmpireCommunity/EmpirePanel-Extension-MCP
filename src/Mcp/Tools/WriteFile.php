<?php

namespace EmpireMcp\Mcp\Tools;

use EmpireMcp\Mcp\ToolContext;

/**
 * `expected_sha256` is optimistic concurrency as in the MIT-licensed "MCP for AI Assistants" extension (izuna),
 * src/Tools/Files/EditFile.php: the file is read first and the write is refused when it changed since the agent read it.
 * (The check and the write are two requests, so it narrows the race window; it cannot close it.)
 */
class WriteFile extends BaseTool
{
    public function name(): string { return 'write_file'; }
    public function group(): string { return 'files'; }
    public function level(): string { return 'standard'; }
    public function mutates(): bool { return true; }
    public function properties(): array
    {
        return ['file' => $this->pStr('file'), 'content' => $this->pStr('content'), 'expected_sha256' => $this->pStr('expected_sha256')];
    }
    public function required(): array { return ['file', 'content']; }

    public function handle(array $args, ToolContext $ctx): string
    {
        $ctx->ensureServerReady();
        $file = $this->vFile($ctx, $args['file'] ?? null);
        if (str_ends_with($file, '/')) {
            throw $this->fail($ctx, 'not_a_file');
        }
        $text = (string) ($args['content'] ?? '');
        $max = (int) $this->limit($ctx, 'write_bytes', 512 * 1024);
        if (strlen($text) > $max) {
            throw $this->fail($ctx, 'too_big', ['kb' => (int) floor($max / 1024)]);
        }
        $expected = $this->vSha($ctx, $args['expected_sha256'] ?? null);
        if ($expected !== null) {
            $now = hash('sha256', $this->fetchFile($ctx, $file));
            if ($now !== $expected) {
                throw $this->fail($ctx, 'sha_mismatch', ['file' => $file, 'sha' => $now]);
            }
        }
        $ctx->api->post($this->sv($ctx) . '/files/write', ['file' => $file], null, $text);

        return $this->out($ctx, 'done', ['file' => $file, 'bytes' => strlen($text), 'sha' => hash('sha256', $text)]);
    }
}
