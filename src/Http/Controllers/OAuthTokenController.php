<?php

declare(strict_types=1);

namespace EmpireMcp\Http\Controllers;

use EmpireMcp\OAuth\AccessGate;
use EmpireMcp\OAuth\ClientRepository;
use EmpireMcp\OAuth\ConnectionManager;
use EmpireMcp\OAuth\ConnectionNotifier;
use EmpireMcp\OAuth\OAuthConfig;
use EmpireMcp\OAuth\OAuthException;
use EmpireMcp\OAuth\PendingRequests;
use EmpireMcp\OAuth\RespondsWithOAuth;
use EmpireMcp\OAuth\TokenService;
use EmpireMcp\OAuth\Tokens;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Pterodactyl\Models\User;

/** POST /mcp/oauth/token: authorization_code (PKCE) and rotating refresh_token grants. */
final class OAuthTokenController extends Controller
{
    use RespondsWithOAuth;

    public function __invoke(Request $request): JsonResponse
    {
        if (($limited = $this->throttled($request, 'token', 60)) !== null) {
            return $limited;
        }
        if (! OAuthConfig::enabled()) {
            return $this->oauthError('server_error', 'AI agent access is turned off on this panel.', 503);
        }

        $input = $this->oauthInput($request);
        $get = static fn (string $key): string => is_string($input[$key] ?? null) ? $input[$key] : '';

        try {
            $client = ClientRepository::find($get('client_id'));
            if ($client === null) {
                throw new OAuthException('invalid_client', 'Unknown client_id. Register the client first.');
            }

            // RFC 8707: one value naming this endpoint, or none. A repeated/array value is refused, not ignored.
            if (! OAuthConfig::resourceValid($input['resource'] ?? null)) {
                throw new OAuthException('invalid_target', 'The resource parameter must be '.OAuthConfig::issuer().'.');
            }

            $tokens = match ($get('grant_type')) {
                'authorization_code' => $this->authorizationCode($get, $client),
                'refresh_token' => $this->refreshToken($get, $client),
                '' => throw new OAuthException('invalid_request', 'grant_type is required.'),
                default => throw new OAuthException('unsupported_grant_type', 'Supported grant types: authorization_code, refresh_token.'),
            };
        } catch (OAuthException $e) {
            return $this->oauthError($e->error, $e->getMessage(), $e->status);
        }

        return $this->oauthJson($tokens);
    }

    /**
     * @param  callable(string): string  $get
     * @return array<string, mixed>
     *
     * @throws OAuthException
     */
    private function authorizationCode(callable $get, object $client): array
    {
        $code = $get('code');
        $verifier = $get('code_verifier');
        if ($code === '' || strlen($code) > 200) {
            throw new OAuthException('invalid_request', 'code is required.');
        }
        if (! Tokens::validPkceString($verifier)) {
            throw new OAuthException('invalid_request', 'A valid code_verifier is required.');
        }

        // The code is burned by the first attempt, whatever happens next.
        $redeemed = PendingRequests::redeemCode($code);
        if ($redeemed['replay_connection'] !== null) {
            ConnectionManager::revoke($redeemed['replay_connection']);
        }
        $payload = $redeemed['payload'];
        if ($payload === null) {
            throw new OAuthException('invalid_grant', 'The authorization code is invalid, expired or was already used.');
        }

        if (($payload['client_id'] ?? null) !== $client->id) {
            throw new OAuthException('invalid_grant', 'The authorization code was issued to another client.');
        }
        $redirectUri = $get('redirect_uri');
        if ($redirectUri !== '' && ! hash_equals((string) $payload['redirect_uri'], $redirectUri)) {
            throw new OAuthException('invalid_grant', 'redirect_uri does not match the authorization request.');
        }
        if (! Tokens::pkceMatches($verifier, (string) $payload['code_challenge'])) {
            throw new OAuthException('invalid_grant', 'PKCE verification failed.');
        }

        $user = User::query()->find($payload['user_id'] ?? 0);
        if ($user === null || AccessGate::denial($user) !== null) {
            throw new OAuthException('invalid_grant', 'This account may not use AI agent access.');
        }

        [$connectionId, $created] = ConnectionManager::ensure($user, (string) $client->id, (string) $client->client_name);
        PendingRequests::markCodeConnection($code, $connectionId);
        $tokens = TokenService::issue($connectionId);

        // A reconnect of a known agent is not news; a new one is. Never lets a mail problem fail the exchange.
        if ($created) {
            ConnectionNotifier::newConnection($user, (string) $client->client_name);
        }

        return $tokens;
    }

    /**
     * @param  callable(string): string  $get
     * @return array<string, mixed>
     *
     * @throws OAuthException
     */
    private function refreshToken(callable $get, object $client): array
    {
        $refreshToken = $get('refresh_token');
        if ($refreshToken === '' || strlen($refreshToken) > 200) {
            throw new OAuthException('invalid_request', 'refresh_token is required.');
        }
        $scope = trim($get('scope'));
        if ($scope !== '' && array_diff(preg_split('/\s+/', $scope) ?: [], [OAuthConfig::SCOPE]) !== []) {
            throw new OAuthException('invalid_scope', 'Only the "mcp" scope is available.');
        }

        return TokenService::refresh($refreshToken, (string) $client->id);
    }
}
