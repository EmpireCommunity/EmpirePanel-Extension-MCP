<?php

declare(strict_types=1);

namespace EmpireMcp\OAuth;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Throwable;

/** Turns an OAuth access token presented on /mcp into the user's loopback API key (docs/SPEC.md §5.1). */
final class TokenResolver
{
    /** Static so both `TokenResolver::resolve($t)` and `app(TokenResolver::class)->resolve($t)` work. */
    public static function resolve(string $bearer): ?ResolvedAccess
    {
        if (! str_starts_with($bearer, Tokens::ACCESS_PREFIX) || strlen($bearer) > 200) {
            return null;
        }
        $hash = Tokens::hash($bearer);

        $row = DB::table(TokenService::TABLE.' as t')
            ->join(ConnectionManager::TABLE.' as c', 'c.id', '=', 't.connection_id')
            ->join(ClientRepository::TABLE.' as cl', 'cl.id', '=', 'c.client_id')
            ->where('t.token_hash', $hash)
            ->where('t.type', 'access')
            ->whereNull('t.revoked_at')
            ->where('t.expires_at', '>', now())
            ->whereNull('c.revoked_at')
            ->first(['t.token_hash', 't.connection_id', 'c.user_id', 'c.api_key_secret', 'cl.client_name']);

        if ($row === null || ! hash_equals((string) $row->token_hash, $hash)) {
            return null;
        }

        try {
            $apiKey = Crypt::decryptString((string) $row->api_key_secret);
        } catch (Throwable) {
            return null;
        }
        if ($apiKey === '') {
            return null;
        }

        $connectionId = (int) $row->connection_id;
        self::touch($connectionId);

        return new ResolvedAccess((int) $row->user_id, $apiKey, $connectionId, (string) $row->client_name);
    }

    /** Records last use at most once a minute per connection. */
    private static function touch(int $connectionId): void
    {
        try {
            if (Cache::add('empire-mcp:oauth:touch:'.$connectionId, 1, 60)) {
                DB::table(ConnectionManager::TABLE)->where('id', $connectionId)->update([
                    'last_used_at' => now(),
                    'last_ip' => request()->ip(),
                ]);
            }
        } catch (Throwable) {
            // Bookkeeping must never fail a tool call.
        }
    }
}
