<?php

namespace EmpireMcp\Mcp\Tools;

use EmpireMcp\Mcp\ToolContext;

class CreateSchedule extends ScheduleTool
{
    public function name(): string { return 'create_schedule'; }
    public function group(): string { return 'schedules'; }
    public function level(): string { return 'standard'; }
    public function mutates(): bool { return true; }
    public function properties(): array { return $this->scheduleProps(); }
    public function required(): array { return ['name']; }

    public function handle(array $args, ToolContext $ctx): string
    {
        $ctx->ensureServerReady();
        $r = $ctx->api->post($this->sv($ctx) . '/schedules', [], $this->scheduleBody($args, $ctx));

        return $this->out($ctx, 'done', ['id' => $r['attributes']['id'] ?? '-']);
    }
}
