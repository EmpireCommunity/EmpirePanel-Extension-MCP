<?php

namespace EmpireMcp\Mcp\Tools;

use EmpireMcp\Mcp\ToolContext;

class RenameServer extends BaseTool
{
    public function name(): string { return 'rename_server'; }
    public function group(): string { return 'servers'; }
    public function level(): string { return 'standard'; }
    public function mutates(): bool { return true; }
    public function properties(): array { return ['name' => $this->pStr('name'), 'description' => $this->pStr('description')]; }
    public function required(): array { return ['name']; }

    public function handle(array $args, ToolContext $ctx): string
    {
        $ctx->ensureServerReady();
        $body = ['name' => trim($this->vText($ctx, $args['name'] ?? '', 191, 'name'))];
        if ($body['name'] === '') {
            throw $this->fail($ctx, 'empty', ['what' => $this->label($ctx, 'name')]);
        }
        if (array_key_exists('description', $args)) {
            $body['description'] = $this->vText($ctx, $args['description'], 500, 'description', true);
        }
        $ctx->api->post($this->sv($ctx) . '/settings/rename', [], $body);

        return $this->out($ctx, 'done', ['name' => $body['name']]);
    }
}
