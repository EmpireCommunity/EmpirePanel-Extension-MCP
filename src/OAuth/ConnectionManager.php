<?php

declare(strict_types=1);

namespace EmpireMcp\OAuth;

use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Pterodactyl\Contracts\Api\CreatesAccountApiKeys;
use Pterodactyl\Contracts\Api\DeletesApiKeys;
use Pterodactyl\Exceptions\DisplayException;
use Pterodactyl\Facades\LogTarget;
use Pterodactyl\Models\ApiKey;
use Pterodactyl\Models\User;

/**
 * OAuth connections: one per user and client, each backed by a real panel Client API key so it
 * shows up (and can be deleted) under Account -> API Credentials.
 */
final class ConnectionManager
{
    public const TABLE = 'ext_empire_mcp_connections';

    public const MEMO_PREFIX = 'MCP — ';

    /** The panel allows at most 25 account API keys per user (CreateAccountApiKey). */
    public const PANEL_KEY_LIMIT = 25;

    public static function activeCount(int $userId): int
    {
        return DB::table(self::TABLE)->where('user_id', $userId)->whereNull('revoked_at')->count();
    }

    /** The user's live connection for this client, if the linked panel key still exists. */
    public static function findActive(int $userId, string $clientId): ?object
    {
        return DB::table(self::TABLE)
            ->where('user_id', $userId)
            ->where('client_id', $clientId)
            ->whereNull('revoked_at')
            ->first();
    }

    /** Whether the user can still get a panel API key / one more connection; returns a localized refusal or null. */
    public static function limitDenial(User $user, string $clientId): ?string
    {
        if (self::findActive($user->id, $clientId) !== null) {
            return null; // re-authorizing the same client reuses its connection
        }
        $max = OAuthConfig::maxConnectionsPerUser();
        if (self::activeCount($user->id) >= $max) {
            return OAuthText::t('errors.limit_connections', ['max' => $max], $user);
        }
        if ($user->apiKeys()->count() >= self::PANEL_KEY_LIMIT) {
            return OAuthText::t('errors.limit_keys', [], $user);
        }

        return null;
    }

    /**
     * Returns the id of the user's connection for this client, creating the panel API key and the
     * connection when there is none.
     *
     * @throws OAuthException
     */
    public static function findOrCreate(User $user, string $clientId, string $clientName): int
    {
        return self::ensure($user, $clientId, $clientName)[0];
    }

    /**
     * Like {@see findOrCreate()}, also telling whether the connection is new (false for a reconnect).
     *
     * @return array{0: int, 1: bool} connection id and whether it was just created
     *
     * @throws OAuthException
     */
    public static function ensure(User $user, string $clientId, string $clientName): array
    {
        $existing = self::findActive($user->id, $clientId);
        if ($existing !== null) {
            return [(int) $existing->id, false];
        }
        if (self::limitDenial($user, $clientId) !== null) {
            throw new OAuthException('invalid_grant', 'The connection or API key limit of this account has been reached.');
        }

        [$apiKeyId, $secret] = self::createApiKey($user, $clientName);

        $id = (int) DB::table(self::TABLE)->insertGetId([
            'user_id' => $user->id,
            'client_id' => $clientId,
            'api_key_id' => $apiKeyId,
            'api_key_secret' => Crypt::encryptString($secret),
            'created_at' => now(),
            'last_used_at' => null,
            'last_ip' => null,
            'revoked_at' => null,
        ]);

        return [$id, true];
    }

    /**
     * Revokes a connection: it stops resolving immediately, its tokens are deleted and the linked
     * panel API key is removed (which also deletes the connection row by cascade).
     */
    public static function revoke(int $connectionId): void
    {
        $connection = DB::table(self::TABLE)->where('id', $connectionId)->first();
        if ($connection === null) {
            return;
        }

        DB::table(self::TABLE)->where('id', $connectionId)->update(['revoked_at' => now(), 'api_key_secret' => '']);
        DB::table(TokenService::TABLE)->where('connection_id', $connectionId)->delete();

        $key = ApiKey::query()
            ->where('id', $connection->api_key_id)
            ->where('user_id', $connection->user_id)
            ->where('key_type', ApiKey::TYPE_ACCOUNT)
            ->first();
        if ($key !== null) {
            app(DeletesApiKeys::class)->delete($key);
        }
        DB::table(self::TABLE)->where('id', $connectionId)->delete();
    }

    /**
     * @return array{0: int, 1: string} panel api_keys.id and the full plaintext `ptlc_` token
     *
     * @throws OAuthException
     */
    private static function createApiKey(User $user, string $clientName): array
    {
        $memo = mb_substr(self::MEMO_PREFIX.$clientName, 0, 500);

        try {
            // No browser session here (token endpoint): attribute the activity log entry to the user.
            LogTarget::setActor($user);
            $created = app(CreatesAccountApiKeys::class)->create($user, $memo, null);
        } catch (DisplayException) {
            throw new OAuthException('invalid_grant', 'The API key limit of this account has been reached.');
        } finally {
            LogTarget::reset();
        }

        // The usable token is the key identifier followed by the secret (see the panel's key screen).
        return [$created->accessToken->id, $created->accessToken->identifier.$created->plainTextToken];
    }
}
