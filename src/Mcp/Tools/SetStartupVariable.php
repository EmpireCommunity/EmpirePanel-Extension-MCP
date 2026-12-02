<?php

namespace EmpireMcp\Mcp\Tools;

use EmpireMcp\Mcp\ToolContext;

class SetStartupVariable extends BaseTool
{
    public function name(): string { return 'set_startup_variable'; }
    public function group(): string { return 'startup'; }
    public function level(): string { return 'standard'; }
    public function mutates(): bool { return true; }
    public function properties(): array { return ['variable' => $this->pStr('variable'), 'value' => $this->pStr('value')]; }
    public function required(): array { return ['variable', 'value']; }

    public function handle(array $args, ToolContext $ctx): string
    {
        $ctx->ensureServerReady();
        $key = strtoupper(trim((string) ($args['variable'] ?? '')));
        if (! preg_match('/^[A-Z0-9_]{1,64}$/', $key)) {
            throw $this->fail($ctx, 'variable');
        }
        $value = $this->vText($ctx, $args['value'] ?? '', 500, 'value');
        $r = $ctx->api->put($this->sv($ctx) . '/startup/variable', [], ['key' => $key, 'value' => $value]);

        return $this->out($ctx, 'done', ['key' => $key, 'value' => $r['attributes']['server_value'] ?? $value]);
    }
}
