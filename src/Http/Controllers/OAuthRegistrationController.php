<?php

declare(strict_types=1);

namespace EmpireMcp\Http\Controllers;

use EmpireMcp\OAuth\ClientRepository;
use EmpireMcp\OAuth\OAuthConfig;
use EmpireMcp\OAuth\Pruner;
use EmpireMcp\OAuth\RedirectUris;
use EmpireMcp\OAuth\RespondsWithOAuth;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\DB;
use Throwable;

/** RFC 7591 dynamic client registration for public clients. */
final class OAuthRegistrationController extends Controller
{
    use RespondsWithOAuth;

    private const MAX_REDIRECT_URIS = 10;

    public function store(Request $request): JsonResponse
    {
        if (($limited = $this->throttled($request, 'register', 20)) !== null) {
            return $limited;
        }
        if (! OAuthConfig::enabled()) {
            return $this->oauthError('temporarily_unavailable', 'AI agent access is turned off on this panel.', 503);
        }

        $input = $this->oauthInput($request);

        $uris = $input['redirect_uris'] ?? null;
        if (! is_array($uris) || $uris === [] || ! array_is_list($uris) || count($uris) > self::MAX_REDIRECT_URIS) {
            return $this->oauthError('invalid_redirect_uri', 'redirect_uris must be a list of 1 to '.self::MAX_REDIRECT_URIS.' URIs.');
        }
        foreach ($uris as $uri) {
            if (($problem = RedirectUris::validate($uri)) !== null) {
                return $this->oauthError('invalid_redirect_uri', $problem);
            }
        }
        $uris = array_values(array_unique($uris));

        $method = $input['token_endpoint_auth_method'] ?? 'none';
        if ($method !== 'none') {
            return $this->oauthError('invalid_client_metadata', 'Only public clients are supported: token_endpoint_auth_method must be "none".');
        }
        foreach (['grant_types' => ['authorization_code', 'refresh_token'], 'response_types' => ['code']] as $field => $allowed) {
            $given = $input[$field] ?? null;
            if ($given !== null && (! is_array($given) || array_diff($given, $allowed) !== [])) {
                return $this->oauthError('invalid_client_metadata', "Unsupported value in {$field}.");
            }
        }

        $name = $input['client_name'] ?? 'MCP client';
        if (! is_string($name)) {
            return $this->oauthError('invalid_client_metadata', 'client_name must be a string.');
        }
        if (mb_strlen($name) > 100) {
            return $this->oauthError('invalid_client_metadata', 'client_name must be at most 100 characters.');
        }
        // The name is shown on the consent screen, in the e-mail and as the API key memo, and a client picks it
        // freely: keep letters, digits, spaces and . _ ( ) - only, so it cannot carry links, markup or fake prompts.
        // (Charset adapted from pandadevv/panel-mcp, MIT.)
        $name = preg_replace('/[^\p{L}\p{N} ._()\-]+/u', '', $name);
        if ($name === null) {
            return $this->oauthError('invalid_client_metadata', 'client_name must be valid UTF-8.');
        }
        $name = trim(preg_replace('/ {2,}/', ' ', $name) ?? $name);
        if ($name === '') {
            $name = 'MCP client';
        }

        // Open registration: when the table is full, forget the clients nobody ever used before refusing.
        if (DB::table(ClientRepository::TABLE)->count() >= ClientRepository::MAX_CLIENTS) {
            Pruner::run();
        }
        if (DB::table(ClientRepository::TABLE)->count() >= ClientRepository::MAX_CLIENTS) {
            return $this->oauthError('temporarily_unavailable', 'Too many registered clients, try again later.', 503);
        }

        $clientId = ClientRepository::register($name, $uris);

        // Opportunistic housekeeping (also runs daily from the scheduler).
        if (random_int(1, 100) === 1) {
            try {
                Pruner::run();
            } catch (Throwable) {
                // never fail a registration because of cleanup
            }
        }

        return $this->oauthJson([
            'client_id' => $clientId,
            'client_id_issued_at' => time(),
            'client_name' => $name,
            'redirect_uris' => $uris,
            'token_endpoint_auth_method' => 'none',
            'grant_types' => ['authorization_code', 'refresh_token'],
            'response_types' => ['code'],
            'scope' => OAuthConfig::SCOPE,
        ], 201);
    }
}
