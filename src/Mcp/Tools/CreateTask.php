<?php

namespace EmpireMcp\Mcp\Tools;

use EmpireMcp\Mcp\ToolContext;

class CreateTask extends ScheduleTool
{
    public function name(): string { return 'create_task'; }
    public function group(): string { return 'schedules'; }
    public function level(): string { return 'standard'; }
    public function mutates(): bool { return true; }
    public function properties(): array { return ['schedule' => $this->pInt('schedule')] + $this->taskProps(); }
    public function required(): array { return ['schedule', 'action', 'payload']; }

    public function handle(array $args, ToolContext $ctx): string
    {
        $ctx->ensureServerReady();
        $path = $this->schedulePath($ctx, $args) . '/tasks';
        $r = $ctx->api->post($path, [], $this->taskBody($args, $ctx));

        return $this->out($ctx, 'done', ['id' => $r['attributes']['id'] ?? '-']);
    }
}
