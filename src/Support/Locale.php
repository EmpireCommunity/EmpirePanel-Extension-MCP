<?php

declare(strict_types=1);

namespace EmpireMcp\Support;

/**
 * Maps a panel user's `language` attribute to one of the extension's lang directories
 * (SPEC §6.6) and translates with an explicit locale.
 */
final class Locale
{
    public const string FALLBACK = 'en';

    /** @var list<string>|null */
    private static ?array $available = null;

    /** The best lang directory for a user language (`pt_BR`, `pt-br`, `pt`, `en`, ...), or `en`. */
    public static function resolve(?string $language): string
    {
        $wanted = self::normalize($language);
        if ($wanted === '') {
            return self::FALLBACK;
        }

        $available = self::available();
        foreach ($available as $dir) {
            if (self::normalize($dir) === $wanted) {
                return $dir;
            }
        }

        // "pt" -> first "pt_*" directory; "pt_PT" -> "pt" directory.
        $base = explode('_', $wanted)[0];
        foreach ($available as $dir) {
            if (self::normalize($dir) === $base) {
                return $dir;
            }
        }
        foreach ($available as $dir) {
            if (explode('_', self::normalize($dir))[0] === $base) {
                return $dir;
            }
        }

        return self::FALLBACK;
    }

    /** Translate `errors.<key>` of this extension for an explicit locale. */
    public static function t(string $key, array $replace = [], ?string $locale = null): string
    {
        return (string) trans(Info::NAMESPACE.'::errors.'.$key, $replace, $locale ?? self::FALLBACK);
    }

    /** True when `errors.<key>` exists for the locale (or its fallback). */
    public static function has(string $key, ?string $locale = null): bool
    {
        return trans()->has(Info::NAMESPACE.'::errors.'.$key, $locale ?? self::FALLBACK);
    }

    /** @return list<string> */
    private static function available(): array
    {
        if (self::$available !== null) {
            return self::$available;
        }

        $dirs = [];
        foreach (glob(Info::langPath().'/*', GLOB_ONLYDIR) ?: [] as $path) {
            $dirs[] = basename($path);
        }
        sort($dirs);

        return self::$available = $dirs ?: [self::FALLBACK];
    }

    private static function normalize(?string $value): string
    {
        return strtolower(str_replace('-', '_', trim((string) $value)));
    }
}
