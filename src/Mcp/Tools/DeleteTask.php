<?php

namespace EmpireMcp\Mcp\Tools;

use EmpireMcp\Mcp\ToolContext;

class DeleteTask extends ScheduleTool
{
    public function name(): string { return 'delete_task'; }
    public function group(): string { return 'schedules'; }
    public function level(): string { return 'full'; }
    public function mutates(): bool { return true; }
    public function properties(): array { return ['schedule' => $this->pInt('schedule'), 'task' => $this->pInt('task')]; }
    public function required(): array { return ['schedule', 'task']; }

    public function handle(array $args, ToolContext $ctx): string
    {
        $ctx->ensureServerReady();
        $ctx->api->delete($this->schedulePath($ctx, $args) . '/tasks/' . $this->vInt($ctx, $args['task'] ?? null, 'task'));

        return $this->out($ctx, 'done');
    }
}
