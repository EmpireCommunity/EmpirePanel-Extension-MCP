<?php

declare(strict_types=1);

namespace EmpireMcp\Http\Controllers;

use EmpireMcp\OAuth\AccessGate;
use EmpireMcp\OAuth\ConnectionManager;
use EmpireMcp\OAuth\OAuthConfig;
use EmpireMcp\OAuth\OAuthText;
use EmpireMcp\OAuth\PendingRequests;
use EmpireMcp\OAuth\RedirectUris;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Laravel\Sanctum\TransientToken;
use Pterodactyl\Models\User;

/**
 * Consent screen API (/api/client/extensions/empire-mcp/oauth/requests/{id}...). Approving or
 * denying is only possible from a browser session: a Client API key (which is exactly what an agent
 * holds) must never be able to grant itself, or another client, access.
 */
final class OAuthRequestController extends Controller
{
    public function show(Request $request, string $requestId): JsonResponse
    {
        $user = $this->sessionUser($request);
        $pending = $this->pending($requestId, $user);

        $denial = AccessGate::denial($user);
        $limit = $denial ?? ConnectionManager::limitDenial($user, (string) $pending['client_id']);
        $redirectUri = (string) $pending['redirect_uri'];

        return $this->json([
            'client_name' => $pending['client_name'],
            'redirect_uri' => $redirectUri,
            'redirect_host' => RedirectUris::displayHost($redirectUri),
            'redirect_kind' => RedirectUris::kind($redirectUri),
            'scope' => OAuthConfig::SCOPE,
            'expires_at' => date('c', (int) $pending['expires_at']),
            'allowed' => $denial === null,
            'can_approve' => $limit === null,
            'reason' => $limit,
            'connections' => [
                'used' => ConnectionManager::activeCount($user->id),
                'max' => OAuthConfig::maxConnectionsPerUser(),
            ],
            'reconnect' => ConnectionManager::findActive($user->id, (string) $pending['client_id']) !== null,
        ]);
    }

    public function approve(Request $request, string $requestId): JsonResponse
    {
        $user = $this->sessionUser($request);
        $pending = $this->pending($requestId, $user);

        if (($reason = AccessGate::denial($user)) !== null) {
            abort(403, $reason);
        }
        if (($reason = ConnectionManager::limitDenial($user, (string) $pending['client_id'])) !== null) {
            abort(409, $reason);
        }
        if (! PendingRequests::consume($requestId)) {
            abort(404, OAuthText::t('errors.request_expired', [], $user));
        }

        $code = PendingRequests::issueCode([
            'user_id' => $user->id,
            'client_id' => $pending['client_id'],
            'redirect_uri' => $pending['redirect_uri'],
            'code_challenge' => $pending['code_challenge'],
            'resource' => $pending['resource'] ?? null,
        ]);

        return $this->json(['redirect_to' => RedirectUris::withParams((string) $pending['redirect_uri'], [
            'code' => $code,
            'state' => $pending['state'] ?? null,
        ])]);
    }

    public function deny(Request $request, string $requestId): JsonResponse
    {
        $user = $this->sessionUser($request);
        $pending = $this->pending($requestId, $user);

        if (! PendingRequests::consume($requestId)) {
            abort(404, OAuthText::t('errors.request_expired', [], $user));
        }

        return $this->json(['redirect_to' => RedirectUris::withParams((string) $pending['redirect_uri'], [
            'error' => 'access_denied',
            'error_description' => 'The user denied the request.',
            'state' => $pending['state'] ?? null,
        ])]);
    }

    /** The signed-in user, only when authenticated by the browser session and not by an API key. */
    private function sessionUser(Request $request): User
    {
        $user = $request->user();
        abort_unless($user instanceof User, 401);
        abort_unless($user->currentAccessToken() instanceof TransientToken, 403, OAuthText::t('errors.session_required', [], $user));

        return $user;
    }

    /** @return array<string, mixed> */
    private function pending(string $requestId, User $user): array
    {
        return PendingRequests::get($requestId) ?? abort(404, OAuthText::t('errors.request_expired', [], $user));
    }

    /** @param array<string, mixed> $data */
    private function json(array $data): JsonResponse
    {
        return (new JsonResponse($data))->withHeaders(['Cache-Control' => 'no-store']);
    }
}
