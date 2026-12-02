<?php

declare(strict_types=1);

namespace EmpireMcp\Http\Controllers;

use EmpireMcp\Mcp\Audit;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;
use Pterodactyl\Http\Controllers\Api\Admin\AdminApiController;

/**
 * Admin API: `GET /api/admin/extensions/empire-mcp/overview` — MCP usage of the last 30 days.
 */
class AdminOverviewController extends AdminApiController
{
    public const int DAYS = 30;

    public function show(): JsonResponse
    {
        $since = now()->subDays(self::DAYS)->startOfDay();
        $base = fn () => Audit::query()->where('ext_empire_mcp_audit.created_at', '>=', $since);

        $perDay = $base()
            ->select([DB::raw('DATE(created_at) as day'), DB::raw('COUNT(*) as total'), DB::raw('SUM(CASE WHEN success THEN 0 ELSE 1 END) as errors')])
            ->groupBy('day')->orderBy('day')->get()
            ->map(fn ($r): array => ['date' => (string) $r->day, 'total' => (int) $r->total, 'errors' => (int) $r->errors])
            ->values()->all();

        $perTool = $base()
            ->select(['tool', DB::raw('COUNT(*) as total'), DB::raw('SUM(CASE WHEN success THEN 0 ELSE 1 END) as errors')])
            ->groupBy('tool')->orderByDesc('total')->limit(60)->get()
            ->map(fn ($r): array => ['tool' => $r->tool, 'total' => (int) $r->total, 'errors' => (int) $r->errors])
            ->values()->all();

        $perUser = $base()
            ->join('users', 'users.id', '=', 'ext_empire_mcp_audit.user_id')
            ->select(['users.id as user_id', 'users.username', DB::raw('COUNT(*) as total'), DB::raw('MAX(ext_empire_mcp_audit.created_at) as last_used_at')])
            ->groupBy('users.id', 'users.username')->orderByDesc('total')->limit(50)->get()
            ->map(fn ($r): array => ['user_id' => (int) $r->user_id, 'username' => $r->username, 'total' => (int) $r->total, 'last_used_at' => $r->last_used_at])
            ->values()->all();

        $totals = $base()->select([DB::raw('COUNT(*) as total'), DB::raw('SUM(CASE WHEN success THEN 0 ELSE 1 END) as errors'), DB::raw('COUNT(DISTINCT user_id) as users')])->first();

        return new JsonResponse([
            'days' => self::DAYS,
            'totals' => [
                'calls' => (int) ($totals->total ?? 0),
                'errors' => (int) ($totals->errors ?? 0),
                'active_users' => (int) ($totals->users ?? 0),
            ],
            'per_day' => $perDay,
            'per_tool' => $perTool,
            'per_user' => $perUser,
        ], 200, ['Cache-Control' => 'no-store']);
    }
}
