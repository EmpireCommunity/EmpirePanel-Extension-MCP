<?php

namespace EmpireMcp\Mcp\Tools;

use EmpireMcp\Mcp\ToolContext;

class DeleteDatabase extends BaseTool
{
    public function name(): string { return 'delete_database'; }
    public function group(): string { return 'databases'; }
    public function level(): string { return 'full'; }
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
        $ctx->api->delete($this->sv($ctx) . '/databases/' . rawurlencode($db));

        return $this->out($ctx, 'done');
    }
}
