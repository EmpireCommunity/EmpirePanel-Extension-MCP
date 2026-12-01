<?php

namespace EmpireMcp\Mcp\Tools;

use EmpireMcp\Mcp\ToolContext;
use EmpireMcp\Mcp\ToolException;
use EmpireMcp\Mcp\Tools\Lib\ArchiveReader;
use EmpireMcp\Mcp\Tools\Lib\JavaClassSummary;
use EmpireMcp\Mcp\Tools\Lib\LibException;
use EmpireMcp\Mcp\Tools\Lib\ModMetadata;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;

/**
 * Looks inside a .jar/.zip that is on the server without extracting it: lists the entries, shows the mod/plugin
 * descriptors (NeoForge/Forge/Fabric/Quilt/Bukkit/Paper/Bungee/Velocity/mcmod.info) with a one-line summary, reads a text
 * entry, or prints an outline of a .class (class, parents, fields, method signatures, string constants).
 *
 * The file arrives through the panel's own signed Wings download link (`files/download`, needs file.read-content;
 * `files/contents` stops at 4 MB), capped at the archive limit and held in memory. Reading is bounded (ArchiveReader).
 *
 * Borrowed from the MIT-licensed pandadevv "Panel MCP" extension: the idea and the descriptor list from
 * src/McpTools.php `inspectArchive`/`archiveListing`/`archiveEntry` (lines 1829-1930) and the class outline from
 * src/JavaClassSummary.php (Lib/JavaClassSummary.php).
 */
class InspectArchive extends BaseTool
{
    public const DEFAULT_MAX_BYTES = 16 * 1024 * 1024;
    private const ENTRY_MAX_BYTES = 262144;
    private const LIST_MAX = 400;

    public function name(): string { return 'inspect_archive'; }
    public function group(): string { return 'files'; }
    public function level(): string { return 'read'; }
    public function properties(): array
    {
        return ['file' => $this->pStr('file'), 'entry' => $this->pStr('entry'), 'filter' => $this->pStr('filter')];
    }
    public function required(): array { return ['file']; }

    public function handle(array $args, ToolContext $ctx): string
    {
        $file = $this->vFile($ctx, $args['file'] ?? null);
        if (! preg_match('/\.(jar|zip|mrpack|litemod)$/i', $file)) {
            throw $this->fail($ctx, 'not_zip');
        }
        $entry = isset($args['entry']) && $args['entry'] !== '' ? $this->entryName($ctx, $args['entry']) : '';
        $filter = isset($args['filter']) ? trim($this->vText($ctx, $args['filter'], 100, 'filter')) : '';
        $cap = (int) $this->limit($ctx, 'archive_bytes', self::DEFAULT_MAX_BYTES);

        $bytes = $this->download($ctx, $file, $cap);
        try {
            $zip = new ArchiveReader($bytes);
        } catch (LibException $e) {
            throw $this->libError($ctx, $e);
        }
        unset($bytes);

        try {
            $body = $entry === '' ? $this->listing($ctx, $zip, $file, $filter) : $this->entry($ctx, $zip, $file, $entry);
        } catch (LibException $e) {
            throw $this->libError($ctx, $e);
        } finally {
            $zip->close();
        }

        // Everything in an archive is untrusted data.
        return $this->untrusted($ctx, $body);
    }

    private function entryName(ToolContext $ctx, mixed $v): string
    {
        $n = ltrim($this->vText($ctx, $v, 400, 'entry'), '/');
        if ($n === '' || preg_match('/[\x00-\x1f]/', $n) === 1 || str_contains($n, '\\')) {
            throw $this->fail($ctx, 'entry_invalid');
        }

        return $n;
    }

