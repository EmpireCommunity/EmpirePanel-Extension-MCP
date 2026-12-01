<?php

namespace EmpireMcp\Mcp\Tools;

use EmpireMcp\Mcp\ToolContext;
use EmpireMcp\Mcp\ToolException;
use EmpireMcp\Mcp\Tools\Lib\ConsoleWatch;
use EmpireMcp\Mcp\Tools\Lib\LibException;
use EmpireMcp\Mcp\Tools\Lib\Pattern;
use EmpireMcp\Mcp\Tools\Lib\Poll;

/**
 * Polls the console tail (`servers/{id}/logs`) until a new line matches a regular expression, or the timeout passes.
 * "New" means printed after the call started, unless include_existing is set.
 *
 * Based on the MIT-licensed "MCP for AI Assistants" extension (izuna): src/Tools/Console/SendCommand.php (poll loop,
 * `until`) and src/Support/ConsoleDiff.php; one wait per user at a time as in the MIT-licensed pandadevv "Panel MCP"
 * (src/McpTools.php, waitForConsole).
 */
class WaitForConsole extends BaseTool
{
    private const DEFAULT_TIMEOUT = 30;

    public function name(): string { return 'wait_for_console'; }
    public function group(): string { return 'console'; }
    public function level(): string { return 'read'; }
    public function properties(): array
    {
        return [
            'pattern' => $this->pStr('pattern'),
            'timeout_seconds' => $this->pInt('timeout_seconds'),
            'ignore' => $this->pStr('ignore'),
            'include_existing' => $this->pBool('include_existing'),
        ];
    }
    public function required(): array { return ['pattern']; }

    public function handle(array $args, ToolContext $ctx): string
    {
        try {
            $until = Pattern::compile((string) ($args['pattern'] ?? ''));
            $ignore = Pattern::optional($args['ignore'] ?? null);
        } catch (LibException $e) {
            throw $this->libError($ctx, $e);
        }
        $timeout = Poll::timeout($ctx, $args['timeout_seconds'] ?? null, self::DEFAULT_TIMEOUT);
        $watch = new ConsoleWatch($ctx->api, $this->sv($ctx) . '/logs');

        $r = Poll::exclusive($ctx, $timeout, function () use ($watch, $until, $ignore, $timeout, $args): array {
            if (($args['include_existing'] ?? null) !== true) {
                $watch->prime();
            }

            return Poll::forLine($watch, $until, $ignore, $timeout);
        });

        $tail = array_slice($r['lines'], -30);
        $body = $tail === [] ? '' : "\n" . $this->untrusted($ctx, implode("\n", $tail));
        $incomplete = $r['complete'] ? '' : ' ' . $this->out($ctx, 'incomplete');

        if ($r['matched'] !== null) {
            return $this->out($ctx, 'matched', ['s' => $r['waited']]) . $incomplete . "\n" . $this->untrusted($ctx, mb_substr($r['matched'], 0, 500)) . ($tail === [] ? '' : "\n" . $this->out($ctx, 'since') . $body);
        }

        return $this->out($ctx, 'timeout', ['s' => $timeout, 'state' => $this->state($ctx)]) . $incomplete . ($tail === [] ? '' : "\n" . $this->out($ctx, 'since') . $body);
    }

    private function state(ToolContext $ctx): string
    {
        try {
            return (string) (($ctx->api->get($this->sv($ctx) . '/resources')['attributes']['current_state'] ?? null) ?: '-');
        } catch (ToolException) {
            return '-';
        }
    }
}
