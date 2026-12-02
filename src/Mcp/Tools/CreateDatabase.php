<?php

namespace EmpireMcp\Mcp\Tools;

use EmpireMcp\Mcp\ToolContext;

class CreateDatabase extends BaseTool
{
    public function name(): string { return 'create_database'; }
    public function group(): string { return 'databases'; }
    public function level(): string { return 'standard'; }
    public function mutates(): bool { return true; }
    public function properties(): array { return ['name' => $this->pStr('name'), 'remote' => $this->pStr('remote')]; }
    public function required(): array { return ['name']; }

    public function handle(array $args, ToolContext $ctx): string
    {
        $ctx->ensureServerReady();
        $name = trim((string) ($args['name'] ?? ''));
        if (! preg_match('/^[A-Za-z0-9_\-.]{1,48}$/', $name)) {
            throw $this->fail($ctx, 'db_name');
        }
        $remote = trim((string) ($args['remote'] ?? '%')) ?: '%';
        if (! preg_match('/^[A-Za-z0-9.%:\-]{1,45}$/', $remote)) {
            throw $this->fail($ctx, 'db_remote');
        }
        $r = $ctx->api->post($this->sv($ctx) . '/databases', [], ['database' => $name, 'remote' => $remote]);
        $d = $r['attributes'] ?? [];
        $text = $this->out($ctx, 'done', [
            'name' => $d['name'] ?? '',
            'host' => ($d['host']['address'] ?? '') . ':' . ($d['host']['port'] ?? ''),
            'user' => $d['username'] ?? '',
            'password' => $d['relationships']['password']['attributes']['password'] ?? $this->out($ctx, 'see_list'),
        ]);
        $text .= "\n" . $this->out($ctx, 'warning');
        $note = trim((string) $this->limit($ctx, 'database_host_note', ''));

        return $note !== '' ? $text . "\n" . $note : $text;
    }
}
