<?php

namespace EmpireMcp\Mcp\Tools;

use EmpireMcp\Mcp\ToolContext;

class SetDockerImage extends BaseTool
{
    public function name(): string { return 'set_docker_image'; }
    public function group(): string { return 'startup'; }
    public function level(): string { return 'standard'; }
    public function mutates(): bool { return true; }
    public function properties(): array { return ['image' => $this->pStr('image')]; }
    public function required(): array { return ['image']; }

    public function handle(array $args, ToolContext $ctx): string
    {
        $ctx->ensureServerReady();
        $img = trim($this->vText($ctx, $args['image'] ?? '', 255, 'image'));
        if (! preg_match('/^[a-z0-9.\-_\/:@]+$/i', $img)) {
            throw $this->fail($ctx, 'image');
        }
        $ctx->api->put($this->sv($ctx) . '/settings/docker-image', [], ['docker_image' => $img]);

        return $this->out($ctx, 'done', ['image' => $img]);
    }
}
