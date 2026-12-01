<?php

declare(strict_types=1);

namespace EmpireMcp\Mcp\Tools;

use EmpireMcp\Mcp\Tool;
use EmpireMcp\Mcp\ToolContext;
use EmpireMcp\Mcp\ToolException;

/**
 * Base of the root-admin tools (group "admin", level "full", hidden unless the admin setting allows them).
 *
 * They talk to the panel's Application API (`/api/application/...`) with the root admin's own key through
 * `$ctx->application()`; they never touch panel models or services. Servers are addressed by numeric id,
 * 8-character identifier or UUID (`usesServer()` is false, the tools declare their own `server` parameter).
 * All texts live in resources/lang/{en,pt_BR}/tools_admin.php: `<tool>.{description,params.*,confirm,out.*}`,
 * `errors.*` and `labels.*`.
 *
 * Never print secrets here: node daemon tokens and user passwords are not part of any output.
 */
abstract class AdminTool extends Tool
{
    public function langKey(): string
    {
        return 'tools_admin.'.$this->name();
    }

    public function rootOnly(): bool
    {
        return true;
    }

    public function group(): string
    {
        return 'admin';
    }

    public function level(): string
    {
        return 'full';
    }

    public function usesServer(): bool
    {
        return false;
    }

    // ---------------------------------------------------------------- translation

    protected function out(ToolContext $ctx, string $key, array $replace = []): string
    {
        return $ctx->t('tools_admin.'.$this->name().'.out.'.$key, $replace);
    }

    protected function err(ToolContext $ctx, string $key, array $replace = []): ToolException
    {
        return $ctx->error('tools_admin.errors.'.$key, $replace);
    }

    protected function label(ToolContext $ctx, string $key): string
    {
        return $ctx->t('tools_admin.labels.'.$key);
    }

    // ---------------------------------------------------------------- schema

    private function desc(string $param): string
    {
        return (string) trans('ext-empire-mcp::tools_admin.'.$this->name().'.params.'.$param);
    }

    protected function pStr(string $param): array
    {
        return ['type' => 'string', 'description' => $this->desc($param)];
    }

    protected function pInt(string $param): array
    {
        return ['type' => 'integer', 'description' => $this->desc($param)];
    }

    protected function pBool(string $param): array
    {
        return ['type' => 'boolean', 'description' => $this->desc($param)];
    }

    protected function pObj(string $param): array
    {
        return ['type' => 'object', 'additionalProperties' => ['type' => ['string', 'number', 'boolean']], 'description' => $this->desc($param)];
    }

    /** The "server" parameter shared by the tools that act on one server (id, identifier or UUID). */
    protected function pServer(): array
    {
        return ['type' => 'string', 'description' => (string) trans('ext-empire-mcp::tools_admin.common.server_param')];
    }

    // ---------------------------------------------------------------- validation

    /** A positive integer id. */
    protected function id(ToolContext $ctx, mixed $v, string $labelKey): int
    {
        $n = $ctx->int($v, $this->label($ctx, $labelKey));
        if ($n < 1) {
            throw $ctx->error('errors.validation.int_invalid', ['what' => $this->label($ctx, $labelKey)]);
        }

        return $n;
    }

    /** An optional integer in [min, max]; null when the argument is absent. */
    protected function optInt(ToolContext $ctx, array $args, string $key, int $min, int $max): ?int
    {
        if (! array_key_exists($key, $args) || $args[$key] === null) {
            return null;
        }
        $n = $ctx->int($args[$key], $this->label($ctx, $key));

        return $this->range($ctx, $n, $key, $min, $max);
    }

    /** Like optInt() but also accepts a negative value (swap -1): validates a signed integer. */
    protected function optSigned(ToolContext $ctx, array $args, string $key, int $min, int $max): ?int
    {
        if (! array_key_exists($key, $args) || $args[$key] === null) {
            return null;
        }
        $v = $args[$key];
        if (! is_int($v) && ! (is_string($v) && preg_match('/^-?\d{1,10}$/', trim($v)) === 1) && ! (is_float($v) && floor($v) === $v && abs($v) < 4.0e9)) {
            throw $ctx->error('errors.validation.int_invalid', ['what' => $this->label($ctx, $key)]);
        }

        return $this->range($ctx, (int) (is_string($v) ? trim($v) : $v), $key, $min, $max);
    }

