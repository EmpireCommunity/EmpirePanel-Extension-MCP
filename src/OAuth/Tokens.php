<?php

declare(strict_types=1);

namespace EmpireMcp\OAuth;

/** Opaque token generation and hashing. Plaintext tokens are never stored. */
final class Tokens
{
    public const ACCESS_PREFIX = 'emcp_at_';

    public const REFRESH_PREFIX = 'emcp_rt_';

    /** 256 bits of randomness, base64url, with a recognisable prefix. */
    public static function generate(string $prefix): string
    {
        return $prefix.self::random(32);
    }

    public static function random(int $bytes): string
    {
        return rtrim(strtr(base64_encode(random_bytes($bytes)), '+/', '-_'), '=');
    }

    public static function hash(string $token): string
    {
        return hash('sha256', $token);
    }

    /** RFC 7636 S256: BASE64URL(SHA256(verifier)) === challenge. */
    public static function pkceMatches(string $verifier, string $challenge): bool
    {
        $computed = rtrim(strtr(base64_encode(hash('sha256', $verifier, true)), '+/', '-_'), '=');

        return hash_equals($challenge, $computed);
    }

    /** RFC 7636 §4.1: 43–128 characters from the unreserved set. */
    public static function validPkceString(string $value): bool
    {
        return preg_match('/^[A-Za-z0-9\-._~]{43,128}$/', $value) === 1;
    }
}
