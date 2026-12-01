<?php

namespace EmpireMcp\Mcp\Tools;

use EmpireMcp\Mcp\ToolContext;
use EmpireMcp\Mcp\ToolException;
use EmpireMcp\Mcp\Tools\Lib\LibException;
use EmpireMcp\Mcp\Tools\Lib\Pattern;
use EmpireMcp\Mcp\Tools\Lib\Poll;

/**
 * Finds text (or file/folder names) under a server directory through the Client API (`files/list` and
 * `files/contents`). Breadth-first, bounded in folders visited, files read, bytes read, depth, results and time;
 * symlinks, a few heavy folders and binary files are skipped.
 *
 * The approach (walk with files/list, text-type allow-list, per-file and per-search limits, name hits reported next to
 * content hits) follows the MIT-licensed pandadevv "Panel MCP" extension, src/McpTools.php `searchFiles`
 * (lines 793-940); the code is rewritten for the Client API.
 */
class SearchFiles extends BaseTool
{
    private const MAX_FILES_READ = 120;
    private const MAX_TOTAL_BYTES = 8 * 1024 * 1024;
    private const MAX_FILE_BYTES = 1024 * 1024;
    private const MAX_FOLDERS = 300;
    private const MAX_FOLDERS_BY_NAME = 1500;
    private const MAX_SECONDS = 40;
    private const MAX_RESULTS = 200;
    private const MAX_DEPTH = 12;
    private const LINE_CUT = 200;
    private const SKIP_FOLDERS = ['.git', 'node_modules', 'libraries', '.cache', '__pycache__'];
    private const BINARY_EXT = ['jar', 'zip', 'gz', 'tgz', 'tar', 'bz2', 'xz', '7z', 'rar', 'zst', 'png', 'jpg', 'jpeg', 'gif', 'webp', 'ico', 'bmp',
        'mp3', 'ogg', 'wav', 'flac', 'mp4', 'mkv', 'avi', 'class', 'dat', 'dat_old', 'nbt', 'mca', 'mcc', 'mcr', 'db', 'sqlite', 'so', 'dll', 'exe',
        'bin', 'iso', 'pak', 'vpk', 'bsp', 'wad', 'mdl', 'ttf', 'otf', 'woff', 'woff2', 'pdf', 'sav', 'lock'];
    private const TEXT_MIME_APP = ['application/json', 'application/xml', 'application/x-yaml', 'application/yaml', 'application/toml',
        'application/javascript', 'application/x-sh', 'application/x-shellscript', 'application/x-httpd-php', 'application/sql', 'application/x-sql', 'application/x-properties'];

    public function name(): string { return 'search_files'; }
    public function group(): string { return 'files'; }
    public function level(): string { return 'read'; }
    public function properties(): array
    {
        return [
            'query' => $this->pStr('query'),
            'directory' => $this->pStr('directory'),
            'match' => $this->pEnum('match', ['content', 'name']),
            'regex' => $this->pBool('regex'),
            'name_pattern' => $this->pStr('name_pattern'),
            'max_results' => $this->pInt('max_results'),
            'max_depth' => $this->pInt('max_depth'),
        ];
    }
    public function required(): array { return ['query']; }

