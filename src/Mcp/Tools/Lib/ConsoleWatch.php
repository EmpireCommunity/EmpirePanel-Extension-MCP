<?php

declare(strict_types=1);

namespace EmpireMcp\Mcp\Tools\Lib;

use EmpireMcp\Mcp\PanelClient;
use EmpireMcp\Mcp\ToolException;

/**
 * Reads the console tail through the panel's own `servers/<id>/logs` endpoint (Wings keeps the last 100 lines) and
 * reports only the lines that are new since the previous read, ConsoleDiff style.
 */
final class ConsoleWatch
{
    public const int MAX_LINES = 100;

    /** @var list<string> */
    private array $previous = [];

    private int $failures = 0;

    public function __construct(private readonly PanelClient $api, private readonly string $logsPath) {}

    /** The console tail, ANSI sequences removed, empty lines dropped. @return list<string> */
    public function lines(int $count = self::MAX_LINES): array
    {
        $r = $this->api->get($this->logsPath, ['lines' => max(1, min(self::MAX_LINES, $count))]);
        $out = [];
        foreach ((array) ($r['attributes']['lines'] ?? []) as $entry) {
            foreach (explode("\n", self::strip((string) $entry)) as $line) {
                $line = rtrim($line, "\r");
                if ($line !== '') {
                    $out[] = $line;
                }
            }
        }

        return $out;
    }

    /** Remember the current tail as "already seen". */
    public function prime(): void
    {
        $this->previous = $this->lines();
    }

    /**
     * Lines printed since the previous read. A short panel/Wings hiccup (up to 3 reads in a row) yields no lines.
     *
     * @return array{lines: list<string>, complete: bool}
     */
    public function newLines(): array
    {
        try {
            $current = $this->lines();
        } catch (ToolException $e) {
            if (++$this->failures > 3) {
                throw $e;
            }

            return ['lines' => [], 'complete' => true];
        }
        $this->failures = 0;
        $diff = ConsoleDiff::newLines($this->previous, $current);
        $this->previous = $current;

        return $diff;
    }

    public static function strip(string $text): string
    {
        return preg_replace('/\x1b\[[0-9;?]*[A-Za-z]/', '', $text) ?? $text;
    }
}
