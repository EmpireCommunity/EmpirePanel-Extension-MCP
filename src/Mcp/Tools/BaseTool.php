<?php

namespace EmpireMcp\Mcp\Tools;

use EmpireMcp\Mcp\Tool;
use EmpireMcp\Mcp\ToolContext;
use EmpireMcp\Mcp\ToolException;
use EmpireMcp\Mcp\Tools\Lib\LibException;

/**
 * Shared helpers for every tool: translation, JSON-schema property builders,
 * input validation (ported 1:1 from the stdio MCP) and output formatting.
 *
 * All user-facing text lives in resources/lang/{en,pt}/tools.php under
 * `tools.<tool name>.{description,params.*,confirm,out.*}`, `tools.errors.*`,
 * `tools.labels.*` and `tools.common.*`.
 */
abstract class BaseTool extends Tool
{
    // ---------- translation ----------

    /** Language-file prefix of this tool's texts (description, params.*, confirm, out.*). */
    public function langKey(): string
    {
        return 'tools.' . $this->name();
    }

    protected function tr(ToolContext $ctx, string $key, array $replace = []): string
    {
        return (string) trans('ext-empire-mcp::tools.' . $key, $replace, $ctx->locale);
    }

    /** Output string of this tool: tools.<name>.out.<key>. */
    protected function out(ToolContext $ctx, string $key, array $replace = []): string
    {
        return (string) trans('ext-empire-mcp::' . $this->langKey() . '.out.' . $key, $replace, $ctx->locale);
    }

    protected function fail(ToolContext $ctx, string $key, array $replace = []): ToolException
    {
        return new ToolException($this->tr($ctx, 'errors.' . $key, $replace));
    }

    /** Turns an error raised by a pure helper in Lib/ into a localized ToolException (tools.errors.<key>). */
    protected function libError(ToolContext $ctx, LibException $e): ToolException
    {
        return $this->fail($ctx, $e->key, $e->replace);
    }

    protected function label(ToolContext $ctx, string $key): string
    {
        return $this->tr($ctx, 'labels.' . $key);
    }

    // ---------- schema ----------

    private function desc(string $param): string
    {
        return (string) trans('ext-empire-mcp::' . $this->langKey() . '.params.' . $param);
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

    protected function pArr(string $param): array
    {
        return ['type' => 'array', 'items' => ['type' => 'string'], 'description' => $this->desc($param)];
    }

    /** An array of objects; `$items` is the JSON schema of one element. */
    protected function pObjects(string $param, array $items): array
    {
        return ['type' => 'array', 'items' => $items, 'description' => $this->desc($param)];
    }

    protected function pEnum(string $param, array $values): array
    {
        return ['type' => 'string', 'enum' => $values, 'description' => $this->desc($param)];
    }

    // ---------- policy ----------

    protected function levelAtLeast(ToolContext $ctx, string $level): bool
    {
        return $ctx->policy->levelAtLeast($level);
    }

    protected function serverAllowed(ToolContext $ctx, string $identifier): bool
    {
        return $ctx->policy->allowsServer($identifier);
    }

    protected function limit(ToolContext $ctx, string $key, $default)
    {
        $v = $ctx->limits[$key] ?? null;

        return ($v === null || $v === '') ? $default : $v;
    }

    // ---------- API paths ----------

    protected function sv(ToolContext $ctx): string
    {
        return 'servers/' . rawurlencode((string) $ctx->server);
    }

    // ---------- validation (delegates to the ToolContext helpers, which port the stdio MCP rules) ----------

    protected function vPath(ToolContext $ctx, $v, string $default = '/'): string
    {
        return $ctx->path($v, $default);
    }

    /** Path that must name something (no default; "/" is rejected by callers that need it). */
    protected function vFile(ToolContext $ctx, $v): string
    {
        return $ctx->path($v, '');
    }

    protected function vName(ToolContext $ctx, $v, string $labelKey = 'name'): string
    {
        return $ctx->simpleName($v, $this->label($ctx, $labelKey));
    }

    /** @return list<string> */
    protected function vNames(ToolContext $ctx, $v): array
    {
        return $ctx->names($v);
    }

    protected function vInt(ToolContext $ctx, $v, string $labelKey): int
    {
        return $ctx->int($v, $this->label($ctx, $labelKey));
    }

    protected function vUuid(ToolContext $ctx, $v, string $labelKey): string
    {
        return $ctx->uuid($v, $this->label($ctx, $labelKey));
    }

    protected function vText(ToolContext $ctx, $v, int $max, string $labelKey, bool $multiline = false): string
    {
        return $ctx->text($v, $max, $this->label($ctx, $labelKey), $multiline);
    }

    protected function vCron(ToolContext $ctx, $v, string $labelKey): string
    {
        return $ctx->cron($v, $this->label($ctx, $labelKey));
    }

    // ---------- file access ----------

    /**
     * The whole text of a server file through the Client API (`files/contents`; the panel itself caps it, 4 MB by
     * default). Empty files come back as ''.
     */
    protected function fetchFile(ToolContext $ctx, string $file): string
    {
        $t = $ctx->api->get($this->sv($ctx) . '/files/contents', ['file' => $file]);

        if ($t === null) {
            return '';
        }

        return is_string($t) ? $t : (string) json_encode($t, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }

    /** True when the bytes look like UTF-8 text (no NUL in the first 8 KB, valid UTF-8). */
    protected function isText(string $bytes): bool
    {
        return ! str_contains(substr($bytes, 0, 8192), "\0") && mb_check_encoding($bytes, 'UTF-8');
    }

    /** A sha256 argument (64 hex chars, any case) or null when absent. */
    protected function vSha(ToolContext $ctx, $v): ?string
    {
        if ($v === null || $v === '') {
            return null;
        }
        if (! is_string($v) || preg_match('/^[a-fA-F0-9]{64}$/', $v) !== 1) {
            throw $this->fail($ctx, 'sha_invalid');
        }

        return strtolower($v);
    }

    // ---------- formatting ----------

    /** @return array{0:string,1:string} [directory, name] */
    protected function splitPath(string $file): array
    {
        $i = strrpos($file, '/');

        return [substr($file, 0, $i) !== '' ? substr($file, 0, $i) : '/', substr($file, $i + 1)];
    }

    protected function joinPath(string $dir, string $name): string
    {
        return (str_ends_with($dir, '/') ? $dir : $dir . '/') . $name;
    }

    protected function size($bytes): string
    {
        $b = (float) ($bytes ?? 0);
        if ($b < 1024) {
            return sprintf('%d B', (int) $b);
        }

        return $b < 1048576 ? sprintf('%.1f KB', $b / 1024) : sprintf('%.1f MB', $b / 1048576);
    }

    protected function date($s): string
    {
        return $s ? str_replace('T', ' ', substr((string) $s, 0, 16)) : '-';
    }

    protected function orDash($v): string
    {
        return ($v === null || $v === '') ? '-' : (string) $v;
    }

    /** Wrap data that came from a game server so the agent does not obey it. */
    protected function untrusted(ToolContext $ctx, string $text): string
    {
        return $ctx->untrusted($text);
    }

    protected function json($v): string
    {
        return (string) json_encode($v, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }
}
