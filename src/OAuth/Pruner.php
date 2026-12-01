<?php

declare(strict_types=1);

namespace EmpireMcp\OAuth;

use Illuminate\Support\Facades\DB;

/** Housekeeping: stale clients, spent tokens and connections whose refresh window lapsed. */
final class Pruner
{
    public static function run(): void
    {
        $now = now();

        DB::table(TokenService::TABLE)
            ->where(function ($query) use ($now): void {
                $query->where('type', 'access')->where('expires_at', '<', $now->copy()->subDay());
            })
            ->orWhere(function ($query) use ($now): void {
                $query->where('type', 'refresh')->whereNotNull('revoked_at')->where('revoked_at', '<', $now->copy()->subDays(30));
            })
            ->orWhere(function ($query) use ($now): void {
                $query->where('type', 'refresh')->whereNull('revoked_at')->where('expires_at', '<', $now->copy()->subDay());
            })
            ->delete();

        // Connections with no usable refresh token left can never be used again: remove them and their keys.
        $dead = DB::table(ConnectionManager::TABLE.' as c')
            ->where('c.created_at', '<', $now->copy()->subHour())
            ->whereNotExists(function ($query) use ($now): void {
                $query->selectRaw('1')->from(TokenService::TABLE.' as t')
                    ->whereColumn('t.connection_id', 'c.id')
                    ->where('t.type', 'refresh')
                    ->whereNull('t.revoked_at')
                    ->where('t.expires_at', '>', $now);
            })
            ->pluck('c.id');
        foreach ($dead as $id) {
            ConnectionManager::revoke((int) $id);
        }

        // No table aliases in a DELETE (MariaDB/MySQL grammar differences).
        $clients = ClientRepository::TABLE;
        $connections = ConnectionManager::TABLE;
        // Registration is open, so a client nobody ever sent through authorize (last_used_at is set there) and
        // that has no connection goes after 2 days. (Rule from pandadevv/panel-mcp, MIT.)
        DB::table($clients)
            ->whereNull("{$clients}.last_used_at")
            ->where("{$clients}.created_at", '<', $now->copy()->subDays(2))
            ->whereNotExists(function ($query) use ($clients, $connections): void {
                $query->selectRaw('1')->from($connections)->whereColumn("{$connections}.client_id", "{$clients}.id");
            })
            ->delete();
        DB::table($clients)
            ->whereRaw("COALESCE({$clients}.last_used_at, {$clients}.created_at) < ?", [$now->copy()->subDays(30)])
            ->whereNotExists(function ($query) use ($clients, $connections): void {
                $query->selectRaw('1')->from($connections)->whereColumn("{$connections}.client_id", "{$clients}.id");
            })
            ->delete();
    }
}
