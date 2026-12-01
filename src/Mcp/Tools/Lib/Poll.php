<?php

declare(strict_types=1);

namespace EmpireMcp\Mcp\Tools\Lib;

use EmpireMcp\Mcp\PanelClient;
use EmpireMcp\Mcp\ToolContext;
use EmpireMcp\Mcp\ToolException;
use Illuminate\Support\Facades\Cache;

/**
 * Time, locking and polling helpers for the tools that wait (wait_for_console, power, send_command).
 *
 * The clock and the sleeper can be replaced (tests run a virtual clock). Waits hold a web worker, so only one wait per
 * user runs at a time and every wait is capped (MAX_SECONDS).
 *
 * The idea of polling the console tail and diffing it, and of waiting for a power state, comes from the MIT-licensed
 * "MCP for AI Assistants" extension (izuna), src/Tools/Console/{Power,SendCommand}.php; the one-wait-per-account lock
 * from the MIT-licensed pandadevv "Panel MCP" (src/McpTools.php, waitForConsole).
 */
final class Poll
{
    public const int MAX_SECONDS = 60;

    public const float CONSOLE_INTERVAL = 1.5;

    public const float STATE_INTERVAL = 2.0;

    /** @var (\Closure(): float)|null */
    public static ?\Closure $clock = null;

    /** @var (\Closure(float): void)|null */
    public static ?\Closure $sleeper = null;

    public static function now(): float
    {
        return self::$clock !== null ? (self::$clock)() : microtime(true);
    }

    public static function sleep(float $seconds): void
    {
        if ($seconds <= 0) {
            return;
        }
        if (self::$sleeper !== null) {
            (self::$sleeper)($seconds);

            return;
        }
        usleep((int) round($seconds * 1_000_000));
    }

    /** A timeout argument: integer seconds, default `$default`, clamped to 1..`$max`. */
    public static function timeout(ToolContext $ctx, mixed $value, int $default, int $max = self::MAX_SECONDS): int
    {
        return $value === null || $value === '' ? $default : max(1, min($max, $ctx->int($value, $ctx->t('tools.labels.timeout'))));
    }

    /**
     * Runs `$fn` while holding this user's wait lock (one wait per user at a time).
     *
     * @template T
     *
     * @param  \Closure(): T  $fn
     * @return T
     */
    public static function exclusive(ToolContext $ctx, int $seconds, \Closure $fn): mixed
    {
        $lock = Cache::lock('empire-mcp:wait:'.$ctx->user->getKey(), $seconds + 30);
        if (! $lock->get()) {
            throw $ctx->error('tools.errors.wait_busy');
        }
        if (function_exists('set_time_limit')) {
            @set_time_limit($seconds + 30);
        }
        try {
            return $fn();
        } finally {
            $lock->release();
        }
    }

    /**
     * Waits until the console prints a new line matching `$until` (and not `$ignore`).
     *
     * @return array{matched: ?string, lines: list<string>, complete: bool, waited: float}
     */
    public static function forLine(ConsoleWatch $watch, Pattern $until, ?Pattern $ignore, float $timeout): array
    {
        $started = self::now();
        $collected = [];
        $complete = true;
        $matched = null;

        while (true) {
            $diff = $watch->newLines();
            $complete = $complete && $diff['complete'];
            foreach ($diff['lines'] as $line) {
                $collected[] = $line;
                if ($matched === null && $until->matches($line) && ($ignore === null || ! $ignore->matches($line))) {
                    $matched = $line;
                }
            }
            if (count($collected) > 400) {
                $collected = array_slice($collected, -400);
            }

            $remaining = $started + $timeout - self::now();
            if ($matched !== null || $remaining <= 0) {
                break;
            }
            self::sleep(min(self::CONSOLE_INTERVAL, $remaining));
        }

        return ['matched' => $matched, 'lines' => $collected, 'complete' => $complete, 'waited' => round(self::now() - $started, 1)];
    }

    /**
     * Waits until `servers/<id>/resources` reports `$target` (`running` or `offline`). `$requireDown` first needs a
     * state other than `running` (a restart). The panel caches this state for up to 20 s, so it can lag.
     *
     * @return array{state: string, reached: bool, waited: float}
     */
    public static function forState(PanelClient $api, string $resourcesPath, string $target, bool $requireDown, float $timeout): array
    {
        $started = self::now();
        $wentDown = ! $requireDown;
        $state = 'unknown';

        while (true) {
            try {
                $state = (string) (($api->get($resourcesPath)['attributes']['current_state'] ?? null) ?: 'unknown');
            } catch (ToolException) {
                $state = 'unknown';
            }
            $wentDown = $wentDown || ($state !== 'running' && $state !== 'unknown');
            $reached = $wentDown && ($state === $target || ($target === 'offline' && $state === 'stopped'));

            $remaining = $started + $timeout - self::now();
            if ($reached || $remaining <= 0) {
                break;
            }
            self::sleep(min(self::STATE_INTERVAL, $remaining));
        }

        return ['state' => $state, 'reached' => $reached, 'waited' => round(self::now() - $started, 1)];
    }
}
