<?php

declare(strict_types=1);

namespace EmpireMcp\Mcp;

use EmpireMcp\Support\Locale;
use EmpireMcp\Support\Policy;
use EmpireMcp\Support\Settings;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Pterodactyl\Models\User;
use ReflectionMethod;

/**
 * Resolves the Bearer token of an MCP request (SPEC §5.1):
 *  1. an OAuth access token via `EmpireMcp\OAuth\TokenResolver::resolve()` (written by the oauth part), then
 *  2. when `accept_api_keys` is on, a raw `ptlc_` client API key, validated with `GET /api/client/account`.
 */
class Authenticator
{
    private const string OAUTH_RESOLVER = 'EmpireMcp\OAuth\TokenResolver';

    /** How long a validated raw key is remembered (it is re-validated by the panel on every tool call anyway). */
    private const int KEY_CACHE_SECONDS = 60;

    public function __construct(private readonly Settings $settings) {}

    /** @throws AuthException */
    public function authenticate(Request $request): McpSession
    {
        $bearer = $this->bearer($request);
        if ($bearer === null) {
            throw new AuthException(false);
        }

        $userId = null;
        $apiKey = $bearer;
        $connectionId = null;
        $client = '';

        $oauth = $this->resolveOAuth($bearer);
        if ($oauth !== null) {
            $userId = (int) $oauth->userId;
            $apiKey = (string) $oauth->apiKey;
            $connectionId = $oauth->connectionId !== null ? (int) $oauth->connectionId : null;
            $client = (string) $oauth->clientName;
        } elseif ($this->settings->bool('accept_api_keys') && preg_match('/^ptlc_[A-Za-z0-9]{20,64}$/', $bearer) === 1) {
            $userId = $this->resolveKey($bearer);
            $client = 'API key';
        }

        $user = $userId !== null ? User::query()->find($userId) : null;
        if (! $user instanceof User) {
            throw new AuthException(true);
        }

        $locale = Locale::resolve($user->language);

        return new McpSession($user, $apiKey, $connectionId, $client, $locale, new Policy($user, $this->settings, $locale));
    }

    private function bearer(Request $request): ?string
    {
        $header = (string) $request->headers->get('Authorization', '');
        if (preg_match('/^Bearer\s+(\S{1,2048})$/i', trim($header), $m) !== 1) {
            return null;
        }

        return $m[1];
    }

    /** The OAuth part's resolver, tolerant of a static or an instance `resolve()`. */
    private function resolveOAuth(string $bearer): ?object
    {
        $class = self::OAUTH_RESOLVER;
        if (! class_exists($class) || ! method_exists($class, 'resolve')) {
            return null;
        }

        $static = (new ReflectionMethod($class, 'resolve'))->isStatic();
        $result = $static ? $class::resolve($bearer) : app($class)->resolve($bearer);

        return is_object($result) ? $result : null;
    }

    /** @throws AuthException */
    private function resolveKey(string $key): ?int
    {
        $cacheKey = 'empire-mcp:key:'.hash('sha256', $key);
        $cached = Cache::get($cacheKey);
        if (is_int($cached)) {
            return $cached;
        }

        try {
            $account = PanelClient::for($key, $this->settings)->get('account');
        } catch (ToolException $e) {
            if (in_array($e->status, [401, 403], true)) {
                return null;
            }
            throw new AuthException(true, unavailable: true);
        }

        $id = is_array($account) ? ($account['attributes']['id'] ?? null) : null;
        if (! is_int($id)) {
            return null;
        }
        Cache::put($cacheKey, $id, self::KEY_CACHE_SECONDS);

        return $id;
    }
}
