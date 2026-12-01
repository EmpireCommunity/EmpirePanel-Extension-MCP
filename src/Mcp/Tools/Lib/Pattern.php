<?php

declare(strict_types=1);

namespace EmpireMcp\Mcp\Tools\Lib;

/**
 * A regular expression the agent wrote, compiled once and checked before use.
 *
 * Adapted from the MIT-licensed "MCP for AI Assistants" extension (izuna), src/Support/Pattern.php. Changes: the
 * delimiter is escaped by walking the pattern (a `\~` in the input can no longer end the expression early), length and
 * control characters are bounded, subjects are cut to 8 KB and scrubbed, and a PCRE backtrack/JIT error counts as "no
 * match" instead of crashing the call.
 */
final class Pattern
{
    public const int MAX_LENGTH = 500;

    private const int MAX_SUBJECT = 8192;

    private function __construct(private readonly string $regex) {}

    /** @throws LibException regex_invalid */
    public static function compile(string $pattern): self
    {
        $bad = fn (?string $why = null): LibException => new LibException('regex_invalid', ['pattern' => mb_substr($pattern, 0, 80), 'why' => $why ?? '']);

        if ($pattern === '' || strlen($pattern) > self::MAX_LENGTH || preg_match('/[\x00-\x08\x0b-\x1f\x7f]/', $pattern) === 1) {
            throw $bad();
        }

        $escaped = '';
        $length = strlen($pattern);
        for ($i = 0; $i < $length; $i++) {
            $c = $pattern[$i];
            if ($c === '\\') {
                if ($i + 1 >= $length) {
                    throw $bad('trailing backslash');
                }
                $escaped .= $c.$pattern[++$i];
            } elseif ($c === '~') {
                $escaped .= '\~';
            } else {
                $escaped .= $c;
            }
        }
        $regex = '~'.$escaped.'~u';

        $error = null;
        set_error_handler(static function (int $level, string $message) use (&$error): bool {
            $error = preg_replace('/^preg_match\(\): (Compilation failed: )?/', '', $message);

            return true;
        });
        try {
            $valid = preg_match($regex, '') !== false;
        } finally {
            restore_error_handler();
        }

        if (! $valid) {
            throw $bad($error ?? preg_last_error_msg());
        }

        return new self($regex);
    }

    /** @throws LibException */
    public static function optional(mixed $pattern): ?self
    {
        if ($pattern === null || $pattern === '') {
            return null;
        }
        if (! is_string($pattern)) {
            throw new LibException('regex_invalid', ['pattern' => '', 'why' => '']);
        }

        return self::compile($pattern);
    }

    public function matches(string $subject): bool
    {
        if (strlen($subject) > self::MAX_SUBJECT) {
            $subject = mb_strcut($subject, 0, self::MAX_SUBJECT);
        }
        $result = @preg_match($this->regex, $subject);
        if ($result === false && preg_last_error() === PREG_BAD_UTF8_ERROR) {
            $result = @preg_match($this->regex, mb_scrub($subject));
        }

        return $result === 1;
    }
}
