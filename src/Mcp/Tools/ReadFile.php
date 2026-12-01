<?php

namespace EmpireMcp\Mcp\Tools;

use EmpireMcp\Mcp\ToolContext;

class ReadFile extends BaseTool
{
    public function name(): string { return 'read_file'; }
    public function group(): string { return 'files'; }
    public function level(): string { return 'read'; }
    public function properties(): array { return ['file' => $this->pStr('file')]; }
    public function required(): array { return ['file']; }

    public function handle(array $args, ToolContext $ctx): string
    {
        $file = $this->vFile($ctx, $args['file'] ?? null);
        $t = $ctx->api->get($this->sv($ctx) . '/files/contents', ['file' => $file]);
        $t = is_string($t) ? $t : (string) json_encode($t, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        $max = (int) $this->limit($ctx, 'read_bytes', 256 * 1024);
        $cut = strlen($t) > $max;
        if ($cut) {
            $t = mb_strcut($t, strlen($t) - $max);
        }

        return $file . ($cut ? ' ' . $this->out($ctx, 'tail_only') : '') . "\n" . $this->untrusted($ctx, $t);
    }
}
