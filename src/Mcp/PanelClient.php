<?php

declare(strict_types=1);

namespace EmpireMcp\Mcp;

use EmpireMcp\Support\ActivityTag;
use EmpireMcp\Support\Info;
use EmpireMcp\Support\Locale;
use EmpireMcp\Support\Settings;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Throwable;

/**
 * Loopback client for the panel's own Client API, bound to one user's `ptlc_` key (SPEC §6.1).
 *
 * Calls `{internal_api_url or APP_URL}/api/client/{path}`; refuses any path that could leave `/api/client/`.
 * Errors become ToolException with the localized status hint table of the stdio MCP.
 */
class PanelClient
{
    public const string AREA_CLIENT = 'client';

    public const string AREA_APPLICATION = 'application';

    public const string ACCEPT = 'application/vnd.pterodactyl.v1+json';

    public function __construct(
        private readonly string $apiKey,
        private readonly string $baseUrl,
        private readonly ?string $hostHeader = null,
        private readonly string $locale = Locale::FALLBACK,
        private readonly int $timeout = 30,
        private readonly string $area = self::AREA_CLIENT,
        private readonly ?int $connectionId = null,
    ) {}

    public static function for(string $apiKey, Settings $settings, string $locale = Locale::FALLBACK, ?int $connectionId = null): self
    {
        $app = rtrim((string) config('app.url'), '/');
        $internal = $settings->string('internal_api_url');
        $host = null;

        if ($internal !== '') {
            $host = $settings->string('internal_api_host');
            if ($host === '') {
                $parts = parse_url($app) ?: [];
                $host = ($parts['host'] ?? '').(isset($parts['port']) ? ':'.$parts['port'] : '');
            }
        }

        return new self($apiKey, $internal !== '' ? $internal : $app, $host !== null && $host !== '' ? $host : null, $locale, connectionId: $connectionId);
    }

    /** A copy of this client that reports errors in another locale. */
    public function withLocale(string $locale): self
    {
        return new self($this->apiKey, $this->baseUrl, $this->hostHeader, $locale, $this->timeout, $this->area, $this->connectionId);
    }

    /** A copy of this client bound to the Application API (`/api/application/`): same key, host and locale. */
    public function asApplication(): self
    {
        return new self($this->apiKey, $this->baseUrl, $this->hostHeader, $this->locale, $this->timeout, self::AREA_APPLICATION, $this->connectionId);
    }

    /** @return array|string|null decoded JSON, raw text for non-JSON bodies, null for empty bodies */
    public function get(string $path, array $query = [], mixed $json = null, ?string $rawBody = null): array|string|null
    {
        return $this->request('GET', $path, $query, $json, $rawBody);
    }

    public function post(string $path, array $query = [], mixed $json = null, ?string $rawBody = null): array|string|null
    {
        return $this->request('POST', $path, $query, $json, $rawBody);
    }

    public function put(string $path, array $query = [], mixed $json = null, ?string $rawBody = null): array|string|null
    {
        return $this->request('PUT', $path, $query, $json, $rawBody);
    }

    public function patch(string $path, array $query = [], mixed $json = null, ?string $rawBody = null): array|string|null
    {
        return $this->request('PATCH', $path, $query, $json, $rawBody);
    }

    public function delete(string $path, array $query = [], mixed $json = null, ?string $rawBody = null): array|string|null
    {
        return $this->request('DELETE', $path, $query, $json, $rawBody);
    }

    /** @return array|string|null */
    public function request(string $method, string $path, array $query = [], mixed $json = null, ?string $rawBody = null): array|string|null
    {
        $url = $this->url($path);

        $req = $this->pending();
        if ($rawBody !== null) {
            $req = $req->withBody($rawBody, 'text/plain');
        } elseif ($json !== null) {
            $req = $req->asJson();
        }

        $options = ['query' => array_filter($query, static fn ($v): bool => $v !== null)];
        if ($rawBody === null && $json !== null) {
            $options['json'] = $json;
        }

        try {
            $response = $req->send($method, $url, $options);
        } catch (ConnectionException $e) {
            $timedOut = str_contains($e->getMessage(), 'timed out') || str_contains($e->getMessage(), 'cURL error 28');
            throw new ToolException($this->t($timedOut ? 'panel.timeout' : 'panel.unreachable'));
        } catch (Throwable) {
            throw new ToolException($this->t('panel.unreachable'));
        }

        return $this->decode($response);
    }

    /** The absolute URL for an API path, refusing anything that could leave `/api/<area>/` (client or application). */
    public function url(string $path): string
    {
        $path = ltrim($path, '/');
        if (
            preg_match('/[\x00-\x20\x7f\\\\?#]/', $path) === 1
            || str_contains($path, '://')
            || preg_match('/%(2e|2f|5c|00)/i', $path) === 1
            || in_array('..', explode('/', $path), true)
            || in_array('.', explode('/', $path), true)
            || str_contains($path, '//')
        ) {
            throw new ToolException($this->t('panel.outside'));
        }

        return $this->baseUrl.'/api/'.$this->area.($path === '' ? '' : '/'.$path);
    }

    private function pending(): PendingRequest
    {
        // The activity tag makes the panel mark log entries this request creates as "via MCP" (see ActivityTag).
        $headers = ['Accept' => self::ACCEPT] + ActivityTag::headers($this->apiKey, $this->connectionId);
        if ($this->hostHeader !== null) {
            $headers['Host'] = $this->hostHeader;
        }

        return Http::withToken($this->apiKey)
            ->withHeaders($headers)
            ->withUserAgent('EmpirePanelMCP/'.Info::version())
            ->timeout($this->timeout)
            ->connectTimeout(5)
            ->withoutRedirecting();
    }

    private function decode(Response $response): array|string|null
    {
        $status = $response->status();
        $body = $response->body();

        if ($status >= 300) {
            $detail = '';
            $parsed = json_decode($body, true);
            if (is_array($parsed) && is_array($parsed['errors'] ?? null)) {
                $parts = [];
                foreach ($parsed['errors'] as $error) {
                    if (is_array($error)) {
                        $parts[] = (string) ($error['detail'] ?? $error['code'] ?? '');
                    }
                }
                $detail = mb_substr(implode('; ', array_filter($parts)), 0, 500);
            }

            $hintKey = 'http.'.$status;
            $hint = Locale::has($hintKey, $this->locale) ? $this->t($hintKey) : '';
            $message = $this->t('panel.status', ['status' => $status]).($hint !== '' ? " ({$hint})" : '').($detail !== '' ? ": {$detail}" : '');

            throw new ToolException($message, $status);
        }

        if ($body === '') {
            return null;
        }

        if (str_contains(strtolower($response->header('Content-Type')), 'json')) {
            $data = json_decode($body, true);
            if (! is_array($data)) {
                throw new ToolException($this->t('panel.bad_response'), $status);
            }

            return $data;
        }

        return $body;
    }

    private function t(string $key, array $replace = []): string
    {
        return Locale::t($key, $replace, $this->locale);
    }
}
