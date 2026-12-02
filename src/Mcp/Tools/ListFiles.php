<?php

namespace EmpireMcp\Mcp\Tools;

use EmpireMcp\Mcp\ToolContext;

class ListFiles extends BaseTool
{
    public function name(): string { return 'list_files'; }
    public function group(): string { return 'files'; }
    public function level(): string { return 'read'; }
    public function properties(): array { return ['directory' => $this->pStr('directory')]; }

    public function handle(array $args, ToolContext $ctx): string
    {
        $dir = $this->vPath($ctx, $args['directory'] ?? null);
        $r = $ctx->api->get($this->sv($ctx) . '/files/list', ['directory' => $dir]);
        $items = [];
        foreach (($r['data'] ?? []) as $item) {
            $f = $item['attributes'] ?? [];
            $isFile = ! empty($f['is_file']);
            $items[] = ($isFile ? '📄' : '📁') . ' ' . ($f['name'] ?? '')
                . ($isFile ? ' (' . $this->size($f['size'] ?? 0) . ')' : '/')
                . ' — ' . $this->date($f['modified_at'] ?? null) . ' — ' . ($f['mode'] ?? '');
        }
        // File names can be chosen by players/mod authors: untrusted.
        $body = $items ? $this->untrusted($ctx, implode("\n", $items)) : $this->out($ctx, 'empty');

        return $this->out($ctx, 'header', ['dir' => $dir, 'count' => count($items)]) . "\n" . $body;
    }
}
