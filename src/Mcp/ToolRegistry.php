<?php

declare(strict_types=1);

namespace EmpireMcp\Mcp;

use EmpireMcp\Support\Locale;
use EmpireMcp\Support\Policy;
use EmpireMcp\Support\Settings;
use Throwable;

/**
 * Discovers the tool classes in src/Mcp/Tools/ and builds their MCP definitions (SPEC §6.1, §6.3).
 *
 * Every non-abstract subclass of Tool found as `src/Mcp/Tools/<Name>.php` (class `EmpireMcp\Mcp\Tools\<Name>`)
 * is instantiated through the container, so tool constructors may type-hint services.
 */
class ToolRegistry
{
    /** @var array<string, Tool>|null */
    private ?array $tools = null;

    public function __construct(private readonly ?string $directory = null) {}

    /** Register a tool by hand (tests). */
    public function register(Tool $tool): void
    {
        $this->tools ??= $this->discover();
        $this->tools[$tool->name()] = $tool;
    }

    /** @return array<string, Tool> keyed by tool name */
    public function all(): array
    {
        return $this->tools ??= $this->discover();
    }

    public function get(string $name): ?Tool
    {
        return $this->all()[$name] ?? null;
    }

    /**
     * Definitions of the tools this user may use, in the user's locale.
     *
     * @return list<array<string, mixed>>
     */
    public function definitionsFor(Policy $policy): array
    {
        $out = [];
        foreach ($this->all() as $tool) {
            if ($policy->toolDenial($tool) === null) {
                $out[] = $this->definition($tool, $policy->locale);
            }
        }

        return $out;
    }

    /** The MCP tool definition (name, description, inputSchema, annotations). */
    public function definition(Tool $tool, string $locale): array
    {
        return $this->withLocale($locale, function () use ($tool, $locale): array {
            $properties = [];
            $required = [];

            if ($tool->usesServer()) {
                $properties['server'] = ['type' => 'string', 'description' => Locale::t('mcp.param_server', [], $locale)];
                $required[] = 'server';
            }
            foreach ($tool->properties() as $key => $schema) {
                $properties[$key] = $schema;
            }
            foreach ($tool->required() as $key) {
                if (! in_array($key, $required, true)) {
                    $required[] = $key;
                }
            }
            if ($tool->mutates()) {
                $properties['confirm'] = ['type' => 'boolean', 'description' => Locale::t('mcp.param_confirm', [], $locale)];
                $required[] = 'confirm';
            }

            $schema = [
                'type' => 'object',
                'properties' => $properties === [] ? new \stdClass : $properties,
                'additionalProperties' => false,
            ];
            if ($required !== []) {
                $schema['required'] = $required;
            }

            $description = $this->translated('tools.'.$tool->name().'.description', [], $locale) ?? $tool->name();
            if ($tool->mutates()) {
                $description .= ' '.Locale::t('mcp.mutating_note', [], $locale);
            }

            return [
                'name' => $tool->name(),
                'description' => $description,
                'inputSchema' => $schema,
                'annotations' => $tool->mutates()
                    ? ['destructiveHint' => true]
                    : ['readOnlyHint' => $tool->level() === 'read'],
            ];
        });
    }

    /**
     * The localized confirmation summary of a mutating tool (`tools.<name>.confirm`), with `:placeholders`
     * filled from the call's scalar arguments (lists are joined with ", "; values are cut to 200 characters).
     */
    public function confirmSummary(Tool $tool, array $args, string $locale): string
    {
        $replace = [];
        foreach ($args as $key => $value) {
            if (! is_string($key)) {
                continue;
            }
            if (is_array($value)) {
                $value = implode(', ', array_map(static fn ($v): string => is_scalar($v) ? (string) $v : '', array_slice($value, 0, 20)));
            } elseif (is_bool($value)) {
                $value = $value ? 'true' : 'false';
            } elseif (! is_scalar($value)) {
                continue;
            }
            $replace[$key] = mb_substr((string) $value, 0, 200);
        }

        return $this->translated('tools.'.$tool->name().'.confirm', $replace, $locale) ?? $tool->name();
    }

    /** Run a closure with the app translator set to a locale, so tools may call plain `trans()`. */
    public function withLocale(string $locale, callable $callback): mixed
    {
        $previous = app()->getLocale();
        app()->setLocale($locale);
        try {
            return $callback();
        } finally {
            app()->setLocale($previous);
        }
    }

    private function translated(string $key, array $replace, string $locale): ?string
    {
        $full = 'ext-empire-mcp::'.$key;
        if (! trans()->has($full, $locale)) {
            return null;
        }

        return (string) trans($full, $replace, $locale);
    }

    /** @return array<string, Tool> */
    private function discover(): array
    {
        $dir = $this->directory ?? __DIR__.'/Tools';
        $tools = [];

        foreach (glob(rtrim($dir, '/\\').'/*.php') ?: [] as $file) {
            $class = 'EmpireMcp\\Mcp\\Tools\\'.basename($file, '.php');
            try {
                if (! class_exists($class) || ! is_subclass_of($class, Tool::class)) {
                    continue;
                }
                if ((new \ReflectionClass($class))->isAbstract()) {
                    continue;
                }
                $tool = app()->make($class);
            } catch (Throwable $e) {
                report($e);

                continue;
            }
            $tools[$tool->name()] = $tool;
        }
        $order = array_flip(Settings::GROUPS);
        uasort($tools, static fn (Tool $a, Tool $b): int => [$order[$a->group()] ?? 99, $a->name()] <=> [$order[$b->group()] ?? 99, $b->name()]);

        return $tools;
    }
}
