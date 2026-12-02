<?php

declare(strict_types=1);

namespace EmpireMcp\Mcp\Tools;

use EmpireMcp\Mcp\ToolContext;

/**
 * Application API: DELETE servers/{id} (or servers/{id}/force). Destructive: besides `confirm` the caller must pass
 * `server_name` exactly equal to the server's current name (idea from izuna DeleteServer.php:51-54, MIT), and the
 * panel's `force` route is used only when `force` is true.
 */
class AdminDeleteServer extends AdminTool
{
    public function name(): string
    {
        return 'admin_delete_server';
    }

    public function mutates(): bool
    {
        return true;
    }

    public function properties(): array
    {
        return ['server' => $this->pServer(), 'server_name' => $this->pStr('server_name'), 'force' => $this->pBool('force')];
    }

    public function required(): array
    {
        return ['server', 'server_name'];
    }

    public function handle(array $args, ToolContext $ctx): string
    {
        $given = $args['server_name'] ?? null;
        if (! is_string($given) || $given === '') {
            throw $this->err($ctx, 'required', ['what' => $this->label($ctx, 'server_name')]);
        }
        $s = $this->server($ctx, $args['server'] ?? null);
        $name = (string) ($s['name'] ?? '');
        if ($given !== $name) {
            throw $this->err($ctx, 'name_mismatch', ['id' => $s['identifier'] ?? $s['id'] ?? '-', 'name' => $name]);
        }
        $force = $this->optBool($args, 'force') === true;

        $ctx->application()->delete('servers/'.(int) $s['id'].($force ? '/force' : ''));

        return $this->out($ctx, $force ? 'done_force' : 'done', ['name' => $name, 'id' => $s['id']]);
    }
}
