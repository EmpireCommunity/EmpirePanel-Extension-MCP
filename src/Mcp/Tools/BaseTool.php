<?php

namespace EmpireMcp\Mcp\Tools;

use EmpireMcp\Mcp\Tool;
use EmpireMcp\Mcp\ToolContext;
use EmpireMcp\Mcp\ToolException;

/**
 * Shared helpers for every tool: translation, JSON-schema property builders,
 * input validation (ported 1:1 from the stdio MCP) and output formatting.
 *
 * All user-facing text lives in resources/lang/{en,pt_BR}/tools.php under
 * `tools.<tool name>.{description,params.*,confirm,out.*}`, `tools.errors.*`,
 * `tools.labels.*` and `tools.common.*`.
 */
abstract class BaseTool extends Tool
{
    // ---------- translation ----------

    protected function tr(ToolContext $ctx, string $key, array $replace = []): string
    {
        return (string) trans('ext-empire-mcp::tools.' . $key, $replace, $ctx->locale);
    }

    /** Output string of this tool: tools.<name>.out.<key>. */
    protected function out(ToolContext $ctx, string $key, array $replace = []): string
    {
        return $this->tr($ctx, $this->name() . '.out.' . $key, $replace);
    }

    protected function fail(ToolContext $ctx, string $key, array $replace = []): ToolException
    {
        return new ToolException($this->tr($ctx, 'errors.' . $key, $replace));
    }

    protected function label(ToolContext $ctx, string $key): string
    {
        return $this->tr($ctx, 'labels.' . $key);
    }

    // ---------- schema ----------

    private function desc(string $param): string
    {
        return (string) trans('ext-empire-mcp::tools.' . $this->name() . '.params.' . $param);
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
