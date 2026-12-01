<?php

declare(strict_types=1);

namespace EmpireMcp\Http\Controllers;

use EmpireMcp\OAuth\ClientRepository;
use EmpireMcp\OAuth\ConnectionManager;
use EmpireMcp\OAuth\OAuthText;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Pterodactyl\Models\User;

/** The signed-in user's own OAuth connections (Account -> AI Agent). */
final class AccountConnectionsController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $user = $this->user($request);

        $rows = DB::table(ConnectionManager::TABLE.' as c')
            ->join(ClientRepository::TABLE.' as cl', 'cl.id', '=', 'c.client_id')
            ->where('c.user_id', $user->id)
            ->whereNull('c.revoked_at')
            ->orderByDesc('c.created_at')
            ->orderByDesc('c.id')
            ->get(['c.id', 'cl.client_name', 'c.created_at', 'c.last_used_at', 'c.last_ip']);

        return (new JsonResponse($rows->map(static fn (object $row): array => [
            'id' => (int) $row->id,
            'client_name' => $row->client_name,
            'created_at' => self::iso($row->created_at),
            'last_used_at' => self::iso($row->last_used_at),
            'last_ip' => $row->last_ip,
        ])->values()->all()))->withHeaders(['Cache-Control' => 'no-store']);
    }

    public function destroy(Request $request, int $id): JsonResponse
    {
        $user = $this->user($request);

        $exists = DB::table(ConnectionManager::TABLE)->where('id', $id)->where('user_id', $user->id)->exists();
        abort_unless($exists, 404, OAuthText::t('errors.connection_not_found', [], $user));

        ConnectionManager::revoke($id);

        return new JsonResponse([], JsonResponse::HTTP_NO_CONTENT);
    }

    private function user(Request $request): User
    {
        $user = $request->user();
        abort_unless($user instanceof User, 401);

        return $user;
    }

    public static function iso(mixed $value): ?string
    {
        return $value === null ? null : Carbon::parse($value)->toIso8601String();
    }
}