    public function handle(array $args, ToolContext $ctx): string
    {
        $query = $this->vText($ctx, $args['query'] ?? '', 500, 'query');
        if (mb_strlen($query) < 2) {
            throw $this->fail($ctx, 'query_short');
        }
        $root = $this->vPath($ctx, $args['directory'] ?? null);
        $byName = ($args['match'] ?? 'content') === 'name';
        if (! in_array($args['match'] ?? 'content', ['content', 'name'], true)) {
            throw $this->fail($ctx, 'bad_match');
        }
        try {
            $regex = ($args['regex'] ?? null) === true ? Pattern::compile($query) : null;
        } catch (LibException $e) {
            throw $this->libError($ctx, $e);
        }
        $glob = trim((string) $this->vText($ctx, $args['name_pattern'] ?? '', 100, 'name_pattern'));
        $glob = $glob === '' ? null : $glob;
        $max = $this->bounded($ctx, $args['max_results'] ?? null, 50, 1, self::MAX_RESULTS, 'max_results');
        $maxDepth = $this->bounded($ctx, $args['max_depth'] ?? null, 6, 0, self::MAX_DEPTH, 'max_depth');
        $matches = $regex !== null
            ? static fn (string $s): bool => $regex->matches($s)
            : static fn (string $s): bool => mb_stripos($s, $query) !== false;

        $started = Poll::now();
        $folderLimit = $byName ? self::MAX_FOLDERS_BY_NAME : self::MAX_FOLDERS;
        $queue = [[$root, 0]];
        $folders = $read = $skipped = $bytes = 0;
        $hits = [];
        $stopped = null;

        while ($queue !== [] && $stopped === null) {
            if (Poll::now() - $started > self::MAX_SECONDS) {
                $stopped = 'time';
                break;
            }
            if ($folders >= $folderLimit) {
                $stopped = 'folders';
                break;
            }
            [$dir, $depth] = array_shift($queue);
            try {
                $entries = $this->listDir($ctx, $dir);
            } catch (ToolException $e) {
                if ($dir === $root) {
                    throw $e;
                }

                continue;
            }
            $folders++;

            foreach ($entries as $entry) {
                $name = (string) ($entry['name'] ?? '');
                if ($name === '' || $name === '.' || $name === '..' || preg_match('/[\/\\\\\x00-\x1f]/', $name) === 1) {
                    continue;
                }
                $path = rtrim($dir, '/') . '/' . $name;

                if (empty($entry['is_file'])) {
                    if ($byName && $matches($name) && count($hits) < $max) {
                        $hits[] = $path . '/';
                    }
                    if ($depth < $maxDepth && empty($entry['is_symlink']) && ! in_array(strtolower($name), self::SKIP_FOLDERS, true)) {
                        $queue[] = [$path, $depth + 1];
                    }
                } elseif ($byName) {
                    if (($glob === null || fnmatch($glob, $name, FNM_CASEFOLD)) && $matches($name) && count($hits) < $max) {
                        $hits[] = $path . ' (' . (int) ($entry['size'] ?? 0) . ' B)';
                    }
                } elseif (! empty($entry['is_symlink']) || ($glob !== null && ! fnmatch($glob, $name, FNM_CASEFOLD)) || ! $this->textual($entry, $glob !== null)) {
                    continue;
                } elseif ((int) ($entry['size'] ?? 0) > self::MAX_FILE_BYTES) {
                    $skipped++;
                } else {
                    if ($read >= self::MAX_FILES_READ) {
                        $stopped = 'files';
                        break;
                    }
                    if ($bytes + (int) ($entry['size'] ?? 0) > self::MAX_TOTAL_BYTES) {
                        $stopped = 'bytes';
                        break;
                    }
                    if (Poll::now() - $started > self::MAX_SECONDS) {
                        $stopped = 'time';
                        break;
                    }
                    try {
                        $content = $this->fetchFile($ctx, $this->vPath($ctx, $path));
                    } catch (ToolException) {
                        continue;
                    }
                    $read++;
                    $bytes += strlen($content);
                    if (str_contains(substr($content, 0, 4096), "\0") || ! $this->matchesAny($content, $matches)) {
                        continue;
                    }
                    foreach (preg_split('/\r\n|\n|\r/', $content) as $i => $line) {
                        if ($matches($line)) {
                            $hits[] = $path . ':' . ($i + 1) . ': ' . mb_substr(trim(mb_scrub($line)), 0, self::LINE_CUT);
                            if (count($hits) >= $max) {
                                break;
                            }
                        }
                    }
                }

                if (count($hits) >= $max) {
                    $stopped = 'results';
                    break;
                }
            }
        }

        $summary = $this->out($ctx, $byName ? 'summary_name' : 'summary_content', ['count' => count($hits), 'dir' => $root, 'folders' => $folders, 'files' => $read]);
        if ($stopped !== null) {
            $stopKey = 'stopped_' . $stopped;
            $summary .= ' ' . $this->out($ctx, $stopKey, ['max' => $max]);
        }
        if ($skipped > 0) {
            $summary .= ' ' . $this->out($ctx, 'skipped_big', ['count' => $skipped]);
        }

        // Names and matched lines come from the game server: untrusted.
        return $hits === [] ? $summary : $summary . "\n" . $this->untrusted($ctx, implode("\n", $hits));
    }

    /** @return list<array<string, mixed>> */
    private function listDir(ToolContext $ctx, string $dir): array
    {
        $r = $ctx->api->get($this->sv($ctx) . '/files/list', ['directory' => $dir]);
        $out = [];
        foreach ((array) ($r['data'] ?? []) as $item) {
            if (is_array($item) && is_array($item['attributes'] ?? null)) {
                $out[] = $item['attributes'];
            }
        }

        return $out;
    }

    private function matchesAny(string $content, \Closure $matches): bool
    {
        foreach (preg_split('/\r\n|\n|\r/', $content) as $line) {
            if ($matches($line)) {
                return true;
            }
        }

        return false;
    }

    /** Skips what is binary by extension or by the MIME type Wings reports; an explicit name pattern lifts the extension rule. */
    private function textual(array $entry, bool $explicit): bool
    {
        $ext = strtolower(pathinfo((string) $entry['name'], PATHINFO_EXTENSION));
        if (! $explicit && in_array($ext, self::BINARY_EXT, true)) {
            return false;
        }
        $mime = strtolower((string) ($entry['mimetype'] ?? ''));
        if ($mime === '' || str_starts_with($mime, 'text/') || in_array($mime, self::TEXT_MIME_APP, true) || $mime === 'inode/x-empty') {
            return true;
        }

        return ! preg_match('#^(image|audio|video|font|application)/#', $mime);
    }

    private function bounded(ToolContext $ctx, mixed $v, int $default, int $min, int $max, string $labelKey): int
    {
        return $v === null || $v === '' ? $default : max($min, min($max, $this->vInt($ctx, $v, $labelKey)));
    }
}
