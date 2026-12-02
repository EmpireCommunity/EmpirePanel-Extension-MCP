<?php

namespace EmpireMcp\Mcp\Tools;

use EmpireMcp\Mcp\ToolContext;

class ListPermissions extends BaseTool
{
    public function name(): string { return 'list_permissions'; }
    public function group(): string { return 'users'; }
    public function level(): string { return 'read'; }
    public function usesServer(): bool { return false; }
    public function properties(): array { return []; }

    public function handle(array $args, ToolContext $ctx): string
    {
        $groups = $ctx->api->get('permissions')['attributes']['permissions'] ?? [];
        $lines = [];
        foreach ($groups as $group => $v) {
            $lines[] = $group . ': ' . implode(', ', array_map(fn ($k) => $group . '.' . $k, array_keys($v['keys'] ?? [])));
        }

        return implode("\n", $lines);
    }
}
