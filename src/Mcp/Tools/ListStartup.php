<?php

namespace EmpireMcp\Mcp\Tools;

use EmpireMcp\Mcp\ToolContext;

class ListStartup extends BaseTool
{
    public function name(): string { return 'list_startup'; }
    public function group(): string { return 'startup'; }
    public function level(): string { return 'read'; }
    public function properties(): array { return []; }

    public function handle(array $args, ToolContext $ctx): string
    {
        $r = $ctx->api->get($this->sv($ctx) . '/startup');
        $vars = [];
        foreach (($r['data'] ?? []) as $item) {
            $v = $item['attributes'] ?? [];
            $vars[] = '• ' . ($v['env_variable'] ?? '') . ' = ' . ($v['server_value'] ?? '')
                . (empty($v['is_editable']) ? ' ' . $this->out($ctx, 'not_editable') : '')
                . ' — ' . ($v['name'] ?? '')
                . (! empty($v['rules']) ? ' [' . $v['rules'] . ']' : '');
        }
        $images = [];
        foreach (($r['meta']['docker_images'] ?? []) as $name => $img) {
            $images[] = $name . ': ' . $img;
        }

        return implode("\n", [
            $vars ? implode("\n", $vars) : $this->out($ctx, 'no_variables'),
            '',
            $this->out($ctx, 'command', ['v' => $this->orDash($r['meta']['startup_command'] ?? null)]),
            $this->out($ctx, 'images', ['v' => $images ? implode("\n", $images) : '-']),
        ]);
    }
}
