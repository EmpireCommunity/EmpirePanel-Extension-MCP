<?php

declare(strict_types=1);

namespace EmpireMcp\Http\Controllers;

use EmpireMcp\OAuth\OAuthConfig;
use EmpireMcp\OAuth\RespondsWithOAuth;
use Illuminate\Http\JsonResponse;
use Illuminate\Routing\Controller;

/** RFC 9728 protected resource metadata and RFC 8414 / OIDC discovery documents. */
final class OAuthMetadataController extends Controller
{
    use RespondsWithOAuth;

    public function protectedResource(): JsonResponse
    {
        $issuer = OAuthConfig::issuer();

        return $this->oauthJson([
            'resource' => $issuer,
            'authorization_servers' => [$issuer],
            'bearer_methods_supported' => ['header'],
            'scopes_supported' => [OAuthConfig::SCOPE],
            'resource_name' => (string) config('app.name', 'Pterodactyl'),
        ]);
    }

    public function authorizationServer(): JsonResponse
    {
        $issuer = OAuthConfig::issuer();

        return $this->oauthJson([
            'issuer' => $issuer,
            'authorization_endpoint' => $issuer.'/oauth/authorize',
            'token_endpoint' => $issuer.'/oauth/token',
            'registration_endpoint' => $issuer.'/oauth/register',
            'revocation_endpoint' => $issuer.'/oauth/revoke',
            'response_types_supported' => ['code'],
            'response_modes_supported' => ['query'],
            'grant_types_supported' => ['authorization_code', 'refresh_token'],
            'code_challenge_methods_supported' => ['S256'],
            'token_endpoint_auth_methods_supported' => ['none'],
            'revocation_endpoint_auth_methods_supported' => ['none'],
            'scopes_supported' => [OAuthConfig::SCOPE],
            // RFC 9207: every authorization response (errors too) carries iss.
            'authorization_response_iss_parameter_supported' => true,
        ]);
    }
}
