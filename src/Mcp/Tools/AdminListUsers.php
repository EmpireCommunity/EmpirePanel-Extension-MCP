<?php

declare(strict_types=1);

namespace EmpireMcp\Mcp\Tools;

use EmpireMcp\Mcp\ToolContext;

/** Application API: GET users. Only id, username, e-mail, name, admin and 2FA flags are shown (no secrets exist in the resource). */
class AdminListUsers extends AdminTool
{
    public function name(): string
    {
        return 'admin_list_users';
    }

    public function properties(): array
    {
        return ['email' => $this->pStr('email'), 'username' => $this->pStr('username'), 'page' => $this->pInt('page')];
    }

    public function handle(array $args, ToolContext $ctx): string
    {
        $r = $ctx->application()->get('users', [
            'filter[email]' => $this->optText($ctx, $args, 'email', 191),
            'filter[username]' => $this->optText($ctx, $args, 'username', 191),
            'per_page' => 50,
            'page' => $this->optInt($ctx, $args, 'page', 1, 100000) ?? 1,
            'sort' => 'id',
        ]);
        $lines = [];
        foreach ((array) ($r['data'] ?? []) as $item) {
            $u = $item['attributes'] ?? [];
            $line = $this->out($ctx, 'line', [
                'id' => $u['id'] ?? '-',
                'username' => $u['username'] ?? '-',
                'email' => $u['email'] ?? '-',
                'name' => trim(($u['first_name'] ?? '').' '.($u['last_name'] ?? '')) ?: '-',
            ]);
            if (! empty($u['root_admin'])) {
                $line .= ' — '.$this->out($ctx, 'admin');
            }
            if (! empty($u['2fa'])) {
                $line .= ' — 2FA';
            }
            $lines[] = $line;
        }

        return $lines === [] ? $this->out($ctx, 'none') : implode("\n", $lines)."\n".$this->pagination($ctx, $r);
    }
}
