<?php

declare(strict_types=1);

namespace EmpireMcp\Http\Controllers;

use EmpireMcp\OAuth\ClientRepository;
use EmpireMcp\OAuth\ConnectionManager;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\DB;

/** All users' OAuth connections for the admin screen (root administrators only, by route middleware). */
final class AdminConnectionsController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $perPage = max(1, min(100, (int) $request->query('per_page', 25)));
        $page = max(1, (int) $request->query('page', 1));
        $filter = $request->query('user');

        $query = DB::table(ConnectionManager::TABLE.' as c')
            ->join(ClientRepository::TABLE.' as cl', 'cl.id', '=', 'c.client_id')
            ->join('users as u', 'u.id', '=', 'c.user_id')
            ->whereNull('c.revoked_at');

        if (is_string($filter) && trim($filter) !== '') {
            $filter = trim($filter);
            $like = '%'.addcslashes($filter, '%_\\').'%';
            $query->where(function ($q) use ($filter, $like): void {
                if (ctype_digit($filter)) {
                    $q->orWhere('u.id', (int) $filter);
                }
                $q->orWhere('u.username', 'like', $like)->orWhere('u.email', 'like', $like);
            });
        }

        $total = (clone $query)->count();
        $rows = $query->orderByDesc('c.created_at')->orderByDesc('c.id')
            ->forPage($page, $perPage)
            ->get(['c.id', 'c.user_id', 'u.username', 'u.email', 'cl.client_name', 'c.created_at', 'c.last_used_at', 'c.last_ip']);

        return (new JsonResponse([
            'data' => $rows->map(static fn (object $row): array => [
                'id' => (int) $row->id,
                'user' => ['id' => (int) $row->user_id, 'username' => $row->username, 'email' => $row->email],
                'client_name' => $row->client_name,
                'created_at' => AccountConnectionsController::iso($row->created_at),
                'last_used_at' => AccountConnectionsController::iso($row->last_used_at),
                'last_ip' => $row->last_ip,
            ])->values()->all(),
            'meta' => [
                'page' => $page,
                'per_page' => $perPage,
                'total' => $total,
                'last_page' => max(1, (int) ceil($total / $perPage)),
            ],
        ]))->withHeaders(['Cache-Control' => 'no-store']);
    }

    public function destroy(int $id): JsonResponse
    {
        abort_unless(DB::table(ConnectionManager::TABLE)->where('id', $id)->exists(), 404, 'Connection not found.');

        ConnectionManager::revoke($id);

        return new JsonResponse([], JsonResponse::HTTP_NO_CONTENT);
    }
}
