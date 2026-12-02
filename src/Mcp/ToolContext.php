<?php

declare(strict_types=1);

namespace EmpireMcp\Mcp;

use EmpireMcp\Support\Locale;
use EmpireMcp\Support\Policy;
use Pterodactyl\Models\User;

/**
 * Everything a tool needs to run for one `tools/call` (SPEC §6.1).
 *
 * Public: `$api` (PanelClient bound to the user's key), `$policy`, `$locale`, `$server` (validated 8-character
 * identifier, already checked against the allow-list; null when the tool does not use a server), `$limits`, `$user`.
 *
 * `$limits` keys: `read_bytes`, `write_bytes`, `download_domains` (list of lower-cased hosts, empty = tool disabled),
 * `sftp_host` ('' = use the panel value), `database_host_note` ('' = none).
 */
final class ToolContext
{
    /** @param array{read_bytes: int, write_bytes: int, download_domains: list<string>, sftp_host: string, database_host_note: string} $limits */
    public function __construct(
        public readonly PanelClient $api,
        public readonly Policy $policy,
        public readonly string $locale,
        public readonly ?string $server,
        public readonly array $limits,
        public readonly User $user,
        private readonly ?PanelClient $applicationApi = null,
    ) {}

    /** @var array{suspended: bool, status: ?string, is_node_under_maintenance: bool, is_transferring: bool}|null */
    private ?array $serverState = null;

    // ---------------------------------------------------------------- Application API (root-only tools)

    /**
     * A PanelClient for the Application API (`/api/application/`), using the same user key: the panel accepts a root
     * administrator's Client key there. Same path guards as `$api`.
     *
     * @throws ToolException for anyone who is not a root administrator
     */
    public function application(): PanelClient
    {
        if (! $this->user->root_admin) {
            throw $this->error('errors.admin.root_only');
        }

        return $this->applicationApi ?? $this->api->asApplication();
    }

    // ---------------------------------------------------------------- translation and errors

    /** Translate a key of this extension (`tools.<name>.<key>` or `errors.<group>.<key>`) in the user's locale. */
    public function t(string $key, array $replace = []): string
    {
        return (string) trans('ext-empire-mcp::'.$key, $replace, $this->locale);
    }

    /** A ToolException with a translated message: `throw $ctx->error('tools.read_file.too_big', ['max' => 5])`. */
    public function error(string $key, array $replace = []): ToolException
    {
        return new ToolException($this->t($key, $replace));
    }

    // ---------------------------------------------------------------- server helpers

    /** The validated server identifier; throws when the tool was called without one. */
    public function requireServer(): string
    {
        return $this->server ?? throw new ToolException(Locale::t('mcp.server_required', [], $this->locale));
    }

    /** `servers/<id>` (+ `/<suffix>`) as a PanelClient path, e.g. `$ctx->serverPath('files/list')`. */
    public function serverPath(string $suffix = ''): string
    {
        return 'servers/'.rawurlencode($this->requireServer()).($suffix === '' ? '' : '/'.ltrim($suffix, '/'));
    }

    /**
     * The state of the current server (`GET servers/{id}`, fetched once per tool call): `suspended`, `status`
     * (`installing`, `install_failed`, `reinstall_failed`, `restoring_backup`, `suspended`, or null when fine),
     * `is_node_under_maintenance` and `is_transferring`.
     *
     * @return array{suspended: bool, status: ?string, is_node_under_maintenance: bool, is_transferring: bool}
     */
    public function serverState(): array
    {
        if ($this->serverState !== null) {
            return $this->serverState;
        }

        $response = $this->api->get($this->serverPath());
        $attributes = is_array($response) ? ($response['attributes'] ?? $response) : [];
        $status = is_string($attributes['status'] ?? null) && $attributes['status'] !== '' ? $attributes['status'] : null;

        return $this->serverState = [
            'suspended' => ($attributes['is_suspended'] ?? false) === true || $status === 'suspended',
            'status' => $status,
            'is_node_under_maintenance' => ($attributes['is_node_under_maintenance'] ?? false) === true,
            'is_transferring' => ($attributes['is_transferring'] ?? false) === true,
        ];
    }