    private function range(ToolContext $ctx, int $n, string $key, int $min, int $max): int
    {
        if ($n < $min || $n > $max) {
            throw $this->err($ctx, 'out_of_range', ['what' => $this->label($ctx, $key), 'min' => $min, 'max' => $max]);
        }

        return $n;
    }

    protected function reqInt(ToolContext $ctx, array $args, string $key, int $min, int $max): int
    {
        return $this->optInt($ctx, $args, $key, $min, $max) ?? throw $this->err($ctx, 'required', ['what' => $this->label($ctx, $key)]);
    }

    protected function optBool(array $args, string $key): ?bool
    {
        if (! array_key_exists($key, $args) || $args[$key] === null) {
            return null;
        }

        return filter_var($args[$key], FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE) ?? false;
    }

    /** A required one-line text, trimmed, 1..$max characters, no control characters. */
    protected function reqText(ToolContext $ctx, mixed $v, int $max, string $labelKey): string
    {
        $s = trim($ctx->text($v, $max, $this->label($ctx, $labelKey)));
        if ($s === '' || preg_match('/[\x00-\x1f\x7f]/', $s) === 1) {
            throw $this->err($ctx, 'required', ['what' => $this->label($ctx, $labelKey)]);
        }

        return $s;
    }

    /** An optional one-line text (null when absent or empty). */
    protected function optText(ToolContext $ctx, array $args, string $key, int $max): ?string
    {
        if (! array_key_exists($key, $args) || $args[$key] === null || $args[$key] === '') {
            return null;
        }

        return $this->reqText($ctx, $args[$key], $max, $key);
    }

    /** A Docker image reference, same character set the panel accepts. */
    protected function image(ToolContext $ctx, mixed $v): string
    {
        $s = $this->reqText($ctx, $v, 191, 'image');
        if (preg_match('/^~?[\w.\/\-:@ ]*$/', $s) !== 1) {
            throw $this->err($ctx, 'image');
        }

        return $s;
    }

    /** @return array<string, string> env name => value (scalars only, names like MC_VERSION) */
    protected function environment(ToolContext $ctx, mixed $v): array
    {
        if ($v === null || $v === '') {
            return [];
        }
        if (! is_array($v) || count($v) > 100) {
            throw $this->err($ctx, 'environment');
        }
        $out = [];
        foreach ($v as $k => $val) {
            if (! is_string($k) || preg_match('/^[A-Za-z_][A-Za-z0-9_]{0,190}$/', $k) !== 1 || ! (is_scalar($val) || $val === null)) {
                throw $this->err($ctx, 'environment');
            }
            $s = is_bool($val) ? ($val ? '1' : '0') : (string) ($val ?? '');
            if (mb_strlen($s) > 8192) {
                throw $this->err($ctx, 'environment');
            }
            $out[$k] = $s;
        }

        return $out;
    }

    // ---------------------------------------------------------------- panel lookups (Application API)

    /** @return array<string, mixed> attributes (+ `relationships`) of one resource, or a ToolException */
    protected function attrs(mixed $resource, ToolContext $ctx): array
    {
        if (! is_array($resource) || ! is_array($resource['attributes'] ?? null)) {
            throw $this->err($ctx, 'bad_response');
        }

        return $resource['attributes'];
    }

