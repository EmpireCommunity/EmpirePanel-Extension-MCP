<?php

namespace EmpireMcp\Mcp\Tools;

use EmpireMcp\Mcp\ToolContext;

class CreateFolder extends BaseTool
{
    public function name(): string { return 'create_folder'; }
    public function group(): string { return 'files'; }
    public function level(): string { return 'standard'; }
    public function properties(): array { return ['directory' => $this->pStr('directory'), 'name' => $this->pStr('name')]; }
    public function required(): array { return ['name']; }

    public function handle(array $args, ToolContext $ctx): string
    {
        $ctx->ensureServerReady();
        $dir = $this->vPath($ctx, $args['directory'] ?? null);
        $name = $this->vName($ctx, $args['name'] ?? null);
        $ctx->api->post($this->sv($ctx) . '/files/create-folder', [], ['root' => $dir, 'name' => $name]);

        return $this->out($ctx, 'done', ['path' => $this->joinPath($dir, $name)]);
    }
}
