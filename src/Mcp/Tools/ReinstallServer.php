<?php

namespace EmpireMcp\Mcp\Tools;

use EmpireMcp\Mcp\ToolContext;

class ReinstallServer extends BaseTool
{
    public function name(): string { return 'reinstall_server'; }
    public function group(): string { return 'reinstall'; }
    public function level(): string { return 'full'; }
    public function mutates(): bool { return true; }
    public function properties(): array { return []; }

    public function handle(array $args, ToolContext $ctx): string
    {
        $ctx->api->post($this->sv($ctx) . '/settings/reinstall');

        return $this->out($ctx, 'done');
    }
}
