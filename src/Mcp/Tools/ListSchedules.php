<?php

namespace EmpireMcp\Mcp\Tools;

use EmpireMcp\Mcp\ToolContext;

class ListSchedules extends ScheduleTool
{
    public function name(): string { return 'list_schedules'; }
    public function group(): string { return 'schedules'; }
    public function level(): string { return 'read'; }
    public function properties(): array { return []; }

    public function handle(array $args, ToolContext $ctx): string
    {
        $r = $ctx->api->get($this->sv($ctx) . '/schedules');
        $out = [];
        foreach (($r['data'] ?? []) as $item) {
            $s = $item['attributes'] ?? [];
            $c = $s['cron'] ?? [];
            $lines = [$this->out($ctx, 'line', [
                'name' => $s['name'] ?? '',
                'id' => $s['id'] ?? '',
                'cron' => implode(' ', [$c['minute'] ?? '*', $c['hour'] ?? '*', $c['day_of_month'] ?? '*', $c['month'] ?? '*', $c['day_of_week'] ?? '*']),
                'state' => $this->out($ctx, ! empty($s['is_active']) ? 'active' : 'inactive') . (! empty($s['only_when_online']) ? $this->out($ctx, 'only_online') : ''),
                'next' => $this->date($s['next_run_at'] ?? null),
            ])];
            foreach (($s['relationships']['tasks']['data'] ?? []) as $ti) {
                $t = $ti['attributes'] ?? [];
                $lines[] = $this->out($ctx, 'task', [
                    'id' => $t['id'] ?? '',
                    'action' => $t['action'] ?? '',
                    'payload' => $t['payload'] ?? '',
                    'offset' => $t['time_offset'] ?? 0,
                ]) . (! empty($t['continue_on_failure']) ? ' ' . $this->out($ctx, 'continues') : '');
            }
            $out[] = implode("\n", $lines);
        }

        return $out ? $this->untrusted($ctx, implode("\n", $out)) : $this->out($ctx, 'none');
    }
}
