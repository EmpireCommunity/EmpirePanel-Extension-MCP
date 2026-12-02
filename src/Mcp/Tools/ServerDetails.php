<?php

namespace EmpireMcp\Mcp\Tools;

use EmpireMcp\Mcp\ToolContext;

class ServerDetails extends BaseTool
{
    public function name(): string { return 'server_details'; }
    public function group(): string { return 'servers'; }
    public function level(): string { return 'read'; }
    public function properties(): array { return []; }

    public function handle(array $args, ToolContext $ctx): string
    {
        $r = $ctx->api->get($this->sv($ctx));
        $s = $r['attributes'] ?? [];
        $account = $ctx->api->get('account')['attributes'] ?? [];
        $perms = $r['meta']['user_permissions'] ?? [];
        $lim = $s['limits'] ?? [];
        $fl = $s['feature_limits'] ?? [];

        // SFTP host: admin override (host or host:port), otherwise what the panel reports.
        $host = trim((string) $this->limit($ctx, 'sftp_host', ''));
        $port = $s['sftp_details']['port'] ?? 2022;
        if ($host === '') {
            $host = (string) ($s['sftp_details']['ip'] ?? '');
        } elseif (preg_match('/^(.+):(\d{1,5})$/', $host, $m)) {
            [$host, $port] = [$m[1], (int) $m[2]];
        }

        $status = ! empty($s['status']) ? ' — ' . $s['status'] : '';
        $suspended = ! empty($s['is_suspended']) ? ' — ' . $this->out($ctx, 'suspended') : '';
        // A non-owner holding "*" is not a subuser (subusers have an explicit list): it is administrator access.
        $role = $this->out($ctx, ! empty($s['server_owner']) ? 'role_owner' : (in_array('*', $perms, true) ? 'role_admin' : 'role_subuser'));

        return implode("\n", [
            $this->out($ctx, 'name', ['v' => $s['name'] ?? '-']),
            $this->out($ctx, 'description', ['v' => $this->orDash($s['description'] ?? null)]),
            $this->out($ctx, 'id', ['id' => $s['identifier'] ?? '-', 'uuid' => $s['uuid'] ?? '-']),
            $this->out($ctx, 'node', ['v' => $s['node'] ?? '-']),
            $this->out($ctx, 'limits', ['ram' => $lim['memory'] ?? 0, 'swap' => $lim['swap'] ?? 0, 'disk' => $lim['disk'] ?? 0, 'cpu' => $lim['cpu'] ?? 0]),
            $this->out($ctx, 'max', ['databases' => $fl['databases'] ?? 0, 'backups' => $fl['backups'] ?? 0, 'allocations' => $fl['allocations'] ?? 0]),
            $this->out($ctx, 'sftp', [
                'host' => $host,
                'port' => $port,
                'user' => ($account['username'] ?? $this->out($ctx, 'your_login')) . '.' . ($s['identifier'] ?? ''),
            ]),
            $this->out($ctx, 'role', ['role' => $role, 'extra' => $suspended . $status]),
            $this->out($ctx, 'permissions', ['v' => in_array('*', $perms, true) ? $this->out($ctx, 'all') : (implode(', ', $perms) ?: '-')]),
        ]);
    }
}