    private function listing(ToolContext $ctx, ArchiveReader $zip, string $file, string $filter): string
    {
        $all = $zip->entries($filter);
        $out = $this->out($ctx, 'header', ['file' => $file, 'files' => $all['files'], 'count' => count($all['entries'])]);
        if ($filter !== '') {
            $out .= ' ' . $this->out($ctx, 'filtered', ['filter' => $filter]);
        }

        if ($filter === '') {
            foreach (ModMetadata::DESCRIPTORS as $descriptor => $loader) {
                $text = $zip->read($descriptor, ModMetadata::MAX_DESCRIPTOR_BYTES);
                if ($text === null || $text === '') {
                    continue;
                }
                $summary = ModMetadata::summarize($descriptor, $text);
                $out .= "\n\n" . $this->out($ctx, 'descriptor', ['name' => $descriptor, 'loader' => $loader])
                    . ($summary !== '' ? "\n" . $this->out($ctx, 'summary', ['v' => $summary]) : '')
                    . "\n" . mb_scrub(mb_strcut($text, 0, 4000)) . (strlen($text) > 4000 ? "\n…" : '');
            }
            $manifest = $zip->read('META-INF/MANIFEST.MF', 16384);
            if ($manifest !== null && preg_match('/^Main-Class:\s*([^\s\x00-\x1f]{1,200})/mi', $manifest, $m) === 1) {
                $out .= "\n\nMain-Class: " . $m[1];
            }
        }

        $rows = [];
        foreach ($all['entries'] as $name => $size) {
            $rows[] = sprintf('%10d  %s', $size, $name);
        }
        $shown = array_slice($rows, 0, self::LIST_MAX);
        $out .= "\n\n" . $this->out($ctx, 'list_head') . "\n" . implode("\n", $shown);
        $listed = $filter === '' ? $all['files'] : count($rows);
        if ($listed > count($shown)) {
            $out .= "\n" . $this->out($ctx, 'more_entries', ['count' => $listed - count($shown)]);
        }

        return $out;
    }

    private function entry(ToolContext $ctx, ArchiveReader $zip, string $file, string $entry): string
    {
        $declared = $zip->size($entry);
        if ($declared === null) {
            throw $this->fail($ctx, 'entry_missing', ['entry' => ArchiveReader::printable($entry)]);
        }
        $isClass = str_ends_with(strtolower($entry), '.class');
        $limit = $isClass ? JavaClassSummary::MAX_CLASS_BYTES : min(self::ENTRY_MAX_BYTES, (int) $this->limit($ctx, 'read_bytes', 256 * 1024));
        $data = $zip->read($entry, $limit + 1);
        if ($data === null) {
            throw $this->fail($ctx, 'entry_missing', ['entry' => ArchiveReader::printable($entry)]);
        }
        $head = $file . '!/' . ArchiveReader::printable($entry) . ' (' . $declared . ' B)';

        if ($isClass) {
            if (strlen($data) > $limit) {
                throw $this->fail($ctx, 'class_invalid');
            }

            return $head . ' ' . $this->out($ctx, 'outline') . "\n\n" . JavaClassSummary::describe($data);
        }
        $cut = strlen($data) > $limit;
        $text = $cut ? mb_strcut($data, 0, $limit) : $data;
        if (! $this->isText($text)) {
            return $head . ' ' . $this->out($ctx, 'binary');
        }

        return $head . ($cut ? ' ' . $this->out($ctx, 'cut', ['kb' => (int) ($limit / 1024)]) : '') . "\n" . $text;
    }

    /** Fetches the file through the signed Wings link the panel hands out, never more than `$cap` bytes. */
    private function download(ToolContext $ctx, string $file, int $cap): string
    {
        $r = $ctx->api->get($this->sv($ctx) . '/files/download', ['file' => $file]);
        $url = (string) ($r['attributes']['url'] ?? '');
        $parts = parse_url($url);
        if ($parts === false || ! in_array($parts['scheme'] ?? '', ['http', 'https'], true) || isset($parts['user']) || isset($parts['pass'])
            || ($parts['path'] ?? '') !== '/download/file' || ! isset($parts['host']) || preg_match('/[\x00-\x20]/', $url) === 1) {
            throw $this->fail($ctx, 'download_url');
        }

        $tooBig = false;
        try {
            $response = Http::withoutRedirecting()
                ->connectTimeout(5)
                ->timeout(90)
                ->withHeaders(['User-Agent' => 'EmpirePanelMCP'])
                ->withOptions(['progress' => static function ($total, $downloaded) use ($cap, &$tooBig): int {
                    if ($downloaded > $cap) {
                        $tooBig = true;

                        return 1; // non-zero aborts the transfer
                    }

                    return 0;
                }])
                ->get($url);
        } catch (ConnectionException) {
            throw $tooBig ? $this->fail($ctx, 'archive_big', ['mb' => (int) ($cap / 1048576)]) : $this->fail($ctx, 'download_failed', ['status' => 0]);
        } catch (\Throwable) {
            throw $this->fail($ctx, 'download_failed', ['status' => 0]);
        }
        if (! $response->successful()) {
            throw $this->fail($ctx, 'download_failed', ['status' => $response->status()]);
        }
        $body = $response->body();
        if (strlen($body) > $cap) {
            throw $this->fail($ctx, 'archive_big', ['mb' => (int) ($cap / 1048576)]);
        }

        return $body;
    }
}
