<?php

declare(strict_types=1);

namespace EmpireMcp\Http\Controllers;

use EmpireMcp\OAuth\ClientRepository;
use EmpireMcp\OAuth\OAuthConfig;
use EmpireMcp\OAuth\PendingRequests;
use EmpireMcp\OAuth\RedirectUris;
use EmpireMcp\OAuth\Tokens;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Routing\Controller;

/**
 * GET /mcp/oauth/authorize: validates the request, parks it in the cache and sends the browser to
 * the panel's consent screen (/account/mcp/authorize/{id}), which needs a signed-in panel session.
 */
final class OAuthAuthorizeController extends Controller
{
    public function __invoke(Request $request): Response|RedirectResponse
    {
        $clientId = $this->param($request, 'client_id');
        $client = ClientRepository::find($clientId);
        if ($client === null) {
            return $this->errorPage(trans('ext-empire-mcp::oauth.page.invalid_client'));
        }

        // Until the redirect URI is verified against the registration, errors must not redirect.
        $registered = ClientRepository::redirectUris($client);
        $redirectUri = $this->param($request, 'redirect_uri');
        if ($redirectUri === '' && count($registered) === 1) {
            $redirectUri = $registered[0];
        }
        if ($redirectUri === '' || RedirectUris::validate($redirectUri) !== null || ! RedirectUris::matches($registered, $redirectUri)) {
            return $this->errorPage(trans('ext-empire-mcp::oauth.page.invalid_redirect'));
        }

        $state = $this->param($request, 'state');
        if (strlen($state) > 1024) {
            return $this->errorPage(trans('ext-empire-mcp::oauth.page.invalid_redirect'));
        }
        $fail = fn (string $error, string $description): RedirectResponse => $this->redirectAway(
            RedirectUris::withParams($redirectUri, ['error' => $error, 'error_description' => $description, 'state' => $state])
        );

        if (! OAuthConfig::enabled()) {
            return $fail('temporarily_unavailable', 'AI agent access is turned off on this panel.');
        }
        if ($this->param($request, 'response_type') !== 'code') {
            return $fail('unsupported_response_type', 'Only response_type=code is supported.');
        }
        $challenge = $this->param($request, 'code_challenge');
        if ($challenge === '' || ! Tokens::validPkceString($challenge)) {
            return $fail('invalid_request', 'A valid PKCE code_challenge is required.');
        }
        if ($this->param($request, 'code_challenge_method') !== 'S256') {
            return $fail('invalid_request', 'code_challenge_method must be S256.');
        }
        $resource = $this->param($request, 'resource');
        if ($resource !== '' && rtrim($resource, '/') !== OAuthConfig::issuer()) {
            return $fail('invalid_target', 'The resource parameter must be '.OAuthConfig::issuer().'.');
        }

        ClientRepository::touch($clientId);
        $id = PendingRequests::create([
            'client_id' => $clientId,
            'client_name' => (string) $client->client_name,
            'redirect_uri' => $redirectUri,
            'code_challenge' => $challenge,
            'state' => $state,
            'resource' => $resource === '' ? null : $resource,
        ]);

        return $this->redirectAway('/account/mcp/authorize/'.$id);
    }

    private function param(Request $request, string $name): string
    {
        $value = $request->query($name);

        return is_string($value) ? $value : '';
    }

    private function redirectAway(string $url): RedirectResponse
    {
        $response = new RedirectResponse($url, 302);
        $response->headers->set('Cache-Control', 'no-store');
        $response->headers->set('Referrer-Policy', 'no-referrer');

        return $response;
    }

    private function errorPage(string $message): Response
    {
        $title = e(trans('ext-empire-mcp::oauth.page.title'));
        $body = e($message);
        $html = '<!doctype html><html><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">'
            ."<title>{$title}</title><style>body{font-family:system-ui,sans-serif;margin:0;display:grid;place-items:center;min-height:100vh;background:#111;color:#eee}"
            .'main{max-width:30rem;padding:2rem}h1{font-size:1.25rem}p{line-height:1.5;color:#bbb}</style></head>'
            ."<body><main><h1>{$title}</h1><p>{$body}</p></main></body></html>";

        return new Response($html, 400, ['Content-Type' => 'text/html; charset=UTF-8', 'Cache-Control' => 'no-store']);
    }
}
