<?php

declare(strict_types=1);

namespace EmpireMcp\OAuth;

/** Validation and matching of OAuth redirect URIs (docs/SPEC.md §5.2, RFC 8252). */
final class RedirectUris
{
    private const LOOPBACK_HOSTS = ['localhost', '127.0.0.1', '[::1]'];

    private const BLOCKED_SCHEMES = [
        'javascript', 'data', 'vbscript', 'file', 'about', 'blob', 'ftp', 'ftps', 'ws', 'wss',
        'mailto', 'tel', 'sms', 'view-source', 'jar', 'resource',
    ];

    /** @return string|null an error description, or null when the URI is acceptable */
    public static function validate(mixed $uri): ?string
    {
        if (! is_string($uri) || $uri === '' || strlen($uri) > 2048) {
            return 'Each redirect URI must be a non-empty string of at most 2048 characters.';
        }
        if (preg_match('/[\x00-\x20\x7f]/', $uri) === 1) {
            return 'A redirect URI must not contain whitespace or control characters.';
        }
        if (str_contains($uri, '#')) {
            return 'A redirect URI must not contain a fragment.';
        }
        // A backslash is a path separator to browsers but part of the host to parse_url, which would let the consent
        // screen show a host the browser never goes to. (Adapted from pandadevv/panel-mcp, MIT.)
        if (str_contains($uri, '\\')) {
            return 'A redirect URI must not contain a backslash.';
        }

        $parts = parse_url($uri);
        if ($parts === false || ! isset($parts['scheme'])) {
            return 'A redirect URI must be an absolute URI.';
        }
        if (isset($parts['user']) || isset($parts['pass'])) {
            return 'A redirect URI must not contain credentials.';
        }

        $scheme = strtolower($parts['scheme']);
        $host = isset($parts['host']) ? strtolower($parts['host']) : '';

        if ($scheme === 'https') {
            // A plain ASCII host name (IDN hosts must be given in punycode), so the consent screen shows exactly
            // where the browser will go. (Adapted from pandadevv/panel-mcp, MIT.)
            return $host !== '' && filter_var($host, FILTER_VALIDATE_DOMAIN, FILTER_FLAG_HOSTNAME) !== false
                ? null
                : 'An https redirect URI must have a plain ASCII host name.';
        }
        if ($scheme === 'http') {
            return in_array($host, self::LOOPBACK_HOSTS, true)
                ? null
                : 'http redirect URIs are only allowed for localhost, 127.0.0.1 and [::1].';
        }
        if (preg_match('/^[a-z][a-z0-9+.\-]*$/', $scheme) !== 1 || in_array($scheme, self::BLOCKED_SCHEMES, true)) {
            return 'This redirect URI scheme is not allowed.';
        }

        return null;
    }

    /** @param list<string> $registered */
    public static function matches(array $registered, string $given): bool
    {
        foreach ($registered as $candidate) {
            if (hash_equals($candidate, $given)) {
                return true;
            }
            // RFC 8252 §7.3: a loopback redirect may use any port.
            if (self::isLoopback($candidate) && self::isLoopback($given) && self::withoutPort($candidate) === self::withoutPort($given)) {
                return true;
            }
        }

        return false;
    }

    public static function isLoopback(string $uri): bool
    {
        $parts = parse_url($uri);

        return $parts !== false
            && strtolower($parts['scheme'] ?? '') === 'http'
            && in_array(strtolower($parts['host'] ?? ''), self::LOOPBACK_HOSTS, true);
    }

    /** 'web' (https), 'loopback' (http on this computer) or 'app' (custom scheme). */
    public static function kind(string $uri): string
    {
        $scheme = strtolower((string) (parse_url($uri, PHP_URL_SCHEME) ?? ''));

        return match (true) {
            $scheme === 'https' => 'web',
            self::isLoopback($uri) => 'loopback',
            default => 'app',
        };
    }

    /** Host shown on the consent screen (for custom schemes the scheme itself when there is no host). */
    public static function displayHost(string $uri): string
    {
        $parts = parse_url($uri);
        if ($parts === false) {
            return '';
        }

        return ($parts['host'] ?? '') !== '' ? $parts['host'] : ($parts['scheme'] ?? '').'://';
    }

    /**
     * An authorization response (success or error) sent back to the client. RFC 9207: every one carries `iss`,
     * which the discovery document announces with authorization_response_iss_parameter_supported.
     *
     * @param array<string, string|null> $params
     */
    public static function response(string $uri, array $params): string
    {
        return self::withParams($uri, $params + ['iss' => OAuthConfig::issuer()]);
    }

    /** @param array<string, string|null> $params */
    public static function withParams(string $uri, array $params): string
    {
        $params = array_filter($params, static fn ($value): bool => $value !== null && $value !== '');

        return $uri.(str_contains($uri, '?') ? '&' : '?').http_build_query($params, '', '&', PHP_QUERY_RFC3986);
    }

    private static function withoutPort(string $uri): string
    {
        $parts = parse_url($uri);

        return strtolower((string) $parts['scheme']).'://'.strtolower((string) $parts['host'])
            .($parts['path'] ?? '').(isset($parts['query']) ? '?'.$parts['query'] : '');
    }
}
