<?php

namespace EmpireMcp\Mcp\Tools;

use EmpireMcp\Mcp\ToolContext;

abstract class UserTool extends BaseTool
{
    /** @return list<string> */
    protected function vPermissions(ToolContext $ctx, $v): array
    {
        $l = is_array($v) ? array_values($v) : [];
        if (! $l || count($l) > 100) {
            throw $this->fail($ctx, 'permissions');
        }
        foreach ($l as $p) {
            if (! preg_match('/^[a-z]+\.[a-z\-]+$/', (string) $p)) {
                throw $this->fail($ctx, 'permissions');
            }
        }

        return array_map('strval', $l);
    }
}
