<?php

namespace EmpireMcp\Mcp\Tools;

use EmpireMcp\Mcp\ToolContext;

/**
 * Hands the user a signed Wings upload link (Client API `GET servers/{id}/files/upload`, 15 minutes, needs
 * file.create) plus ready-to-run commands, so big files (modpacks, worlds) go from the user's PC straight to the node
 * instead of through the agent. The same idea as the MIT-licensed "MCP for AI Assistants" extension (izuna),
 * src/Tools/Files/UploadFileUrl.php and pandadevv "Panel MCP" `createUploadLink` (src/McpTools.php:1757); here the
 * link comes from the panel's own endpoint.
 */
class UploadFileUrl extends BaseTool
{
    public function name(): string { return 'upload_file_url'; }
    public function group(): string { return 'files'; }
    public function level(): string { return 'standard'; }
    public function properties(): array { return ['directory' => $this->pStr('directory')]; }

    public function handle(array $args, ToolContext $ctx): string
    {
        $ctx->ensureServerReady();
        $dir = $this->vPath($ctx, $args['directory'] ?? null);
        $r = $ctx->api->get($this->sv($ctx) . '/files/upload');
        $url = (string) ($r['attributes']['url'] ?? '');
        $parts = parse_url($url);
        if ($parts === false || ! in_array($parts['scheme'] ?? '', ['http', 'https'], true) || isset($parts['user']) || isset($parts['pass'])
            || ! isset($parts['host']) || preg_match('/[\x00-\x20"`$\\\\]/', $url) === 1) {
            throw $this->fail($ctx, 'upload_url');
        }
        $full = $url . (str_contains($url, '?') ? '&' : '?') . 'directory=' . rawurlencode($dir);

        return $this->out($ctx, 'link', [
            'dir' => $dir,
            'curl' => 'curl -sS -F "files=@/path/to/file.zip" "' . $full . '"',
            'powershell' => 'curl.exe -sS -F "files=@C:\\path\\to\\file.zip" "' . $full . '"',
        ]);
    }
}
