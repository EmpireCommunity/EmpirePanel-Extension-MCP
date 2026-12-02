<?php

namespace EmpireMcp\Mcp\Tools;

use EmpireMcp\Mcp\ToolContext;

class RunSchedule extends ScheduleTool
{
    public function name(): string { return 'run_schedule'; }
    public function group(): string { return 'schedules'; }
    public function level(): string { return 'standard'; }
    public function mutates(): bool { return true; }
    public function properties(): array { return ['schedule' => $this->pInt('schedule')]; }
    public function required(): array { return ['schedule']; }

    public function handle(array $args, ToolContext $ctx): string
    {
        $ctx->ensureServerReady();
        $ctx->api->post($this->schedulePath($ctx, $args) . '/execute');

        return $this->out($ctx, 'done');
    }
}
