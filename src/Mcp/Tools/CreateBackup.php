<?php

namespace EmpireMcp\Mcp\Tools;

use EmpireMcp\Mcp\ToolContext;

class CreateBackup extends BaseTool
{
    public function name(): string { return 'create_backup'; }
    public function group(): string { return 'backups'; }
    public function level(): string { return 'standard'; }
    public function properties(): array
    {
        return ['name' => $this->pStr('name'), 'ignored' => $this->pStr('ignored'), 'locked' => $this->pBool('locked')];
    }

    public function handle(array $args, ToolContext $ctx): string
    {
        $ctx->ensureServerReady();
        $body = [];
        if (! empty($args['name'])) {
            $body['name'] = $this->vText($ctx, $args['name'], 191, 'name');
        }
        if (! empty($args['ignored'])) {
            $body['ignored'] = $this->vText($ctx, $args['ignored'], 5000, 'ignored', true);
        }
        if (($args['locked'] ?? null) === true) {
            $body['is_locked'] = true;
        }
        $r = $ctx->api->post($this->sv($ctx) . '/backups', [], $body ?: null);

        return $this->out($ctx, 'done', [
            'name' => $r['attributes']['name'] ?? $this->out($ctx, 'unnamed'),
            'uuid' => $r['attributes']['uuid'] ?? '-',
        ]);
    }
}
