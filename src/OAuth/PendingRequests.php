<?php

declare(strict_types=1);

namespace EmpireMcp\OAuth;

use Illuminate\Support\Facades\Cache;

/**
 * Authorization requests waiting for the user's decision on the consent screen, and the
 * short-lived single-use authorization codes issued after approval. Both live in the cache.
 */
final class PendingRequests
{
    public const REQUEST_TTL = 600;

    public const CODE_TTL = 60;

    private const PREFIX = 'empire-mcp:oauth:';

    /** @param array<string, mixed> $data */
    public static function create(array $data): string
    {
        $id = substr(str_replace(['-', '_'], ['a', 'b'], Tokens::random(32)), 0, 40);
        Cache::put(self::PREFIX.'req:'.$id, $data + ['expires_at' => now()->addSeconds(self::REQUEST_TTL)->timestamp], self::REQUEST_TTL);

        return $id;
    }

    /** @return array<string, mixed>|null */
    public static function get(string $id): ?array
    {
        if (preg_match('/^[A-Za-z0-9]{40}$/', $id) !== 1) {
            return null;
        }
        $data = Cache::get(self::PREFIX.'req:'.$id);

        return is_array($data) ? $data : null;
    }

    /** Takes the request out of the cache; false when another call already did. */
    public static function consume(string $id): bool
    {
        return Cache::pull(self::PREFIX.'req:'.$id) !== null;
    }

    /** @param array<string, mixed> $payload */
    public static function issueCode(array $payload): string
    {
        $code = Tokens::random(32);
        Cache::put(self::PREFIX.'code:'.Tokens::hash($code), $payload, self::CODE_TTL);

        return $code;
    }

    /**
     * Redeems a code exactly once. A second attempt inside the code's lifetime is a replay:
     * the connection created by the first redemption (if any) is returned so the caller can
     * revoke it.
     *
     * @return array{payload: array<string, mixed>|null, replay_connection: int|null}
     */
    public static function redeemCode(string $code): array
    {
        $key = self::PREFIX.'code:'.Tokens::hash($code);
        $payload = Cache::get($key);
        if (! is_array($payload)) {
            return ['payload' => null, 'replay_connection' => null];
        }

        // Cache::add is atomic: only the first caller wins.
        if (! Cache::add($key.':used', 1, self::CODE_TTL * 2)) {
            $connection = Cache::get($key.':used');

            return ['payload' => null, 'replay_connection' => is_int($connection) ? $connection : null];
        }

        return ['payload' => $payload, 'replay_connection' => null];
    }

    /** Remembers which connection a redeemed code produced, for replay detection. */
    public static function markCodeConnection(string $code, int $connectionId): void
    {
        Cache::put(self::PREFIX.'code:'.Tokens::hash($code).':used', $connectionId, self::CODE_TTL * 2);
    }
}
