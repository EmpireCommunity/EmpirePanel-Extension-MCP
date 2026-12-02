<?php

namespace EmpireMcp\Mcp\Tools;

use EmpireMcp\Mcp\ToolContext;
use EmpireMcp\Mcp\Tools\Lib\LibException;
use EmpireMcp\Mcp\Tools\Lib\Pattern;
use EmpireMcp\Mcp\Tools\Lib\TextView;

/**
 * Reads a text file: the whole file (cut on a line boundary with a continuation offset), a line range
 * (`offset` + `lines`), the last lines (`tail`), or only the lines matching `grep` (`grep -n -C`). `.gz` files are
 * unpacked with a hard bound. Paging/grep/gz follow the MIT-licensed "MCP for AI Assistants" extension (izuna),
 * src/Tools/Files/ReadFile.php, through Lib/TextView.php.
 */
class ReadFile extends BaseTool
{
    /** Largest unpacked size of a .gz file (a gzip bomb stops here). */
    public const GZ_MAX_BYTES = 8 * 1024 * 1024;

    public function name(): string { return 'read_file'; }
    public function group(): string { return 'files'; }
    public function level(): string { return 'read'; }
    public function properties(): array
    {
        return [
            'file' => $this->pStr('file'),
            'offset' => $this->pInt('offset'),
            'lines' => $this->pInt('lines'),
            'tail' => $this->pInt('tail'),
            'grep' => $this->pStr('grep'),
            'ignore' => $this->pStr('ignore'),
            'context' => $this->pInt('context'),
        ];
    }
    public function required(): array { return ['file']; }

    public function handle(array $args, ToolContext $ctx): string
    {
        $file = $this->vFile($ctx, $args['file'] ?? null);
        if (str_ends_with($file, '/')) {
            throw $this->fail($ctx, 'not_a_file');
        }
        $offset = $this->optInt($ctx, $args, 'offset');
        $lines = $this->optInt($ctx, $args, 'lines');
        $tail = $this->optInt($ctx, $args, 'tail');
        $context = array_key_exists('context', $args) && $args['context'] !== null ? min(10, $this->vInt($ctx, $args['context'], 'context')) : 0;
        if ($tail !== null && ($offset !== null || $lines !== null)) {
            throw $this->fail($ctx, 'tail_exclusive');
        }
        try {
            $grep = Pattern::optional($args['grep'] ?? null);
            $ignore = Pattern::optional($args['ignore'] ?? null);
        } catch (LibException $e) {
            throw $this->libError($ctx, $e);
        }

        $raw = $this->fetchFile($ctx, $file);
        $sha = hash('sha256', $raw);
        $text = $this->decode($ctx, $file, $raw);
        $view = TextView::of($text);
        $total = $view->totalLines();
        $max = (int) $this->limit($ctx, 'read_bytes', 256 * 1024);

        if ($total === 0) {
            return $this->out($ctx, 'empty_file', ['file' => $file, 'sha' => $sha]);
        }

        if ($grep !== null) {
            $r = $view->grep($grep, $ignore, $context, $offset, $lines, $tail, $max);
            $head = $this->out($ctx, 'grep_header', ['file' => $file, 'count' => $r['match_count'], 'total' => $total, 'sha' => $sha]);
            if ($r['matches'] === '') {
                return $head;
            }

            return $head . ($r['truncated'] ? ' ' . $this->out($ctx, 'more', ['next' => $r['next_offset']]) : '') . "\n" . $this->untrusted($ctx, $r['matches']);
        }

        $r = $view->lines($offset, $lines, $tail, $ignore, $max);
        $head = $this->out($ctx, 'header', ['file' => $file, 'total' => $total, 'from' => $r['from_line'], 'to' => $r['to_line'], 'sha' => $sha]);
        if ($r['content'] === '') {
            return $head . ' ' . $this->out($ctx, 'nothing');
        }

        return $head . ($r['truncated'] ? ' ' . $this->out($ctx, 'more', ['next' => $r['next_offset']]) : '') . "\n" . $this->untrusted($ctx, $r['content']);
    }

    /** `.gz` files are unpacked (bounded); the result must be UTF-8 text. */
    private function decode(ToolContext $ctx, string $file, string $raw): string
    {
        if (str_ends_with(strtolower($file), '.gz')) {
            $unpacked = function_exists('gzdecode') ? @gzdecode($raw, self::GZ_MAX_BYTES) : false;
            if ($unpacked === false) {
                throw $this->fail($ctx, 'gz_invalid', ['mb' => (int) (self::GZ_MAX_BYTES / 1048576)]);
            }
            $raw = $unpacked;
        }
        if (! $this->isText($raw)) {
            throw $this->fail($ctx, 'not_text');
        }

        return $raw;
    }

    private function optInt(ToolContext $ctx, array $args, string $key): ?int
    {
        if (! array_key_exists($key, $args) || $args[$key] === null) {
            return null;
        }
        $n = $this->vInt($ctx, $args[$key], $key);
        if ($n < 1) {
            throw $this->fail($ctx, 'int_positive', ['what' => $this->label($ctx, $key)]);
        }

        return $n;
    }
}
