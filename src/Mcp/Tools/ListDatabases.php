<?php

namespace EmpireMcp\Mcp\Tools;

use EmpireMcp\Mcp\ToolContext;

class ListDatabases extends BaseTool
{
    public function name(): string { return 'list_databases'; }
    public function group(): string { return 'databases'; }
    public function level(): string { return 'read'; }
    public function properties(): array { return ['show_password' => $this->pBool('show_password')]; }

    public function handle(array $args, ToolContext $ctx): string
    {
        $show = ($args['show_password'] ?? null) === true;
        if ($show && ! $this->levelAtLeast($ctx, 'standard')) {
            throw $this->fail($ctx, 'password_needs_standard');
        }
        $r = $ctx->api->get($this->sv($ctx) . '/databases', $show ? ['include' => 'password'] : []);
        $lines = [];
        foreach (($r['data'] ?? []) as $item) {
            $d = $item['attributes'] ?? [];
            $line = $this->out($ctx, 'line', [
                'name' => $d['name'] ?? '',
                'id' => $d['id'] ?? '',
                'host' => ($d['host']['address'] ?? '') . ':' . ($d['host']['port'] ?? ''),
                'user' => $d['username'] ?? '',
                'from' => $d['connections_from'] ?? '',
            ]);
            if (isset($d['relationships']['password']['attributes']['password'])) {
                $line .= ' — ' . $this->out($ctx, 'password', ['v' => $d['relationships']['password']['attributes']['password']]);
            }
            $lines[] = $line;
        }
        $text = $lines ? implode("\n", $lines) : $this->out($ctx, 'none');
        $note = trim((string) $this->limit($ctx, 'database_host_note', ''));

        return $note !== '' && $lines ? $text . "\n" . $note : $text;
    }
}
