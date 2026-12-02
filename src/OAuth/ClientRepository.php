<?php

declare(strict_types=1);

namespace EmpireMcp\OAuth;

use Illuminate\Support\Facades\DB;

/** Dynamically registered (public) OAuth clients. */
final class ClientRepository
{
    public const TABLE = 'ext_empire_mcp_clients';

    public const MAX_CLIENTS = 10000;

    /** @return object{id: string, client_name: string, redirect_uris: string}|null */
    public static function find(string $clientId): ?object
    {
        if (preg_match('/^[A-Za-z0-9]{32}$/', $clientId) !== 1) {
            return null;
        }

        return DB::table(self::TABLE)->where('id', $clientId)->first();
    }

    /** @return list<string> */
    public static function redirectUris(object $client): array
    {
        $decoded = json_decode((string) $client->redirect_uris, true);

        return is_array($decoded) ? array_values(array_filter($decoded, 'is_string')) : [];
    }

    /**
     * Registers a client. Public clients carry no secret, so an identical registration (same
     * name and redirect URIs) simply gets the existing client back instead of a new row.
     *
     * @param  list<string>  $redirectUris
     */
    public static function register(string $name, array $redirectUris): string
    {
        $encoded = json_encode($redirectUris, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);

        $existing = DB::table(self::TABLE)->where('client_name', $name)->where('redirect_uris', $encoded)->value('id');
        if (is_string($existing)) {
            // Never-used clients are purged 2 days after creation (Pruner): registering again starts that clock over.
            DB::table(self::TABLE)->where('id', $existing)->whereNull('last_used_at')->update(['created_at' => now()]);

            return $existing;
        }

        $id = Tokens::random(24); // 32 url-safe characters
        $id = substr(str_replace(['-', '_'], ['a', 'b'], $id), 0, 32);
        DB::table(self::TABLE)->insert([
            'id' => $id,
            'client_name' => $name,
            'redirect_uris' => $encoded,
            'created_at' => now(),
            'last_used_at' => null,
        ]);

        return $id;
    }

    public static function touch(string $clientId): void
    {
        DB::table(self::TABLE)->where('id', $clientId)->update(['last_used_at' => now()]);
    }
}
