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
        // The panel only accepts two-letter locales (`pt`, `en`, ...): `pt_BR`, `pt-BR`, `pt_PT` -> `pt`.
        $base = explode('_', self::normalize($language))[0];
        if (preg_match('/^[a-z]{2}$/', $base) !== 1) {
            return self::FALLBACK;
        }

        return in_array($base, self::available(), true) ? $base : self::FALLBACK;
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
