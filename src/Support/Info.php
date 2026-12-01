<?php

declare(strict_types=1);

namespace EmpireMcp\Support;

/**
 * Static facts about the extension (read once from extension.json).
 */
final class Info
{
    public const string ID = 'empire-mcp';

    public const string NAMESPACE = 'ext-empire-mcp';

    private static ?string $version = null;

    public static function version(): string
    {
        if (self::$version !== null) {
            return self::$version;
        }

        $file = dirname(__DIR__, 2).'/extension.json';
        $data = is_file($file) ? json_decode((string) file_get_contents($file), true) : null;

        return self::$version = is_array($data) && is_string($data['version'] ?? null) ? $data['version'] : '0.0.0';
    }

    /** Absolute path of the extension's lang directory. */
    public static function langPath(): string
    {
        return dirname(__DIR__, 2).'/resources/lang';
    }
}
