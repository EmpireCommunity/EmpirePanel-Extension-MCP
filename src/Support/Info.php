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

        // Next to the provider (installed or source checkout); the working directory is a last resort for
        // partial copies (for example a test run that mounted only src/).
        $candidates = [dirname(__DIR__, 2).'/extension.json'];
        if (($cwd = getcwd()) !== false) {
            $candidates[] = $cwd.'/extension.json';
        }

        foreach ($candidates as $file) {
            $data = is_file($file) ? json_decode((string) file_get_contents($file), true) : null;
            if (is_array($data) && ($data['id'] ?? null) === self::ID && is_string($data['version'] ?? null)) {
                return self::$version = $data['version'];
            }
        }

        return self::$version = '0.0.0';
    }

    /** Absolute path of the extension's lang directory. */
    public static function langPath(): string
    {
        return dirname(__DIR__, 2).'/resources/lang';
    }
}
