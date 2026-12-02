<?php

namespace EmpireMcp\Mcp\Tools;

use EmpireMcp\Mcp\ToolContext;

class UpdateSchedule extends ScheduleTool
{
    public function name(): string { return 'update_schedule'; }
    public function group(): string { return 'schedules'; }
    public function level(): string { return 'standard'; }
    public function mutates(): bool { return true; }
    public function properties(): array { return ['schedule' => $this->pInt('schedule')] + $this->scheduleProps(); }
    public function required(): array { return ['schedule', 'name']; }

    public function handle(array $args, ToolContext $ctx): string
    {
        $ctx->ensureServerReady();
        $path = $this->schedulePath($ctx, $args);
        $ctx->api->post($path, [], $this->scheduleBody($args, $ctx));

        return $this->out($ctx, 'done');
    }
}
