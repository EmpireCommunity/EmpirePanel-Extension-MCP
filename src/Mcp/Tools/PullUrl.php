<?php

namespace EmpireMcp\Mcp\Tools;

use EmpireMcp\Mcp\ToolContext;
use Illuminate\Support\Facades\Http;

class PullUrl extends BaseTool
{
    private const MAX_HOPS = 6;

    public function name(): string { return 'pull_url'; }
    public function group(): string { return 'mods'; }
    public function level(): string { return 'standard'; }
    public function mutates(): bool { return true; }
    public function properties(): array
    {
        return ['url' => $this->pStr('url'), 'directory' => $this->pStr('directory'), 'filename' => $this->pStr('filename')];
    }
    public function required(): array { return ['url', 'directory']; }

    public function handle(array $args, ToolContext $ctx): string
    {
        $ctx->ensureServerReady();
        $final = $this->resolve($ctx, $args['url'] ?? '');
        $body = ['url' => $final, 'directory' => $this->vPath($ctx, $args['directory'] ?? null)];
        if (! empty($args['filename'])) {
            $body['filename'] = $this->vName($ctx, $args['filename'], 'filename');
        } else {
            $n = rawurldecode(basename((string) parse_url($final, PHP_URL_PATH)));
            if ($n !== '' && ! preg_match('/[\/\\\\\x00-\x1f]/', $n) && $n !== '.' && $n !== '..') {
                $body['filename'] = mb_substr($n, 0, 200);
            }
        }
        $ctx->api->post($this->sv($ctx) . '/files/pull', [], $body);

        return $this->out($ctx, 'done', ['name' => $body['filename'] ?? $final, 'dir' => $body['directory']]);
    }

    /** @return list<string> */
    private function domains(ToolContext $ctx): array
    {
        $d = $ctx->limits['download_domains'] ?? [];
        if (is_string($d)) {
            $d = preg_split('/[\s,]+/', $d) ?: [];
        }

        return array_values(array_filter(array_map(fn ($x) => strtolower(trim((string) $x)), (array) $d)));
    }

    private function allowed(array $parts, array $domains): bool
    {
        if (($parts['scheme'] ?? '') !== 'https' || isset($parts['user']) || isset($parts['pass'])) {
            return false;
        }
        $host = strtolower((string) ($parts['host'] ?? ''));
        foreach ($domains as $s) {
            if ($host === $s || str_ends_with($host, '.' . $s)) {
                return true;
            }
        }

        return false;
    }

    /** Follows redirects by hand with HEAD; every hop must be https on an allowed domain. */
    private function resolve(ToolContext $ctx, $raw): string
    {
        $domains = $this->domains($ctx);
        if (! $domains) {
            throw $this->fail($ctx, 'downloads_disabled');
        }
        $url = trim((string) $raw);
        $parts = parse_url($url);
        if ($parts === false || ! isset($parts['scheme'], $parts['host']) || strlen($url) > 2048 || preg_match('/[\x00-\x20]/', $url)) {
            throw $this->fail($ctx, 'bad_link');
        }
        for ($i = 0; $i < self::MAX_HOPS; $i++) {
            if (! $this->allowed($parts, $domains)) {
                throw $this->fail($ctx, 'site_not_allowed', ['host' => $parts['host'] ?? '?', 'list' => implode(', ', $domains)]);
            }
            try {
                $r = Http::withoutRedirecting()->timeout(15)->withHeaders(['User-Agent' => 'EmpirePanelMCP'])->head($url);
            } catch (\Throwable) {
                throw $this->fail($ctx, 'link_unreachable', ['host' => $parts['host']]);
            }
            $status = $r->status();
            $loc = $r->header('Location');
            if ($status >= 300 && $status < 400 && $loc !== '') {
                $url = $this->absolute($url, $loc);
                $parts = parse_url($url);
                if ($parts === false || ! isset($parts['scheme'], $parts['host'])) {
                    throw $this->fail($ctx, 'bad_link');
                }

                continue;
            }
            if ($status >= 400 && $status !== 405) {
                throw $this->fail($ctx, 'link_status', ['status' => $status]);
            }

            return $url;
        }
        throw $this->fail($ctx, 'too_many_redirects');
    }

    /** Resolves a Location header (absolute, scheme-relative, absolute-path or relative) against the current URL. */
    private function absolute(string $base, string $loc): string
    {
        if (preg_match('#^[a-z][a-z0-9+.\-]*://#i', $loc)) {
            return $loc;
        }
        $b = parse_url($base);
        $origin = ($b['scheme'] ?? 'https') . '://' . ($b['host'] ?? '') . (isset($b['port']) ? ':' . $b['port'] : '');
        if (str_starts_with($loc, '//')) {
            return ($b['scheme'] ?? 'https') . ':' . $loc;
        }
        if (str_starts_with($loc, '/')) {
            return $origin . $loc;
        }
        $dir = preg_replace('#/[^/]*$#', '/', $b['path'] ?? '/');

        return $origin . $dir . $loc;
    }
}
