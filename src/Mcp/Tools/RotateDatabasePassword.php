<?php

namespace EmpireMcp\Mcp\Tools;

use EmpireMcp\Mcp\ToolContext;

class RotateDatabasePassword extends BaseTool
{
    public function name(): string { return 'rotate_database_password'; }
    public function group(): string { return 'databases'; }
    public function level(): string { return 'standard'; }
    public function mutates(): bool { return true; }
    public function properties(): array { return ['database' => $this->pStr('database')]; }
    public function required(): array { return ['database']; }

    public function handle(array $args, ToolContext $ctx): string
    {
        $ctx->ensureServerReady();
        $db = trim((string) ($args['database'] ?? ''));
        if (! preg_match('/^[A-Za-z0-9]{1,64}$/', $db)) {
            throw $this->fail($ctx, 'db_id');
        }
        $r = $ctx->api->post($this->sv($ctx) . '/databases/' . rawurlencode($db) . '/rotate-password');

        return $this->out($ctx, 'done', [
            'password' => $r['attributes']['relationships']['password']['attributes']['password'] ?? $this->out($ctx, 'see_list'),
        ]) . "\n" . $this->out($ctx, 'warning');
    }
}
