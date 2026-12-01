<?php

namespace EmpireMcp\Mcp\Tools;

use EmpireMcp\Mcp\ToolContext;

/**
 * Reads the console through the panel's own Client API endpoint
 * GET /servers/{server}/logs (LogController -> ReadsServerLogs -> Daemon ServerClient::logs()).
 * The panel itself enforces the websocket.connect permission and the Wings ceiling of 100 lines,
 * so there is no need to touch the daemon client from the extension.
 */
class ReadConsole extends BaseTool
{
    private const MAX_LINES = 100;

    public function name(): string { return 'read_console'; }
    public function group(): string { return 'console'; }
    public function level(): string { return 'read'; }
    public function properties(): array { return ['lines' => $this->pInt('lines')]; }

    public function handle(array $args, ToolContext $ctx): string
    {
        $n = min(max((int) ($args['lines'] ?? 0) ?: 100, 1), self::MAX_LINES);
        $r = $ctx->api->get($this->sv($ctx) . '/logs', ['lines' => $n]);
        $lines = array_map('strval', $r['attributes']['lines'] ?? []);
        $text = implode("\n", $lines);
        // Strip ANSI escape sequences (colors, cursor movement).
        $text = preg_replace('/\x1b\[[0-9;?]*[A-Za-z]/', '', $text) ?? $text;
        $text = implode("\n", array_slice(explode("\n", $text), -$n));

        return trim($text) !== '' ? $this->untrusted($ctx, $text) : $this->out($ctx, 'empty');
    }
}
