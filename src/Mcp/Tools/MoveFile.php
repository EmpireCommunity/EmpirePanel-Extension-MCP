<?php

namespace EmpireMcp\Mcp\Tools;

use EmpireMcp\Mcp\ToolContext;

class MoveFile extends BaseTool
{
    public function name(): string { return 'move'; }
    public function group(): string { return 'files'; }
    public function level(): string { return 'standard'; }
    public function mutates(): bool { return true; }
    public function properties(): array { return ['from' => $this->pStr('from'), 'to' => $this->pStr('to')]; }
    public function required(): array { return ['from', 'to']; }

    public function handle(array $args, ToolContext $ctx): string
    {
        $ctx->ensureServerReady();
        $from = $this->vFile($ctx, $args['from'] ?? null);
        $to = $this->vFile($ctx, $args['to'] ?? null);
        if ($from === '/' || $to === '/') {
            throw $this->fail($ctx, 'move_root');
        }
        $ctx->api->put($this->sv($ctx) . '/files/rename', [], ['root' => '/', 'files' => [['from' => substr($from, 1), 'to' => substr($to, 1)]]]);

        return $this->out($ctx, 'done', ['from' => $from, 'to' => $to]);
    }
}
