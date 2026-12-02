<?php

declare(strict_types=1);

namespace EmpireMcp\Http\Controllers;

use EmpireMcp\Mcp\Audit;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Pterodactyl\Http\Controllers\Api\Client\ClientApiController;

/**
 * Client API: `GET /api/client/extensions/empire-mcp/audit` — the user's latest 50 MCP actions.
 */
class AccountAuditController extends ClientApiController
{
    public const int LIMIT = 50;

    public function index(Request $request): JsonResponse
    {
        $user = $this->authenticatedUser($request);

        $rows = Audit::query()
            ->where('user_id', $user->id)
            ->orderByDesc('id')
            ->limit(self::LIMIT)
            ->get()
            ->map(fn (Audit $a): array => [
                'id' => $a->id,
                'tool' => $a->tool,
                'server' => $a->server,
                'success' => $a->success,
                'error' => $a->error,
                'created_at' => $a->created_at?->toIso8601String(),
            ])
            ->values()
            ->all();

        return new JsonResponse(['data' => $rows], 200, ['Cache-Control' => 'no-store']);
    }
}
