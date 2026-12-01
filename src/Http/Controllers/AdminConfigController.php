<?php

declare(strict_types=1);

namespace EmpireMcp\Http\Controllers;

use EmpireMcp\Support\Settings;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Pterodactyl\Http\Controllers\Api\Admin\AdminApiController;

/**
 * Admin API: `GET|PUT /api/admin/extensions/empire-mcp/config` (SPEC §5.4). The route group already
 * requires a root administrator.
 */
class AdminConfigController extends AdminApiController
{
    public function __construct(private readonly Settings $settings) {}

    public function show(): JsonResponse
    {
        return $this->respond();
    }

    public function update(Request $request): JsonResponse
    {
        $input = $request->json()->all();
        // Accept both a flat object and `{ "settings": { ... } }`.
        if (isset($input['settings']) && is_array($input['settings'])) {
            $input = $input['settings'];
        }

        $this->settings->update($input);

        return $this->respond();
    }

    private function respond(): JsonResponse
    {
        return new JsonResponse([
            'settings' => $this->settings->all(),
            'groups' => Settings::GROUPS,
            'levels' => Settings::LEVELS,
            'access_modes' => Settings::ACCESS_MODES,
        ], 200, ['Cache-Control' => 'no-store']);
    }
}