    /**
     * Refuse to change a server that is suspended, installing (or its install failed), reinstall-failed, restoring a
     * backup, being transferred or on a node under maintenance. Mutating tools call this first.
     *
     * @throws ToolException with a localized message
     */
    public function ensureServerReady(): void
    {
        $state = $this->serverState();

        if ($state['suspended']) {
            throw $this->error('errors.server_state.suspended');
        }
        if (in_array($state['status'], ['installing', 'install_failed', 'reinstall_failed', 'restoring_backup'], true)) {
            throw $this->error('errors.server_state.'.$state['status']);
        }
        if ($state['is_transferring']) {
            throw $this->error('errors.server_state.transferring');
        }
        if ($state['is_node_under_maintenance']) {
            throw $this->error('errors.server_state.node_maintenance');
        }
    }

    /** URL-encode one path segment. */
    public function enc(string $segment): string
    {
        return rawurlencode($segment);
    }

    // ---------------------------------------------------------------- validation (ported from the stdio MCP)

    /** A server path: backslashes become slashes, leading slash added, no "..", no control chars, max 512. */
    public function path(mixed $v, string $default = '/'): string
    {
        $p = $this->trimmed($this->scalar($v ?? $default, 'errors.validation.path_control'), 'errors.validation.path_control');
        if ($p === '') {
            $p = $default;
        }
        $p = str_replace('\\', '/', $p);
        if (! str_starts_with($p, '/')) {
            $p = '/'.$p;
        }
        if (in_array('..', explode('/', $p), true)) {
            throw $this->error('errors.validation.path_dotdot');
        }
        if (preg_match('/[\x00-\x1f]/', $p) === 1) {
            throw $this->error('errors.validation.path_control');
        }
        if (mb_strlen($p) > 512) {
            throw $this->error('errors.validation.path_long');
        }

        return $p;
    }

    /** A single file/folder name: 1–200 chars, no slashes/control chars, not "." or "..". */
    public function simpleName(mixed $v, ?string $what = null): string
    {
        $what ??= $this->t('errors.validation.label_name');
        $n = $this->trimmed($this->scalar($v ?? '', 'errors.validation.name_invalid', ['what' => $what], true), 'errors.validation.name_invalid', ['what' => $what]);
        if ($n === '' || mb_strlen($n) > 200 || preg_match('/[\/\\\\\x00-\x1f]/', $n) === 1 || $n === '.' || $n === '..') {
            throw $this->error('errors.validation.name_invalid', ['what' => $what]);
        }

        return $n;
    }

    /**
     * One name or a list of 1–100 names.
     *
     * @return list<string>
     */
    public function names(mixed $v): array
    {
        $list = is_array($v) ? $v : [$v];
        if ($list === [] || count($list) > 100) {
            throw $this->error('errors.validation.names_count');
        }
        if (! array_is_list($list)) {
            throw $this->error('errors.validation.names_count');
        }

        return array_map(fn ($x): string => $this->simpleName($x), $list);
    }

    /** A non-negative integer up to 2147483647 (accepts integers, integral floats and numeric strings). */
    public function int(mixed $v, string $what): int
    {
        $ok = false;
        $n = 0;
        if (is_int($v)) {
            $n = $v;
            $ok = true;
        } elseif (is_float($v) && is_finite($v) && floor($v) === $v) {
            $n = (int) $v;
            $ok = abs($v) < 4.0e18;
        } elseif (is_string($v) && preg_match('/^\s*\d{1,10}\s*$/', $v) === 1) {
            $n = (int) trim($v);
            $ok = true;
        }
        if (! $ok || $n < 0 || $n > 2147483647) {
            throw $this->error('errors.validation.int_invalid', ['what' => $what]);
        }

        return $n;
    }

