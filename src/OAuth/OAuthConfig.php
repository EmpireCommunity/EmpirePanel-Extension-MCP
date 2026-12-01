<?php

declare(strict_types=1);

namespace EmpireMcp\OAuth;

use Pterodactyl\Services\Extensions\ExtensionSettingsRegistry;
use Throwable;

/**
 * Reads the admin settings the OAuth server depends on (docs/SPEC.md §4.1) from the extension
 * settings registry, clamping every value to its documented range and falling back to the
 * documented default when the definition is not registered (yet).
 */
final class OAuthConfig
{
    public const EXTENSION_ID = 'empire-mcp';

    public const SCOPE = 'mcp';

    public static function baseUrl(): string
    {
        return rtrim((string) config('app.url'), '/');
    }

    /** Issuer and protected resource identifier. */
    public static function issuer(): string
    {
        return self::baseUrl().'/mcp';
    }

    /**
     * RFC 8707 `resource`: absent is fine; present it must be exactly one value naming this MCP endpoint
     * (a trailing slash is tolerated). Repeated or non-string values are refused instead of ignored.
     */
    public static function resourceValid(mixed $resource): bool
    {
        if ($resource === null || $resource === '') {
            return true;
        }

        return is_string($resource) && rtrim($resource, '/') === self::issuer();
    }

    /** Admin setting: e-mail the user when a new agent connects (default on). */
    public static function notifyOnConnect(): bool
    {
        return (bool) self::setting('notify_on_connect', true);
    }

    public static function enabled(): bool
    {
        return (bool) self::setting('enabled', true);
    }

    /** @return 'all'|'listed'|'admins' */
    public static function accessMode(): string
    {
        $mode = (string) self::setting('access_mode', 'admins');

        return in_array($mode, ['all', 'listed', 'admins'], true) ? $mode : 'admins';
    }

    /** @return list<string> lower-cased usernames and e-mail addresses */
    public static function allowedUsers(): array
    {
        $raw = (string) self::setting('allowed_users', '');
        $parts = preg_split('/[\s,;]+/', mb_strtolower($raw), -1, PREG_SPLIT_NO_EMPTY);

        return $parts === false ? [] : array_values(array_unique($parts));
    }

    public static function accessTokenTtl(): int
    {
        return self::clamp(self::setting('access_token_ttl', 3600), 300, 86400, 3600);
    }

    public static function refreshTokenTtlDays(): int
    {
        return self::clamp(self::setting('refresh_token_ttl_days', 30), 1, 365, 30);
    }

    public static function maxConnectionsPerUser(): int
    {
        return self::clamp(self::setting('max_connections_per_user', 10), 1, 100, 10);
    }

    private static function clamp(mixed $value, int $min, int $max, int $default): int
    {
        if (! is_numeric($value)) {
            return $default;
        }

        return max($min, min($max, (int) $value));
    }

    private static function setting(string $key, mixed $default): mixed
    {
        try {
            $definition = app(ExtensionSettingsRegistry::class)->get(self::EXTENSION_ID);

            return $definition === null ? $default : ($definition->get($key) ?? $default);
        } catch (Throwable) {
            // Unknown key (core has not defined it yet) or a storage problem: use the default.
            return $default;
        }
    }
}
