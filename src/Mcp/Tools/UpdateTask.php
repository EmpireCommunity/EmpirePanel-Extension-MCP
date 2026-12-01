<?php

namespace EmpireMcp\Mcp\Tools;

use EmpireMcp\Mcp\ToolContext;

class UpdateTask extends ScheduleTool
{
    public function name(): string { return 'update_task'; }
    public function group(): string { return 'schedules'; }
    public function level(): string { return 'standard'; }
    public function mutates(): bool { return true; }
    public function properties(): array { return ['schedule' => $this->pInt('schedule'), 'task' => $this->pInt('task')] + $this->taskProps(); }
    public function required(): array { return ['schedule', 'task', 'action', 'payload']; }

    public function handle(array $args, ToolContext $ctx): string
    {
        $ctx->ensureServerReady();
        $path = $this->schedulePath($ctx, $args) . '/tasks/' . $this->vInt($ctx, $args['task'] ?? null, 'task');
        $ctx->api->post($path, [], $this->taskBody($args, $ctx));

        return $this->out($ctx, 'done');
    }
}
