<?php

namespace EmpireMcp\Mcp\Tools;

use EmpireMcp\Mcp\ToolContext;

class Power extends BaseTool
{
    public function name(): string { return 'power'; }
    public function group(): string { return 'power'; }
    public function level(): string { return 'standard'; }
    public function mutates(): bool { return true; }
    public function properties(): array { return ['action' => $this->pEnum('action', ['start', 'stop', 'restart', 'kill'])]; }
    public function required(): array { return ['action']; }

    public function handle(array $args, ToolContext $ctx): string
    {
        $action = (string) ($args['action'] ?? '');
        if (! in_array($action, ['start', 'stop', 'restart', 'kill'], true)) {
            throw $this->fail($ctx, 'bad_action');
        }
        if ($action === 'kill' && ! $this->levelAtLeast($ctx, 'full')) {
            throw $this->fail($ctx, 'kill_needs_full');
        }
        $ctx->api->post($this->sv($ctx) . '/power', [], ['signal' => $action]);

        return $this->out($ctx, 'done', ['action' => $action]);
    }
}
