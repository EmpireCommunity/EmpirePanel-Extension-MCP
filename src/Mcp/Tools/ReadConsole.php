<?php

namespace EmpireMcp\Mcp\Tools;

use EmpireMcp\Mcp\ToolContext;
use EmpireMcp\Mcp\Tools\Lib\ConsoleDiff;
use EmpireMcp\Mcp\Tools\Lib\ConsoleWatch;
use EmpireMcp\Mcp\Tools\Lib\LibException;
use EmpireMcp\Mcp\Tools\Lib\Pattern;

/**
 * Reads the console through the panel's own Client API endpoint
 * GET /servers/{server}/logs (LogController -> ReadsServerLogs -> Daemon ServerClient::logs()).
 * The panel itself enforces the websocket.connect permission and the Wings ceiling of 100 lines,
 * so there is no need to touch the daemon client from the extension.
 *
 * `grep` / `ignore` filters follow the MIT-licensed "MCP for AI Assistants" extension (izuna),
 * src/Tools/Console/ReadConsole.php (filtering through ConsoleDiff::filter).
 */
class ReadConsole extends BaseTool
{
    private const MAX_LINES = 100;

    public function name(): string { return 'read_console'; }
    public function group(): string { return 'console'; }
    public function level(): string { return 'read'; }
    public function properties(): array
    {
        return ['lines' => $this->pInt('lines'), 'grep' => $this->pStr('grep'), 'ignore' => $this->pStr('ignore')];
    }

    public function handle(array $args, ToolContext $ctx): string
    {
        try {
            $grep = Pattern::optional($args['grep'] ?? null);
            $ignore = Pattern::optional($args['ignore'] ?? null);
        } catch (LibException $e) {
            throw $this->libError($ctx, $e);
        }
        $n = min(max((int) ($args['lines'] ?? 0) ?: self::MAX_LINES, 1), self::MAX_LINES);
        $lines = (new ConsoleWatch($ctx->api, $this->sv($ctx) . '/logs'))->lines($n);
        $lines = array_slice($lines, -$n);
        if ($lines === []) {
            return $this->out($ctx, 'empty');
        }
        if ($grep !== null || $ignore !== null) {
            $lines = ConsoleDiff::filter($lines, $grep, $ignore);
            if ($lines === []) {
                return $this->out($ctx, 'no_match');
            }
        }

        return $this->untrusted($ctx, implode("\n", $lines));
    }
}
