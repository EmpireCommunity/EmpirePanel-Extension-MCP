<?php

namespace EmpireMcp\Mcp\Tools;

use EmpireMcp\Mcp\ToolContext;

class SendCommand extends BaseTool
{
    public function name(): string { return 'send_command'; }
    public function group(): string { return 'console'; }
    public function level(): string { return 'standard'; }
    public function mutates(): bool { return true; }
    public function properties(): array { return ['command' => $this->pStr('command')]; }
    public function required(): array { return ['command']; }

    public function handle(array $args, ToolContext $ctx): string
    {
        $cmd = trim($this->vText($ctx, $args['command'] ?? '', 1000, 'command'));
        if ($cmd === '') {
            throw $this->fail($ctx, 'empty', ['what' => $this->label($ctx, 'command')]);
        }
        $ctx->api->post($this->sv($ctx) . '/command', [], ['command' => $cmd]);

        return $this->out($ctx, 'done', ['command' => $cmd]);
    }
}
