<?php

declare(strict_types=1);

namespace EmpireMcp\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Symfony\Component\HttpFoundation\Response as SymfonyResponse;

/**
 * Lets browser-based MCP clients (e.g. MCP Inspector) read the discovery documents and call the
 * register/token/revoke endpoints. No cookies or credentials are involved, so `*` is safe.
 */
final class OAuthCors
{
    private const HEADERS = [
        'Access-Control-Allow-Origin' => '*',
        'Access-Control-Allow-Methods' => 'GET, POST, OPTIONS',
        'Access-Control-Allow-Headers' => 'Content-Type, Authorization, MCP-Protocol-Version, Accept',
        'Access-Control-Max-Age' => '86400',
    ];

    /** @param Closure(Request): SymfonyResponse $next */
    public function handle(Request $request, Closure $next): SymfonyResponse
    {
        $response = $request->isMethod('OPTIONS') ? new Response('', 204) : $next($request);
        foreach (self::HEADERS as $name => $value) {
            $response->headers->set($name, $value);
        }

        return $response;
    }
}
