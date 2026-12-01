<?php

declare(strict_types=1);

namespace EmpireMcp\Http\Controllers;

use EmpireMcp\Support\Locale;
use EmpireMcp\Support\Policy;
use EmpireMcp\Support\Settings;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Pterodactyl\Http\Controllers\Api\Client\ClientApiController;
use Pterodactyl\Models\Server;
use Pterodactyl\Models\User;

/**
 * Client API: `GET /api/client/extensions/empire-mcp/state` and `PUT .../prefs` (SPEC §5.3).
 */
class AccountPrefsController extends ClientApiController
{
    public function __construct(private readonly Settings $settings) {}

    public function state(Request $request): JsonResponse
    {
        $user = $this->authenticatedUser($request);
        $locale = Locale::resolve($user->language);
        $policy = new Policy($user, $this->settings, $locale);
        $reason = $policy->adminDenial();

        $servers = $user->accessibleServers()->setEagerLoads([])->orderBy('servers.name')->limit(500)->get()
            ->map(fn (Server $s): array => ['identifier' => $s->uuidShort, 'name' => $s->name, 'owner' => $s->owner_id === $user->id])
            ->values()->all();

        $mcpUrl = rtrim((string) config('app.url'), '/').'/mcp';
        $serverName = $this->settings->string('server_name');

        return $this->respond([
            'allowed' => $reason === null,
            'reason' => $reason,
            'admin' => [
                'max_level' => $this->settings->maxLevel(),
                'enabled_groups' => $this->settings->enabledGroups(),
                'server_name' => $serverName,
                'accept_api_keys' => $this->settings->bool('accept_api_keys'),
            ],
        ] + $this->prefsPayload($user) + [
            'servers' => $servers,
            'mcp_url' => $mcpUrl,
            'prompt' => Locale::t('account.prompt', ['server_name' => $serverName, 'mcp_url' => $mcpUrl], $locale),
        ]);
    }

    public function update(Request $request): JsonResponse
    {
        $user = $this->authenticatedUser($request);

        $data = $request->validate([
            'enabled' => ['sometimes', 'boolean'],
            'all_servers' => ['sometimes', 'boolean'],
            'servers' => ['sometimes', 'array', 'max:1000'],
            'servers.*' => ['string', 'regex:/^[a-fA-F0-9]{8}$/'],
            'level' => ['sometimes', Rule::in(Settings::LEVELS)],
            'groups' => ['sometimes', 'array', 'max:50'],
            'groups.*' => ['string', Rule::in(Settings::GROUPS)],
        ]);

        if (isset($data['servers'])) {
            $data['servers'] = array_values(array_unique(array_map('strtolower', $data['servers'])));
            $this->assertServersAccessible($user, $data['servers']);
        }
        foreach (['enabled', 'all_servers'] as $flag) {
            if (array_key_exists($flag, $data)) {
                $data[$flag] = (bool) $data[$flag];
            }
        }

        $this->settings->savePrefs($user, $data);

        return $this->respond($this->prefsPayload($user));
    }

    /** @return array{prefs: array, effective: array} */
    private function prefsPayload(User $user): array
    {
        $prefs = $this->settings->prefs($user);

        return ['prefs' => $prefs, 'effective' => $this->settings->effective($prefs)];
    }

    /** @param list<string> $identifiers */
    private function assertServersAccessible(User $user, array $identifiers): void
    {
        if ($identifiers === []) {
            return;
        }

        $known = $user->root_admin
            ? Server::query()->whereIn('uuidShort', $identifiers)->pluck('uuidShort')->all()
            : $user->accessibleServers()->whereIn('servers.uuidShort', $identifiers)->pluck('servers.uuidShort')->all();

        if (count(array_diff($identifiers, array_map('strtolower', $known))) > 0) {
            throw ValidationException::withMessages([
                'servers' => [Locale::t('account.invalid_servers', [], Locale::resolve($user->language))],
            ]);
        }
    }

    private function respond(array $data): JsonResponse
    {
        return new JsonResponse($data, 200, ['Cache-Control' => 'no-store']);
    }
}
