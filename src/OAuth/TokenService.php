<?php

declare(strict_types=1);

namespace EmpireMcp\OAuth;

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Pterodactyl\Models\ApiKey;
use Pterodactyl\Models\User;

/** Issues and rotates access/refresh tokens. Only SHA-256 hashes are stored. */
final class TokenService
{
    public const TABLE = 'ext_empire_mcp_tokens';

    /** A rotated refresh token presented again within this many seconds is a harmless retry, not theft. */
    public const REUSE_GRACE_SECONDS = 10;

    /** @return array<string, mixed> the RFC 6749 token response */
    public static function issue(int $connectionId): array
    {
        $ttl = OAuthConfig::accessTokenTtl();
        $access = Tokens::generate(Tokens::ACCESS_PREFIX);
        $refresh = Tokens::generate(Tokens::REFRESH_PREFIX);
        $now = now();

        DB::table(self::TABLE)->insert([
            [
                'connection_id' => $connectionId,
                'type' => 'access',
                'token_hash' => Tokens::hash($access),
                'expires_at' => $now->copy()->addSeconds($ttl),
                'revoked_at' => null,
                'created_at' => $now,
            ],
            [
                'connection_id' => $connectionId,
                'type' => 'refresh',
                'token_hash' => Tokens::hash($refresh),
                'expires_at' => $now->copy()->addDays(OAuthConfig::refreshTokenTtlDays()),
                'revoked_at' => null,
                'created_at' => $now,
            ],
        ]);
        DB::table(ConnectionManager::TABLE)->where('id', $connectionId)->update(['last_used_at' => $now]);

        return [
            'access_token' => $access,
            'token_type' => 'Bearer',
            'expires_in' => $ttl,
            'refresh_token' => $refresh,
            'scope' => OAuthConfig::SCOPE,
        ];
    }

    /**
     * Rotates a refresh token. Presenting an already-rotated token again (outside the grace window)
     * revokes the whole connection.
     *
     * @return array<string, mixed>
     *
     * @throws OAuthException
     */
    public static function refresh(string $refreshToken, string $clientId): array
    {
        $hash = Tokens::hash($refreshToken);

        $result = DB::transaction(function () use ($hash, $clientId): array {
            $row = DB::table(self::TABLE)->where('token_hash', $hash)->where('type', 'refresh')->lockForUpdate()->first();
            if ($row === null || ! hash_equals((string) $row->token_hash, $hash)) {
                return ['error' => 'Unknown refresh token.'];
            }

            $connection = DB::table(ConnectionManager::TABLE)->where('id', $row->connection_id)->lockForUpdate()->first();
            if ($connection === null || $connection->revoked_at !== null || $connection->client_id !== $clientId) {
                return ['error' => 'The refresh token is not valid for this client.'];
            }

            if ($row->revoked_at !== null) {
                $age = now()->timestamp - Carbon::parse($row->revoked_at)->timestamp;

                return $age > self::REUSE_GRACE_SECONDS
                    ? ['error' => 'The refresh token was already used.', 'reuse' => (int) $connection->id]
                    : ['error' => 'The refresh token was already used.'];
            }
            if (Carbon::parse($row->expires_at)->isPast()) {
                return ['error' => 'The refresh token has expired.'];
            }

            $user = User::query()->find($connection->user_id);
            if ($user === null || AccessGate::denial($user) !== null) {
                return ['error' => 'This account may no longer use AI agent access.'];
            }
            if (! ApiKey::query()->whereKey($connection->api_key_id)->exists()) {
                return ['error' => 'The linked API key no longer exists.', 'reuse' => (int) $connection->id];
            }

            DB::table(self::TABLE)->where('id', $row->id)->update(['revoked_at' => now()]);
            // The access token(s) issued before this refresh stop working as soon as their replacement exists.
            // (Behaviour from pandadevv/panel-mcp OAuthService::refresh(), MIT.)
            DB::table(self::TABLE)->where('connection_id', $connection->id)->where('type', 'access')->whereNull('revoked_at')->update(['revoked_at' => now()]);

            return ['connection' => (int) $connection->id];
        });

        if (isset($result['reuse'])) {
            ConnectionManager::revoke($result['reuse']);
        }
        if (! isset($result['connection'])) {
            throw new OAuthException('invalid_grant', $result['error']);
        }

        return self::issue($result['connection']);
    }
}
