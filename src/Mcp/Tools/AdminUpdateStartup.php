<?php

declare(strict_types=1);

namespace EmpireMcp\Mcp\Tools;

use EmpireMcp\Mcp\ToolContext;

/**
 * Application API: PATCH servers/{id}/startup. The endpoint requires startup, image, egg, skip_scripts and the
 * whole environment (every egg variable is validated), so the current values are read with include=variables
 * and only the requested ones change. The egg itself is never changed here.
 */
class AdminUpdateStartup extends AdminTool
{
    private const BUSY = ['installing', 'restoring_backup', 'transferring'];

    public function name(): string
    {
        return 'admin_update_startup';
    }

    public function mutates(): bool
    {
        return true;
    }

    public function properties(): array
    {
        return [
            'server' => $this->pServer(),
            'startup' => $this->pStr('startup'),
            'image' => $this->pStr('image'),
            'environment' => $this->pObj('environment'),
            'skip_scripts' => $this->pBool('skip_scripts'),
        ];
    }

    public function required(): array
    {
        return ['server'];
    }

    public function handle(array $args, ToolContext $ctx): string
    {
        $startup = $this->optText($ctx, $args, 'startup', 4096);
        $image = isset($args['image']) && $args['image'] !== '' ? $this->image($ctx, $args['image']) : null;
        $env = $this->environment($ctx, $args['environment'] ?? null);
        $skip = $this->optBool($args, 'skip_scripts');
        if ($startup === null && $image === null && $env === [] && $skip === null) {
            throw $this->err($ctx, 'nothing_to_change');
        }

        $s = $this->server($ctx, $args['server'] ?? null, 'variables');
        if (in_array((string) ($s['status'] ?? ''), self::BUSY, true)) {
            throw $this->err($ctx, 'server_busy', ['status' => $s['status']]);
        }

        $current = [];
        foreach ((array) ($s['relationships']['variables']['data'] ?? []) as $v) {
            $a = $v['attributes'] ?? [];
            if (isset($a['env_variable'])) {
                $current[(string) $a['env_variable']] = (string) (($a['server_value'] ?? null) ?? ($a['default_value'] ?? ''));
            }
        }
        foreach ($env as $k => $v) {
            if (! array_key_exists($k, $current)) {
                throw $this->err($ctx, 'unknown_variable', ['name' => $k, 'list' => implode(', ', array_keys($current)) ?: '-']);
            }
            $current[$k] = $v;
        }

        $cont = (array) ($s['container'] ?? []);
        $payload = [
            'startup' => $startup ?? (string) ($cont['startup_command'] ?? ''),
            'image' => $image ?? (string) ($cont['image'] ?? ''),
            'egg' => (int) ($s['egg'] ?? 0),
            'skip_scripts' => $skip ?? (bool) ($cont['skip_scripts'] ?? false),
            'environment' => $current,
        ];

        $u = $this->attrs($ctx->application()->request('PATCH', 'servers/'.(int) $s['id'].'/startup', [], $payload), $ctx);

        return $this->out($ctx, 'done', [
            'name' => $u['name'] ?? $s['name'] ?? '-',
            'image' => $u['container']['image'] ?? $payload['image'],
            'startup' => $u['container']['startup_command'] ?? $payload['startup'],
            'changed' => implode(', ', array_keys($env)) ?: '-',
        ]);
    }
}
