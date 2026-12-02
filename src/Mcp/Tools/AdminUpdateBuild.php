<?php

declare(strict_types=1);

namespace EmpireMcp\Mcp\Tools;

use EmpireMcp\Mcp\ToolContext;

/**
 * Application API: PATCH servers/{id}/build. The endpoint requires every limit once `limits` is present, so the
 * current values are read first and merged with the ones given (izuna UpdateServerBuild.php:75-110 does the same
 * for the feature limits, MIT).
 */
class AdminUpdateBuild extends AdminTool
{
    private const BUSY = ['installing', 'restoring_backup', 'transferring'];

    public function name(): string
    {
        return 'admin_update_build';
    }

    public function mutates(): bool
    {
        return true;
    }

    public function properties(): array
    {
        return [
            'server' => $this->pServer(),
            'memory' => $this->pInt('memory'),
            'swap' => $this->pInt('swap'),
            'disk' => $this->pInt('disk'),
            'cpu' => $this->pInt('cpu'),
            'io' => $this->pInt('io'),
            'threads' => $this->pStr('threads'),
            'oom_disabled' => $this->pBool('oom_disabled'),
            'databases' => $this->pInt('databases'),
            'backups' => $this->pInt('backups'),
            'allocations' => $this->pInt('allocations'),
        ];
    }

    public function required(): array
    {
        return ['server'];
    }

    public function handle(array $args, ToolContext $ctx): string
    {
        $new = [
            'memory' => $this->optInt($ctx, $args, 'memory', 0, 2147483647),
            'swap' => $this->optSigned($ctx, $args, 'swap', -1, 2147483647),
            'disk' => $this->optInt($ctx, $args, 'disk', 0, 2147483647),
            'cpu' => $this->optInt($ctx, $args, 'cpu', 0, 100000),
            'io' => $this->optInt($ctx, $args, 'io', 10, 1000),
        ];
        $feat = [
            'databases' => $this->optInt($ctx, $args, 'databases', 0, 100000),
            'backups' => $this->optInt($ctx, $args, 'backups', 0, 100000),
            'allocations' => $this->optInt($ctx, $args, 'allocations', 0, 100000),
        ];
        $hasThreads = array_key_exists('threads', $args);
        $threads = $this->optText($ctx, $args, 'threads', 191);
        if ($threads !== null && preg_match('/^[0-9\-,]+$/', $threads) !== 1) {
            throw $this->err($ctx, 'threads');
        }
        $oom = $this->optBool($args, 'oom_disabled');
        if (array_filter($new, fn ($v) => $v !== null) === [] && array_filter($feat, fn ($v) => $v !== null) === [] && ! $hasThreads && $oom === null) {
            throw $this->err($ctx, 'nothing_to_change');
        }

        $s = $this->server($ctx, $args['server'] ?? null);
        if (in_array((string) ($s['status'] ?? ''), self::BUSY, true)) {
            throw $this->err($ctx, 'server_busy', ['status' => $s['status']]);
        }
        $cur = (array) ($s['limits'] ?? []);
        $curFeat = (array) ($s['feature_limits'] ?? []);

        $limits = [];
        foreach (['memory', 'swap', 'disk', 'io', 'cpu'] as $k) {
            $limits[$k] = $new[$k] ?? (int) ($cur[$k] ?? 0);
        }
        $limits['threads'] = $hasThreads ? $threads : ($cur['threads'] ?? null);
        $payload = ['limits' => $limits, 'feature_limits' => [
            'databases' => $feat['databases'] ?? ($curFeat['databases'] ?? null),
            'allocations' => $feat['allocations'] ?? ($curFeat['allocations'] ?? null),
            'backups' => $feat['backups'] ?? ($curFeat['backups'] ?? null),
        ]];
        if ($oom !== null) {
            $payload['oom_disabled'] = $oom;
        }

        $u = $this->attrs($ctx->application()->request('PATCH', 'servers/'.(int) $s['id'].'/build', [], $payload), $ctx);
        $l = $u['limits'] ?? $limits;
        $unl = $this->out($ctx, 'unlimited');

        return $this->out($ctx, 'done', [
            'name' => $u['name'] ?? $s['name'] ?? '-',
            'ram' => $this->lim($l['memory'] ?? 0, $unl),
            'swap' => ((int) ($l['swap'] ?? 0)) === -1 ? $unl : (string) (int) ($l['swap'] ?? 0),
            'disk' => $this->lim($l['disk'] ?? 0, $unl),
            'cpu' => $this->lim($l['cpu'] ?? 0, $unl),
            'io' => $l['io'] ?? '-',
        ]);
    }
}
