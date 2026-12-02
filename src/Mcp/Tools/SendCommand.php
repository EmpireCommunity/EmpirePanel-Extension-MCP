<?php

namespace EmpireMcp\Mcp\Tools;

use EmpireMcp\Mcp\ToolContext;
use EmpireMcp\Mcp\Tools\Lib\ConsoleWatch;
use EmpireMcp\Mcp\Tools\Lib\LibException;
use EmpireMcp\Mcp\Tools\Lib\Pattern;
use EmpireMcp\Mcp\Tools\Lib\Poll;

/**
 * `wait_for` follows the MIT-licensed "MCP for AI Assistants" extension (izuna), src/Tools/Console/SendCommand.php
 * (snapshot the console tail, send, poll and diff until a line matches or the time is up).
 */
class SendCommand extends BaseTool
{
    private const DEFAULT_TIMEOUT = 10;
    private const MAX_TIMEOUT = 30;

    public function name(): string { return 'send_command'; }
    public function group(): string { return 'console'; }
    public function level(): string { return 'standard'; }
    public function mutates(): bool { return true; }
    public function properties(): array
    {
        return ['command' => $this->pStr('command'), 'wait_for' => $this->pStr('wait_for'), 'timeout_seconds' => $this->pInt('timeout_seconds')];
    }
    public function required(): array { return ['command']; }

    public function handle(array $args, ToolContext $ctx): string
    {
        $ctx->ensureServerReady();
        $cmd = trim($this->vText($ctx, $args['command'] ?? '', 1000, 'command'));
        if ($cmd === '') {
            throw $this->fail($ctx, 'empty', ['what' => $this->label($ctx, 'command')]);
        }
        try {
            $until = Pattern::optional($args['wait_for'] ?? null);
        } catch (LibException $e) {
            throw $this->libError($ctx, $e);
        }

        if ($until === null) {
            $ctx->api->post($this->sv($ctx) . '/command', [], ['command' => $cmd]);

            return $this->out($ctx, 'done', ['command' => $cmd]);
        }

        $timeout = Poll::timeout($ctx, $args['timeout_seconds'] ?? null, self::DEFAULT_TIMEOUT, self::MAX_TIMEOUT);
        $watch = new ConsoleWatch($ctx->api, $this->sv($ctx) . '/logs');

        $r = Poll::exclusive($ctx, $timeout, function () use ($ctx, $watch, $until, $cmd, $timeout): array {
            $watch->prime();
            $ctx->api->post($this->sv($ctx) . '/command', [], ['command' => $cmd]);

            return Poll::forLine($watch, $until, null, $timeout);
        });

        $out = $this->out($ctx, 'done', ['command' => $cmd]);
        $tail = array_slice($r['lines'], -30);
        $out .= "\n" . ($r['matched'] !== null
            ? $this->out($ctx, 'matched', ['s' => $r['waited']])
            : $this->out($ctx, 'not_seen', ['s' => $timeout]));
        if ($tail !== []) {
            $out .= "\n" . $this->untrusted($ctx, implode("\n", $tail));
        }

        return $out;
    }
}