    /**
     * Resolve a server by numeric id, 8-character identifier or UUID.
     *
     * @return array<string, mixed> the server attributes (relationships under `relationships` when $include asks for them)
     */
    protected function server(ToolContext $ctx, mixed $v, string $include = ''): array
    {
        $s = strtolower(trim($ctx->text($v ?? '', 64, $this->label($ctx, 'server'))));
        $query = $include === '' ? [] : ['include' => $include];

        if ($s !== '' && ctype_digit($s) && strlen($s) <= 10) {
            return $this->attrs($ctx->application()->get('servers/'.(int) $s, $query), $ctx);
        }
        if (preg_match('/^[a-f0-9]{8}$/', $s) === 1) {
            $filter = ['filter[uuidShort]' => $s];
            $field = 'identifier';
        } elseif (preg_match('/^[a-f0-9]{8}-[a-f0-9]{4}-[a-f0-9]{4}-[a-f0-9]{4}-[a-f0-9]{12}$/', $s) === 1) {
            $filter = ['filter[uuid]' => $s];
            $field = 'uuid';
        } else {
            throw $this->err($ctx, 'server_ref');
        }

        $r = $ctx->application()->get('servers', $filter + $query + ['per_page' => 5]);
        foreach ((array) ($r['data'] ?? []) as $item) {
            $a = $item['attributes'] ?? [];
            if (strtolower((string) ($a[$field] ?? '')) === $s) {
                return $a;
            }
        }

        throw $this->err($ctx, 'server_not_found', ['server' => $s]);
    }

    /**
     * Resolve a user by numeric id, e-mail or username (exact match).
     *
     * @return array<string, mixed>
     */
    protected function user(ToolContext $ctx, mixed $v): array
    {
        $s = trim($ctx->text($v ?? '', 191, $this->label($ctx, 'owner')));
        if ($s === '' || preg_match('/[\x00-\x1f\x7f]/', $s) === 1) {
            throw $this->err($ctx, 'required', ['what' => $this->label($ctx, 'owner')]);
        }
        if (ctype_digit($s) && strlen($s) <= 10) {
            return $this->attrs($ctx->application()->get('users/'.(int) $s), $ctx);
        }

        $field = str_contains($s, '@') ? 'email' : 'username';
        $r = $ctx->application()->get('users', ['filter['.$field.']' => $s, 'per_page' => 50]);
        $found = [];
        foreach ((array) ($r['data'] ?? []) as $item) {
            $a = $item['attributes'] ?? [];
            if (strcasecmp((string) ($a[$field] ?? ''), $s) === 0) {
                $found[] = $a;
            }
        }
        if (count($found) !== 1) {
            throw $this->err($ctx, $found === [] ? 'user_not_found' : 'user_ambiguous', ['user' => $s]);
        }

        return $found[0];
    }

    // ---------------------------------------------------------------- formatting

    protected function lim(mixed $v, string $unlimited): string
    {
        return ((int) $v) === 0 ? $unlimited : (string) (int) $v;
    }

    protected function pagination(ToolContext $ctx, mixed $response): string
    {
        $p = is_array($response) ? ($response['meta']['pagination'] ?? null) : null;
        if (! is_array($p)) {
            return '';
        }

        return $ctx->t('tools_admin.common.page', ['page' => (int) ($p['current_page'] ?? 1), 'pages' => max(1, (int) ($p['total_pages'] ?? 1)), 'total' => (int) ($p['total'] ?? 0)]);
    }

    /** One-line summary of a server: "Name — #id (abcd1234) — status". */
    protected function serverLine(ToolContext $ctx, array $a): string
    {
        $lim = $a['limits'] ?? [];

        return $this->ctxLine($ctx, [
            'name' => (string) ($a['name'] ?? '-'),
            'id' => (string) ($a['id'] ?? '-'),
            'identifier' => (string) ($a['identifier'] ?? '-'),
            'owner' => (string) ($a['user'] ?? '-'),
            'node' => (string) ($a['node'] ?? '-'),
            'ram' => (string) ($lim['memory'] ?? 0),
            'disk' => (string) ($lim['disk'] ?? 0),
            'cpu' => (string) ($lim['cpu'] ?? 0),
            'status' => (string) (($a['status'] ?? null) ?: ($a['suspended'] ?? false ? 'suspended' : 'ok')),
        ]);
    }

    private function ctxLine(ToolContext $ctx, array $r): string
    {
        return $ctx->t('tools_admin.common.server_line', $r);
    }
}
