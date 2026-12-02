<?php

declare(strict_types=1);

namespace EmpireMcp\Http\Controllers;

use EmpireMcp\Mcp\AuthException;
use EmpireMcp\Mcp\Authenticator;
use EmpireMcp\Mcp\JsonRpc;
use EmpireMcp\Mcp\Server;
use EmpireMcp\Support\Locale;
use EmpireMcp\Support\Settings;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Routing\Controller;
use Symfony\Component\HttpFoundation\Response as SymfonyResponse;

/**
 * `POST /mcp` — the Streamable HTTP MCP endpoint (SPEC §5.1). Plain JSON responses, no SSE, stateless.
 */
class McpController extends Controller
{
    /** Request bodies above this many bytes are refused. */
    public const int MAX_BODY_BYTES = 1048576;

    /** Most messages accepted in one JSON-RPC batch. */
    public const int MAX_BATCH = 20;

    public function handle(Request $request, Settings $settings, Authenticator $authenticator, Server $server): SymfonyResponse
    {
        // DNS-rebinding guard: a browser Origin must be this panel's own.
        if ($request->headers->has('Origin') && ! $this->sameOrigin((string) $request->headers->get('Origin'))) {
            return $this->json(JsonRpc::error(null, -32000, 'Forbidden origin'), 403);
        }

        if (! $settings->enabled()) {
            return $this->json(JsonRpc::error(null, -32000, Locale::t('mcp.unavailable')), 503);
        }

        $raw = $request->getContent();
        if (strlen($raw) > self::MAX_BODY_BYTES) {
            return $this->json(JsonRpc::error(null, JsonRpc::INVALID_REQUEST, 'Request body too large'), 413);
        }

        try {
            $session = $authenticator->authenticate($request);
        } catch (AuthException $e) {
            if ($e->unavailable) {
                return $this->json(JsonRpc::error(null, -32000, Locale::t('panel.unreachable')), 503);
            }

            return $this->unauthorized($e->tokenSent);
        }

        $denied = $session->policy->denial();
        if ($denied !== null) {
            return $this->json(JsonRpc::error(null, -32001, $denied), 403);
        }

        $body = json_decode($raw, true, 64);
        if ($body === null && json_last_error() !== JSON_ERROR_NONE) {
            return $this->json(JsonRpc::error(null, JsonRpc::PARSE_ERROR, 'Parse error'), 400);
        }
        if (! is_array($body) || $body === []) {
            return $this->json(JsonRpc::error(null, JsonRpc::INVALID_REQUEST, 'Invalid Request'), 400);
        }

        if (array_is_list($body)) {
            if (count($body) > self::MAX_BATCH) {
                return $this->json(JsonRpc::error(null, JsonRpc::INVALID_REQUEST, 'Batch too large'), 400);
            }
            $responses = [];
            foreach ($body as $message) {
                $response = $server->handle($message, $session);
                if ($response !== null) {
                    $responses[] = $response;
                }
            }

            return $responses === [] ? $this->accepted() : $this->json($responses);
        }

        $response = $server->handle($body, $session);

        return $response === null ? $this->accepted() : $this->json($response);
    }

    /** `GET` and `DELETE /mcp`: no server-initiated streams and no sessions to end. */
    public function notAllowed(): SymfonyResponse
    {
        return $this->json(['error' => 'Method not allowed'], 405, ['Allow' => 'POST']);
    }

    private function unauthorized(bool $tokenSent): JsonResponse
    {
        $challenge = 'Bearer resource_metadata="'.$this->appUrl().'/mcp/.well-known/oauth-protected-resource"';
        if ($tokenSent) {
            $challenge .= ', error="invalid_token"';
        }

        return $this->json(JsonRpc::error(null, -32000, 'Unauthorized'), 401, ['WWW-Authenticate' => $challenge]);
    }

    private function accepted(): Response
    {
        return new Response('', 202, ['Cache-Control' => 'no-store']);
    }

    private function json(mixed $data, int $status = 200, array $headers = []): JsonResponse
    {
        return new JsonResponse($data, $status, $headers + ['Cache-Control' => 'no-store'], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    }

    private function appUrl(): string
    {
        return rtrim((string) config('app.url'), '/');
    }

    private function sameOrigin(string $origin): bool
    {
        $a = $this->originParts($origin);
        $b = $this->originParts($this->appUrl());

        return $a !== null && $b !== null && $a === $b;
    }

    /** @return array{string, string, int}|null scheme, host, port */
    private function originParts(string $url): ?array
    {
        $p = parse_url($url);
        if (! is_array($p) || ! isset($p['scheme'], $p['host'])) {
            return null;
        }
        $scheme = strtolower($p['scheme']);

        return [$scheme, strtolower($p['host']), $p['port'] ?? ($scheme === 'https' ? 443 : 80)];
    }
}
