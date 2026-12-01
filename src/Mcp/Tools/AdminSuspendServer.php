<?php

declare(strict_types=1);

namespace EmpireMcp\Mcp\Tools;

use EmpireMcp\Mcp\ToolContext;

/** Application API: POST servers/{id}/suspend. */
class AdminSuspendServer extends AdminTool
{
    public function name(): string
    {
        return 'admin_suspend_server';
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
        if (in_array($status, ['transferring'], true)) {
            throw $this->err($ctx, 'server_busy', ['status' => $status]);
        }
        if ($status === 'suspended') {
            return $this->out($ctx, 'already', ['name' => $name]);
        }
        $ctx->application()->post('servers/'.(int) $s['id'].'/suspend');

        return $this->out($ctx, 'done', ['name' => $name, 'id' => $s['id']]);
    }
}
