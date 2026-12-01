<?php

declare(strict_types=1);

namespace EmpireMcp\Mcp;

/**
 * Contract of every MCP tool (SPEC §6.1). One class per tool in src/Mcp/Tools/.
 *
 * The registry builds the JSON schema: it adds the required "server" parameter when usesServer() and the
 * required "confirm" boolean when mutates(). properties() is evaluated with the app locale set to the user's
 * locale, so plain `trans('ext-empire-mcp::tools.<name>.params.<param>')` calls are localized.
 */
abstract class Tool
{
    /** snake_case English name, e.g. 'list_servers'. */
    abstract public function name(): string;

    /** One of the groups of SPEC §6.2. */
    abstract public function group(): string;

    /** 'read' | 'standard' | 'full'. */
    abstract public function level(): string;

    /** Adds a required "server" (8-character identifier) parameter. */
    public function usesServer(): bool
    {
        return true;
    }

    /**
     * Translation key prefix (namespace-relative): `<langKey>.description`, `<langKey>.params.<param>` and
     * `<langKey>.confirm` live in `resources/lang/<locale>/`. Admin tools override this with `tools_admin.<name>`.
     */
    public function langKey(): string
    {
        return 'tools.'.$this->name();
    }

    /**
     * Root-only tools are hidden from `tools/list` and refused in `tools/call` unless the user is a root administrator
     * AND the admin setting `allow_admin_tools` is on. They use `ToolContext::application()`.
     */
    public function rootOnly(): bool
    {
        return false;
    }

    /** Adds a required "confirm" boolean parameter and marks the tool destructive. */
    public function mutates(): bool
    {
        return false;
    }

    /** JSON-schema properties WITHOUT server/confirm; descriptions via trans. */
    abstract public function properties(): array;

    /** @return list<string> */
    public function required(): array
    {
        return [];
    }

    /** Runs the tool and returns the text for the agent. Throw ToolException for user-facing errors. */
    abstract public function handle(array $args, ToolContext $ctx): string;
}
