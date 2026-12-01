<?php

namespace EmpireMcp\Mcp\Tools;

use EmpireMcp\Mcp\ToolContext;
use EmpireMcp\Mcp\Tools\Lib\ConsoleWatch;
use EmpireMcp\Mcp\Tools\Lib\LibException;
use EmpireMcp\Mcp\Tools\Lib\Pattern;
use EmpireMcp\Mcp\Tools\Lib\Poll;

/**
 * `wait_for` (a state or a console regex) follows the MIT-licensed "MCP for AI Assistants" extension (izuna),
 * src/Tools/Console/Power.php: wait until the server is running/offline, restarts must first leave "running";
 * a regex waits for a new console line after the signal.
 */
class Power extends BaseTool
{
    private const DEFAULT_TIMEOUT = 30;

    public function name(): string { return 'power'; }
    public function group(): string { return 'power'; }
    public function level(): string { return 'standard'; }
    public function mutates(): bool { return true; }
    public function properties(): array
    {
        return [
            'action' => $this->pEnum('action', ['start', 'stop', 'restart', 'kill']),
            'wait_for' => $this->pStr('wait_for'),
            'timeout_seconds' => $this->pInt('timeout_seconds'),
        ];
    }
    public function required(): array { return ['action']; }

    public function handle(array $args, ToolContext $ctx): string
    {
        $ctx->ensureServerReady();
        $action = (string) ($args['action'] ?? '');
        if (! in_array($action, ['start', 'stop', 'restart', 'kill'], true)) {
            throw $this->fail($ctx, 'bad_action');
        }
        if ($action === 'kill' && ! $this->levelAtLeast($ctx, 'full')) {
            throw $this->fail($ctx, 'kill_needs_full');
        }

        $waitFor = $args['wait_for'] ?? null;
        if ($waitFor === null || $waitFor === '') {
            $ctx->api->post($this->sv($ctx) . '/power', [], ['signal' => $action]);

            return $this->out($ctx, 'done', ['action' => $action]);
        }
        if (! is_string($waitFor)) {
            throw $this->fail($ctx, 'regex_invalid', ['pattern' => '', 'why' => '']);
        }

        $stateTarget = in_array($waitFor, ['running', 'offline'], true) ? $waitFor : null;
        try {
            $until = $stateTarget === null ? Pattern::compile($waitFor) : null;
        } catch (LibException $e) {
            throw $this->libError($ctx, $e);
        }
        $timeout = Poll::timeout($ctx, $args['timeout_seconds'] ?? null, self::DEFAULT_TIMEOUT);

        $r = Poll::exclusive($ctx, $timeout, function () use ($ctx, $action, $stateTarget, $until, $timeout): array {
            $watch = $until !== null ? new ConsoleWatch($ctx->api, $this->sv($ctx) . '/logs') : null;
            $watch?->prime();
            $ctx->api->post($this->sv($ctx) . '/power', [], ['signal' => $action]);

            return $stateTarget !== null
                ? ['state' => Poll::forState($ctx->api, $this->sv($ctx) . '/resources', $stateTarget, $action === 'restart' && $stateTarget === 'running', $timeout)]
                : ['line' => Poll::forLine($watch, $until, null, $timeout)];
        });

        $out = $this->out($ctx, 'done', ['action' => $action]);
        if (isset($r['state'])) {
            $s = $r['state'];

            return $out . "\n" . ($s['reached']
                ? $this->out($ctx, 'state_reached', ['state' => $s['state'], 's' => $s['waited']])
                : $this->out($ctx, 'state_timeout', ['state' => $s['state'], 's' => $timeout]));
        }
        $l = $r['line'];
        $out .= "\n" . ($l['matched'] !== null
            ? $this->out($ctx, 'line_seen', ['s' => $l['waited']])
            : $this->out($ctx, 'line_timeout', ['s' => $timeout]));
        $tail = $l['matched'] !== null ? [$l['matched']] : array_slice($l['lines'], -15);

        return $tail === [] ? $out : $out . "\n" . $this->untrusted($ctx, implode("\n", array_map(static fn (string $x): string => mb_substr($x, 0, 500), $tail)));
    }
}
