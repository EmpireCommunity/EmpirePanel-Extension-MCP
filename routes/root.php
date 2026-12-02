<?php

use Illuminate\Support\Facades\Route;

// Shared file: add routes only inside your marked block (docs/SPEC.md §3, §5).

// >>> core
// The MCP endpoint (docs/SPEC.md §5.1): POST /mcp, JSON-RPC from non-browser clients with bearer auth, so no CSRF token.
Route::post('/', [\EmpireMcp\Http\Controllers\McpController::class, 'handle'])
    ->name('rpc')
    ->withoutMiddleware(\Illuminate\Foundation\Http\Middleware\PreventRequestForgery::class);
Route::match(['GET', 'DELETE'], '/', [\EmpireMcp\Http\Controllers\McpController::class, 'notAllowed'])
    ->name('not-allowed');
// <<< core

// >>> oauth
// OAuth 2.1 authorization server (docs/SPEC.md §5.2), mounted under /mcp by the panel.
// Discovery and the machine endpoints are public and carry CORS headers for browser based clients. The POST
// endpoints are called by non-browser clients that have no session or CSRF token, hence the exemption.
Route::middleware(\EmpireMcp\Http\Middleware\OAuthCors::class)->group(function (): void {
    Route::match(['GET', 'OPTIONS'], '/.well-known/oauth-protected-resource', [\EmpireMcp\Http\Controllers\OAuthMetadataController::class, 'protectedResource'])->name('oauth.protected-resource');
    Route::match(['GET', 'OPTIONS'], '/.well-known/oauth-authorization-server', [\EmpireMcp\Http\Controllers\OAuthMetadataController::class, 'authorizationServer'])->name('oauth.metadata');
    Route::match(['GET', 'OPTIONS'], '/.well-known/openid-configuration', [\EmpireMcp\Http\Controllers\OAuthMetadataController::class, 'authorizationServer'])->name('oauth.openid');

    Route::match(['POST', 'OPTIONS'], '/oauth/register', [\EmpireMcp\Http\Controllers\OAuthRegistrationController::class, 'store'])
        ->withoutMiddleware(\Illuminate\Foundation\Http\Middleware\PreventRequestForgery::class)->name('oauth.register');
    Route::match(['POST', 'OPTIONS'], '/oauth/token', \EmpireMcp\Http\Controllers\OAuthTokenController::class)
        ->withoutMiddleware(\Illuminate\Foundation\Http\Middleware\PreventRequestForgery::class)->name('oauth.token');
    Route::match(['POST', 'OPTIONS'], '/oauth/revoke', \EmpireMcp\Http\Controllers\OAuthRevokeController::class)
        ->withoutMiddleware(\Illuminate\Foundation\Http\Middleware\PreventRequestForgery::class)->name('oauth.revoke');
});
// Browser navigation: validates, parks the request and redirects to the SPA consent screen.
Route::get('/oauth/authorize', \EmpireMcp\Http\Controllers\OAuthAuthorizeController::class)->name('oauth.authorize');
// <<< oauth
