<?php

declare(strict_types=1);

namespace EmpireMcp\OAuth;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;

/** JSON responses for the OAuth endpoints: never cached, RFC 6749 error shape, simple rate limiting. */
trait RespondsWithOAuth
{
    /** @param array<string, mixed> $data */
    protected function oauthJson(array|object $data, int $status = 200): JsonResponse
    {
        return (new JsonResponse($data, $status, [], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE))
            ->withHeaders(['Cache-Control' => 'no-store', 'Pragma' => 'no-cache']);
    }

    protected function oauthError(string $error, string $description, int $status = 400): JsonResponse
    {
        return $this->oauthJson(['error' => $error, 'error_description' => $description], $status);
    }

    /** Returns a 429 response when the per-IP budget for this bucket is spent, otherwise records the hit. */
    protected function throttled(Request $request, string $bucket, int $perMinute): ?JsonResponse
    {
        $key = 'empire-mcp:oauth:'.$bucket.':'.$request->ip();
        if (RateLimiter::tooManyAttempts($key, $perMinute)) {
            return $this->oauthError('temporarily_unavailable', 'Too many requests, try again later.', 429)
                ->header('Retry-After', (string) max(1, RateLimiter::availableIn($key)));
        }
        RateLimiter::hit($key, 60);

        return null;
    }

    /** @return array<string, mixed> JSON or form body, whichever the client sent */
    protected function oauthInput(Request $request): array
    {
        if (str_contains(strtolower((string) $request->header('Content-Type')), 'json')) {
            $decoded = json_decode($request->getContent(), true);

            return is_array($decoded) ? $decoded : [];
        }

        return $request->post();
    }
}
