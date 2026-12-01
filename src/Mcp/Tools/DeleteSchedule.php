<?php

namespace EmpireMcp\Mcp\Tools;

use EmpireMcp\Mcp\ToolContext;

class DeleteSchedule extends ScheduleTool
{
    public function name(): string { return 'delete_schedule'; }
    public function group(): string { return 'schedules'; }
    public function level(): string { return 'full'; }
    public function mutates(): bool { return true; }
    public function properties(): array { return ['schedule' => $this->pInt('schedule')]; }
    public function required(): array { return ['schedule']; }

    public function handle(array $args, ToolContext $ctx): string
    {
        $ctx->ensureServerReady();
        $ctx->api->delete($this->schedulePath($ctx, $args));

        return $this->out($ctx, 'done');
    }
}
