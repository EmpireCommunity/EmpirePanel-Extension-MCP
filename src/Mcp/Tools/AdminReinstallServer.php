<?php

declare(strict_types=1);

namespace EmpireMcp\Mcp\Tools;

use EmpireMcp\Mcp\ToolContext;

/** Application API: POST servers/{id}/reinstall. */
class AdminReinstallServer extends AdminTool
{
    public function name(): string
    {
        return 'admin_reinstall_server';
    }

    public function mutates(): bool
    {
        return true;
    }

    public function properties(): array
    {
        return ['server' => $this->pServer()];
    }

    public function required(): array
    {
        return ['server'];
    }

    public function handle(array $args, ToolContext $ctx): string
    {
        $s = $this->server($ctx, $args['server'] ?? null);
        $status = (string) ($s['status'] ?? '');
        $name = (string) ($s['name'] ?? '-');
        if (in_array($status, ['installing', 'restoring_backup', 'transferring', 'suspended'], true)) {
            throw $this->err($ctx, 'server_busy', ['status' => $status]);
        }
        $ctx->application()->post('servers/'.(int) $s['id'].'/reinstall');

        return $this->out($ctx, 'done', ['name' => $name, 'id' => $s['id']]);
    }
}
