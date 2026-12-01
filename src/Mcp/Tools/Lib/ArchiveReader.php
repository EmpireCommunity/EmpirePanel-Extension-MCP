<?php

declare(strict_types=1);

namespace EmpireMcp\Mcp\Tools\Lib;

use ZipArchive;

/**
 * Read-only, bounded access to a .jar/.zip held in memory. Nothing is ever extracted to disk.
 *
 * Bounds: the archive size is capped by the caller before this class sees it; at most MAX_LISTED entries are listed;
 * every read passes a length to ZipArchive::getFromName/getFromIndex, so an entry that claims (or really is) gigabytes
 * of zeros is cut after `$limit` bytes of decompressed data (zip bomb safe).
 */
final class ArchiveReader
{
    public const int MAX_LISTED = 3000;

    private ?ZipArchive $zip = null;

    private ?string $tmp = null;

    /** @throws LibException archive_unsupported / archive_invalid */
    public function __construct(string $bytes)
    {
        if (! class_exists(ZipArchive::class)) {
            throw new LibException('archive_unsupported');
        }
        $zip = new ZipArchive;
        if (method_exists($zip, 'openString')) {
            $ok = $zip->openString($bytes);
        } else {
            $tmp = tempnam(sys_get_temp_dir(), 'emcp');
            if ($tmp === false || file_put_contents($tmp, $bytes) === false) {
                throw new LibException('archive_invalid');
            }
            $this->tmp = $tmp;
            $ok = $zip->open($tmp, ZipArchive::RDONLY);
        }
        if ($ok !== true) {
            $this->close();
            throw new LibException('archive_invalid');
        }
        $this->zip = $zip;
    }

    public function __destruct()
    {
        $this->close();
    }

    public function close(): void
    {
        $this->zip?->close();
        $this->zip = null;
        if ($this->tmp !== null) {
            @unlink($this->tmp);
            $this->tmp = null;
        }
    }

    public function count(): int
    {
        return $this->zip?->numFiles ?? 0;
    }

    /**
     * File entries (not folders) as name => declared size. Names are made printable. Stops at MAX_LISTED entries.
     *
     * @return array{entries: array<string, int>, total: int, files: int}
     */
    public function entries(string $filter = ''): array
    {
        $entries = [];
        $files = 0;
        $total = $this->count();
        for ($i = 0; $i < $total; $i++) {
            $stat = $this->zip->statIndex($i);
            if (! is_array($stat) || str_ends_with((string) $stat['name'], '/')) {
                continue;
            }
            $files++;
            $name = self::printable((string) $stat['name']);
            if (count($entries) < self::MAX_LISTED && ($filter === '' || mb_stripos($name, $filter) !== false)) {
                $entries[$name] = (int) $stat['size'];
            }
        }

        return ['entries' => $entries, 'total' => $total, 'files' => $files];
    }

    /** Declared uncompressed size of an entry, null when it does not exist. */
    public function size(string $name): ?int
    {
        $stat = $this->zip?->statName($name);

        return is_array($stat) ? (int) $stat['size'] : null;
    }

    /** The first `$limit` bytes of an entry, or null when it does not exist (or cannot be read). */
    public function read(string $name, int $limit): ?string
    {
        $stat = $this->zip?->statName($name);
        if (! is_array($stat) || str_ends_with($name, '/')) {
            return null;
        }
        $data = $this->zip->getFromIndex((int) $stat['index'], max(1, $limit));

        return is_string($data) ? $data : null;
    }

    /** Entry names come from untrusted archives: no control characters, at most 300 characters. */
    public static function printable(string $name): string
    {
        return mb_substr((string) preg_replace('/[\x00-\x1f\x7f]/', '?', mb_scrub($name)), 0, 300);
    }
}
