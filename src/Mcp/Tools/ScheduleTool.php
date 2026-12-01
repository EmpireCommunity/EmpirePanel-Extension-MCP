<?php

namespace EmpireMcp\Mcp\Tools;

use EmpireMcp\Mcp\ToolContext;

/** Shared schedule/task helpers (cron body, task body, schedule property set). */
abstract class ScheduleTool extends BaseTool
{
    protected function scheduleProps(): array
    {
        return [
            'name' => $this->pStr('name'),
            'minute' => $this->pStr('minute'),
            'hour' => $this->pStr('hour'),
            'day_of_month' => $this->pStr('day_of_month'),
            'month' => $this->pStr('month'),
            'day_of_week' => $this->pStr('day_of_week'),
            'active' => $this->pBool('active'),
            'only_when_online' => $this->pBool('only_when_online'),
        ];
    }

    protected function scheduleBody(array $a, ToolContext $ctx): array
    {
        $name = trim($this->vText($ctx, $a['name'] ?? '', 191, 'name'));

        return [
            'name' => $name !== '' ? $name : $this->tr($ctx, 'common.default_schedule_name'),
            'minute' => $this->vCron($ctx, $a['minute'] ?? null, 'minute'),
            'hour' => $this->vCron($ctx, $a['hour'] ?? null, 'hour'),
            'day_of_month' => $this->vCron($ctx, $a['day_of_month'] ?? null, 'day_of_month'),
            'month' => $this->vCron($ctx, $a['month'] ?? null, 'month'),
            'day_of_week' => $this->vCron($ctx, $a['day_of_week'] ?? null, 'day_of_week'),
            'is_active' => ($a['active'] ?? null) !== false,
            'only_when_online' => ($a['only_when_online'] ?? null) === true,
        ];
    }

    protected function taskProps(): array
    {
        return [
            'action' => $this->pEnum('action', ['command', 'power', 'backup']),
            'payload' => $this->pStr('payload'),
            'time_offset' => $this->pInt('time_offset'),
            'continue_on_failure' => $this->pBool('continue_on_failure'),
        ];
    }

    protected function taskBody(array $a, ToolContext $ctx): array
    {
        $action = (string) ($a['action'] ?? '');
        if (! in_array($action, ['command', 'power', 'backup'], true)) {
            throw $this->fail($ctx, 'task_action');
        }
        $payload = $this->vText($ctx, $a['payload'] ?? '', 1000, 'payload');
        if ($action === 'power' && ! in_array($payload, ['start', 'stop', 'restart', 'kill'], true)) {
            throw $this->fail($ctx, 'task_power');
        }
        $offset = array_key_exists('time_offset', $a) ? $this->vInt($ctx, $a['time_offset'], 'time_offset') : 0;
        if ($offset > 900) {
            throw $this->fail($ctx, 'task_offset');
        }

        return ['action' => $action, 'payload' => $payload, 'time_offset' => $offset, 'continue_on_failure' => ($a['continue_on_failure'] ?? null) === true];
    }

    protected function schedulePath(ToolContext $ctx, array $a): string
    {
        return $this->sv($ctx) . '/schedules/' . $this->vInt($ctx, $a['schedule'] ?? null, 'schedule');
    }
}