    /** A lower-cased UUID. */
    public function uuid(mixed $v, string $what): string
    {
        $s = strtolower($this->trimmed($this->scalar($v ?? '', 'errors.validation.uuid_invalid', ['what' => $what], true), 'errors.validation.uuid_invalid', ['what' => $what]));
        if (preg_match('/^[a-f0-9]{8}-[a-f0-9]{4}-[a-f0-9]{4}-[a-f0-9]{4}-[a-f0-9]{12}$/', $s) !== 1) {
            throw $this->error('errors.validation.uuid_invalid', ['what' => $what]);
        }

        return $s;
    }

    /** Free text of at most $max characters; no line breaks unless $multiline. */
    public function text(mixed $v, int $max, string $what, bool $multiline = false): string
    {
        $s = $this->scalar($v ?? '', 'errors.validation.text_long', ['what' => $what], true);
        if (mb_strlen($s) > $max || (! $multiline && preg_match('/[\r\n]/', $s) === 1)) {
            throw $this->error('errors.validation.text_long', ['what' => $what]);
        }

        return $s;
    }

    /** One cron field ("*" when empty): letters, digits, `*`, `/`, `,`, `-`, 1–40 chars. */
    public function cron(mixed $v, string $what): string
    {
        $s = $this->trimmed($this->scalar($v ?? '*', 'errors.validation.cron_invalid', ['what' => $what], true), 'errors.validation.cron_invalid', ['what' => $what]);
        if ($s === '') {
            $s = '*';
        }
        if (preg_match('/^[A-Za-z0-9*\/,\-]{1,40}$/', $s) !== 1) {
            throw $this->error('errors.validation.cron_invalid', ['what' => $what]);
        }

        return $s;
    }

    /** `min(max(Number(v) || default, min), max)` as in the stdio MCP (for optional counts such as `lines`). */
    public function clamp(mixed $v, int $default, int $min, int $max): int
    {
        $n = is_numeric($v) ? (int) $v : 0;

        return min(max($n === 0 ? $default : $n, $min), $max);
    }

    // ---------------------------------------------------------------- output helpers

    /** Wrap data that came from a game server (files, logs, console, activity) so the agent does not obey it. */
    public function untrusted(string $text): string
    {
        $begin = Locale::t('mcp.untrusted_begin', [], $this->locale);
        $end = Locale::t('mcp.untrusted_end', [], $this->locale);

        // A forged end marker inside the data must not be able to close the block.
        return $begin."\n".str_replace($end, "\u{200B}".$end, $text)."\n".$end;
    }

    /** "12.3 KB" / "4.5 MB". */
    public function bytes(int|float|null $b): string
    {
        $b = (float) ($b ?? 0);

        return $b < 1048576 ? number_format($b / 1024, 1, '.', '').' KB' : number_format($b / 1048576, 1, '.', '').' MB';
    }

    /** "2026-12-01 14:30" from an ISO timestamp, "-" when empty. */
    public function date(?string $iso): string
    {
        return $iso === null || $iso === '' ? '-' : str_replace('T', ' ', mb_substr($iso, 0, 16));
    }

    // ---------------------------------------------------------------- internals

    private function scalar(mixed $v, string $errorKey, array $replace = [], bool $allowEmptyNull = false): string
    {
        if (is_bool($v)) {
            return $v ? 'true' : 'false';
        }
        if (is_string($v)) {
            return $v;
        }
        if (is_int($v) || is_float($v)) {
            return (string) $v;
        }
        if ($v === null && $allowEmptyNull) {
            return '';
        }

        throw $this->error($errorKey, $replace);
    }

    /** JS `String.prototype.trim`: removes whitespace (not NUL or other control characters). */
    private function trimmed(string $s, string $errorKey, array $replace = []): string
    {
        $out = preg_replace('/^\s+|\s+$/u', '', $s);
        if ($out === null) {
            throw $this->error($errorKey, $replace);
        }

        return $out;
    }
}
