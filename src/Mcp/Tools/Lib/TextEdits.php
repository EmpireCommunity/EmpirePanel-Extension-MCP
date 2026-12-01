<?php

declare(strict_types=1);

namespace EmpireMcp\Mcp\Tools\Lib;

/**
 * Exact text replacements applied one after another, each to the result of the previous one.
 *
 * Adapted from the MIT-licensed "MCP for AI Assistants" extension (izuna), src/Support/TextEdits.php. Changes: errors
 * are LibException keys (translated by the tool) instead of English InvalidArgumentException messages.
 */
final class TextEdits
{
    private const int QUOTE_LENGTH = 60;

    /**
     * @param  list<array{old_text: string, new_text: string, replace_all?: bool}>  $edits
     * @return array{text: string, replacements: int}
     *
     * @throws LibException edit_empty / edit_not_found / edit_ambiguous
     */
    public static function apply(string $text, array $edits): array
    {
        $replacements = 0;

        foreach ($edits as $number => $edit) {
            $all = ($edit['replace_all'] ?? false) === true;
            $n = $number + 1;
            $old = $edit['old_text'];

            if ($old === '') {
                throw new LibException('edit_empty', ['n' => $n]);
            }

            $count = substr_count($text, $old);

            if ($count === 0) {
                throw new LibException('edit_not_found', ['n' => $n, 'text' => self::quote($old)]);
            }

            if ($count > 1 && ! $all) {
                throw new LibException('edit_ambiguous', ['n' => $n, 'count' => $count]);
            }

            $text = $all
                ? str_replace($old, $edit['new_text'], $text)
                : substr_replace($text, $edit['new_text'], (int) strpos($text, $old), strlen($old));
            $replacements += $all ? $count : 1;
        }

        return ['text' => $text, 'replacements' => $replacements];
    }

    private static function quote(string $text): string
    {
        $short = mb_strlen($text) > self::QUOTE_LENGTH ? mb_substr($text, 0, self::QUOTE_LENGTH).'…' : $text;

        return str_replace(["\r", "\n", "\t"], ['\r', '\n', '\t'], $short);
    }
}
