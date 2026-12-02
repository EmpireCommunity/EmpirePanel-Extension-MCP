<?php

namespace EmpireMcp\Mcp\Tools;

use EmpireMcp\Mcp\ToolContext;

class ServerActivity extends BaseTool
{
    public function name(): string { return 'server_activity'; }
    public function group(): string { return 'servers'; }
    public function level(): string { return 'read'; }
    public function properties(): array { return ['count' => $this->pInt('count')]; }

    public function handle(array $args, ToolContext $ctx): string
    {
        $n = min(max((int) ($args['count'] ?? 0) ?: 25, 1), 100);
        $r = $ctx->api->get($this->sv($ctx) . '/activity', ['per_page' => $n, 'include' => 'actor', 'sort' => '-timestamp']);
        $lines = [];
        foreach (($r['data'] ?? []) as $item) {
            $x = $item['attributes'] ?? [];
            $actor = $x['relationships']['actor']['attributes']['username']
                ?? (! empty($x['is_api']) ? $this->out($ctx, 'api') : $this->out($ctx, 'system'));
            $line = '• ' . $this->date($x['timestamp'] ?? null) . ' — ' . ($x['event'] ?? '-') . ' — ' . $actor;
            if (! empty($x['properties'])) {
                $line .= ' — ' . mb_substr($this->json($x['properties']), 0, 200);
            }
            $lines[] = $line;
        }

        // Properties can carry text typed by players (file names, commands): treat as untrusted.
        return $lines ? $this->untrusted($ctx, implode("\n", $lines)) : $this->out($ctx, 'none');
    }
}
