<?php

declare(strict_types=1);

namespace EmpireMcp\Support;

use Illuminate\Support\Facades\Validator;
use Pterodactyl\Models\User;
use Pterodactyl\Services\Extensions\ExtensionSettingDefinition as Def;
use Pterodactyl\Services\Extensions\ExtensionSettings;
use Pterodactyl\Services\Extensions\ExtensionSettingsDefinition;

/**
 * Admin (global) settings of SPEC §4.1 and per-user preferences of SPEC §4.2.
 *
 * Global settings are registered with the panel (`registerSettings`) so unsaved values read as their
 * defaults; this class owns the definitions and exposes typed getters. Per-user preferences are stored under
 * the key `prefs` of the user's extension settings scope.
 */
final class Settings
{
    public const array LEVELS = ['read', 'standard', 'full'];

    public const array ACCESS_MODES = ['all', 'listed', 'admins'];

    public const array GROUPS = [
        'servers', 'power', 'console', 'startup', 'files', 'mods',
        'backups', 'databases', 'schedules', 'network', 'users', 'reinstall', 'admin',
    ];

    /** Root-only tools (panel-wide administration). Opt-in per user and only for root administrators. */
    public const string ADMIN_GROUP = 'admin';

    public const string DEFAULT_DOWNLOAD_DOMAINS = 'cdn.modrinth.com, edge.forgecdn.net, mediafilez.forgecdn.net, github.com, objects.githubusercontent.com, release-assets.githubusercontent.com, raw.githubusercontent.com, maven.neoforged.net, maven.minecraftforge.net, maven.fabricmc.net, meta.fabricmc.net';

    private const string TAB_GENERAL = 'General';

    private const string TAB_SECURITY = 'Security and limits';

    private const string TAB_ADDRESSES = 'Addresses shown to users';

    private const string TAB_ADVANCED = 'Advanced';

    private ?ExtensionSettingsDefinition $definition = null;

    /** @var list<Def>|null */
    private ?array $defs = null;

    public function __construct(private readonly ExtensionSettings $store) {}

    // ---------------------------------------------------------------- admin settings

    /** The definition to hand to `registerSettings()`. */
    public function definition(): ExtensionSettingsDefinition
    {
        return $this->definition ??= new ExtensionSettingsDefinition($this->store, $this->defs());
    }

    public function get(string $key): mixed
    {
        return $this->definition()->get($key);
    }

    public function bool(string $key): bool
    {
        return (bool) $this->get($key);
    }

    public function int(string $key): int
    {
        return (int) $this->get($key);
    }

    public function string(string $key): string
    {
        return (string) ($this->get($key) ?? '');
    }

    public function enabled(): bool
    {
        return $this->bool('enabled');
    }

    public function accessMode(): string
    {
        return $this->string('access_mode');
    }

    /** Admin switch for the root-only `admin` tool group (default off). */
    public function allowAdminTools(): bool
    {
        return $this->bool('allow_admin_tools');
    }

    /** Whether the user is e-mailed when a new agent connects (default on). */
    public function notifyOnConnect(): bool
    {
        return $this->bool('notify_on_connect');
    }

    public function maxLevel(): string
    {
        return $this->string('max_level');
    }

    /** @return list<string> admin-enabled groups, in canonical order */
    public function enabledGroups(): array
    {
        $value = $this->get('enabled_groups');

        return array_values(array_intersect(self::GROUPS, is_array($value) ? $value : []));
    }

    /** @return list<string> lower-cased usernames/emails */
    public function allowedUsers(): array
    {
        $parts = preg_split('/[\s,;]+/', mb_strtolower($this->string('allowed_users'))) ?: [];

        return array_values(array_unique(array_filter($parts, static fn (string $p): bool => $p !== '')));
    }

    /** @return list<string> lower-cased hostnames `pull_url` may fetch from */
    public function downloadDomains(): array
    {
        $parts = preg_split('/[\s,;]+/', mb_strtolower($this->string('download_domains'))) ?: [];
        $hosts = [];
        foreach ($parts as $part) {
            $part = ltrim(trim($part), '.');
            if ($part !== '' && preg_match('/^[a-z0-9]([a-z0-9.-]*[a-z0-9])?$/', $part) === 1) {
                $hosts[] = $part;
            }
        }

        return array_values(array_unique($hosts));
    }

    /**
     * The values handed to tools through `ToolContext::$limits`.
     *
     * @return array{read_bytes: int, write_bytes: int, download_domains: list<string>, sftp_host: string, database_host_note: string}
     */
    public function limits(): array
    {
        return [
            'read_bytes' => $this->int('max_read_kb') * 1024,
            'write_bytes' => $this->int('max_write_kb') * 1024,
            'download_domains' => $this->downloadDomains(),
            'sftp_host' => $this->string('sftp_host'),
            'database_host_note' => $this->string('database_host_note'),
        ];
    }

    /** Every admin setting as `key => value` (no secrets exist among them). */
    public function all(): array
    {
        return $this->definition()->publicSettings();
    }

    /**
     * Validate and save admin settings. Accepts `enabled_groups` as a list or a comma separated string.
     *
     * @param  array<string, mixed>  $input
     * @return array<string, mixed> the saved settings
     *
     * @throws \Illuminate\Validation\ValidationException
     */
    public function update(array $input): array
    {
        $known = array_map(static fn (Def $d): string => $d->input, $this->defs());
        $input = array_intersect_key($input, array_flip($known));

        if (isset($input['enabled_groups']) && is_string($input['enabled_groups'])) {
            $input['enabled_groups'] = array_values(array_filter(array_map('trim', explode(',', $input['enabled_groups'])), static fn (string $g): bool => $g !== ''));
        }

        $validated = Validator::make($input, $this->definition()->validationRules())->validate();
        $this->definition()->update(array_intersect_key($validated, array_flip($known)));

        return $this->all();
    }

    // ---------------------------------------------------------------- per-user preferences

    /** The stored preferences with defaults filled in (not clamped by admin limits). */
    public function prefs(User $user): array
    {
        $raw = $this->store->forUser($user)->get('prefs');

        return $this->normalizePrefs(is_array($raw) ? $raw : []);
    }

    /**
     * Merge a partial change into the user's preferences and save.
     *
     * @param  array<string, mixed>  $changes  already validated
     */
    public function savePrefs(User $user, array $changes): array
    {
        $prefs = $this->normalizePrefs(array_replace($this->prefs($user), $changes));
        $this->store->forUser($user)->set('prefs', $prefs);

        return $prefs;
    }

    /**
     * @param  array<string, mixed>  $in
     * @return array{enabled: bool, all_servers: bool, servers: list<string>, level: string, groups: list<string>}
     */
    public function normalizePrefs(array $in): array
    {
        $servers = [];
        foreach (is_array($in['servers'] ?? null) ? $in['servers'] : [] as $id) {
            $id = is_string($id) ? strtolower(trim($id)) : '';
            if (preg_match('/^[a-f0-9]{8}$/', $id) === 1) {
                $servers[$id] = $id;
            }
        }

        $groups = array_key_exists('groups', $in) && is_array($in['groups'])
            ? array_values(array_intersect(self::GROUPS, $in['groups']))
            : array_values(array_diff($this->enabledGroups(), [self::ADMIN_GROUP])); // admin tools are opt-in

        return [
            'enabled' => ! array_key_exists('enabled', $in) || (bool) $in['enabled'],
            'all_servers' => ! array_key_exists('all_servers', $in) || (bool) $in['all_servers'],
            'servers' => array_slice(array_values($servers), 0, 1000),
            'level' => in_array($in['level'] ?? null, self::LEVELS, true) ? $in['level'] : 'standard',
            'groups' => $groups,
        ];
    }

    /**
     * Preferences clamped by the admin limits: effective level = min(user, admin max_level),
     * effective groups = user groups ∩ admin enabled groups.
     *
     * @return array{level: string, groups: list<string>}
     */
    public function effective(array $prefs): array
    {
        $rank = array_flip(self::LEVELS);
        $max = $this->maxLevel();
        $level = ($rank[$prefs['level']] ?? 1) <= ($rank[$max] ?? 2) ? $prefs['level'] : $max;

        return ['level' => $level, 'groups' => array_values(array_intersect($this->enabledGroups(), $prefs['groups']))];
    }

    // ---------------------------------------------------------------- definitions

    /** @return list<Def> */
    private function defs(): array
    {
        if ($this->defs !== null) {
            return $this->defs;
        }

        $groupOptions = array_map(static fn (string $g): array => ['value' => $g, 'label' => ucfirst($g)], self::GROUPS);
        $oneOf = static fn (array $allowed, string $default): \Closure => static fn (mixed $v): string => in_array($v, $allowed, true) ? $v : $default;
        $clamp = static fn (int $min, int $max, int $default): \Closure => static fn (mixed $v): int => is_numeric($v) ? max($min, min($max, (int) $v)) : $default;
        $text = static fn (mixed $v): string => trim((string) ($v ?? ''));
        $host = '/^[A-Za-z0-9]([A-Za-z0-9.-]*[A-Za-z0-9])?(:\d{1,5})?$/';

        return $this->defs = [
            Def::make('enabled', 'enabled', true, ['boolean'])
                ->label('Enable MCP')->help('Global switch. When off, /mcp answers 503 and no new agent can be connected.')
                ->tab(self::TAB_GENERAL)->field('toggle')->frontend()->frontendType('boolean')
                ->normalizeUsing(static fn (mixed $v): bool => $v === null ? true : (bool) $v),
            Def::make('access_mode', 'access_mode', 'admins', ['required', 'in:'.implode(',', self::ACCESS_MODES)])
                ->label('Who can use MCP')->help('Administrators only (safe default), a list of users, or everyone.')
                ->tab(self::TAB_GENERAL)
                ->field('select', [
                    ['value' => 'admins', 'label' => 'Administrators only'],
                    ['value' => 'listed', 'label' => 'Listed users'],
                    ['value' => 'all', 'label' => 'Everyone'],
                ])->normalizeUsing($oneOf(self::ACCESS_MODES, 'admins')),
            Def::make('allowed_users', 'allowed_users', '')
                ->label('Allowed users')->help('Usernames or e-mails, separated by commas or new lines (used when "Listed users").')
                ->tab(self::TAB_GENERAL)->textarea(5000),
            Def::make('max_level', 'max_level', 'full', ['required', 'in:'.implode(',', self::LEVELS)])
                ->label('Highest access level')->help('Read: look only. Standard: also change things. Full: also destructive actions.')
                ->tab(self::TAB_GENERAL)
                ->field('select', [
                    ['value' => 'read', 'label' => 'Read'],
                    ['value' => 'standard', 'label' => 'Standard'],
                    ['value' => 'full', 'label' => 'Full'],
                ])->normalizeUsing($oneOf(self::LEVELS, 'full')),
            Def::make('enabled_groups', 'enabled_groups', self::GROUPS)
                ->label('Available tool groups')->help('Groups of tools users may enable.')
                ->tab(self::TAB_GENERAL)->multiselect($groupOptions),
            Def::make('server_name', 'server_name', 'pterodactyl', ['required', 'string', 'regex:/^[A-Za-z0-9][A-Za-z0-9._-]{0,63}$/'])
                ->label('MCP server name')->help('Name shown in the copy prompt and the agent instructions (letters, digits, dot, dash, underscore).')
                ->tab(self::TAB_GENERAL)->field('text')->frontend()->frontendType('string')
                ->normalizeUsing(static fn (mixed $v): string => preg_match('/^[A-Za-z0-9][A-Za-z0-9._-]{0,63}$/', (string) $v) === 1 ? (string) $v : 'pterodactyl'),

            Def::make('accept_api_keys', 'accept_api_keys', true, ['boolean'])
                ->label('Accept API keys')->help('Also accept a raw client API key (ptlc_...) as Bearer token, for agents without OAuth.')
                ->tab(self::TAB_SECURITY)->field('toggle')
                ->normalizeUsing(static fn (mixed $v): bool => $v === null ? true : (bool) $v),
            Def::make('allow_admin_tools', 'allow_admin_tools', false, ['boolean'])
                ->label('Allow administrator tools')->help('Lets root administrators use the panel-wide admin tools (create or delete servers, nodes, ...) through MCP. Off by default; each admin must also turn the group on in their own settings.')
                ->tab(self::TAB_SECURITY)->field('toggle')
                ->normalizeUsing(static fn (mixed $v): bool => $v === null ? false : (bool) $v),
            Def::make('notify_on_connect', 'notify_on_connect', true, ['boolean'])
                ->label('E-mail on new connection')->help('E-mail the user when a new AI agent connects to their account. Skipped silently when the panel has no mail configured.')
                ->tab(self::TAB_SECURITY)->field('toggle')
                ->normalizeUsing(static fn (mixed $v): bool => $v === null ? true : (bool) $v),
            Def::make('access_token_ttl', 'access_token_ttl', 3600, ['required', 'integer', 'min:300', 'max:86400'])
                ->label('Access token lifetime (seconds)')->tab(self::TAB_SECURITY)->field('number')->normalizeUsing($clamp(300, 86400, 3600)),
            Def::make('refresh_token_ttl_days', 'refresh_token_ttl_days', 30, ['required', 'integer', 'min:1', 'max:365'])
                ->label('Refresh token lifetime (days)')->tab(self::TAB_SECURITY)->field('number')->normalizeUsing($clamp(1, 365, 30)),
            Def::make('max_connections_per_user', 'max_connections_per_user', 10, ['required', 'integer', 'min:1', 'max:100'])
                ->label('Connections per user')->help('Active agent connections one user may have.')
                ->tab(self::TAB_SECURITY)->field('number')->normalizeUsing($clamp(1, 100, 10)),
            Def::make('rate_limit_per_minute', 'rate_limit_per_minute', 120, ['required', 'integer', 'min:1', 'max:10000'])
                ->label('Tool calls per minute')->help('Per user.')
                ->tab(self::TAB_SECURITY)->field('number')->normalizeUsing($clamp(1, 10000, 120)),
            Def::make('max_read_kb', 'max_read_kb', 256, ['required', 'integer', 'min:1', 'max:4096'])
                ->label('Largest file the agent can read (KB)')->tab(self::TAB_SECURITY)->field('number')->normalizeUsing($clamp(1, 4096, 256)),
            Def::make('max_write_kb', 'max_write_kb', 512, ['required', 'integer', 'min:1', 'max:4096'])
                ->label('Largest file the agent can write (KB)')->tab(self::TAB_SECURITY)->field('number')->normalizeUsing($clamp(1, 4096, 512)),
            Def::make('download_domains', 'download_domains', self::DEFAULT_DOWNLOAD_DOMAINS)
                ->label('Download sites')->help('Hosts the "download from URL" tool accepts (exact or subdomain). Empty turns the tool off.')
                ->tab(self::TAB_SECURITY)->textarea(2000),
            Def::make('audit_retention_days', 'audit_retention_days', 180, ['required', 'integer', 'min:1', 'max:3650'])
                ->label('Keep the action log (days)')->tab(self::TAB_SECURITY)->field('number')->normalizeUsing($clamp(1, 3650, 180)),

            Def::make('sftp_host', 'sftp_host', '', ['nullable', 'string', 'max:255', 'regex:'.$host])
                ->label('SFTP host')->help('Overrides the SFTP address shown to users (host or host:port). Empty = what the panel reports.')
                ->tab(self::TAB_ADDRESSES)->field('text')->normalizeUsing($text),
            Def::make('database_host_note', 'database_host_note', '', ['nullable', 'string', 'max:500'])
                ->label('Database host note')->help('Text appended to database host output, e.g. "internal only, reachable from game servers".')
                ->tab(self::TAB_ADDRESSES)->field('text')->normalizeUsing($text),
            Def::make('extra_instructions', 'extra_instructions', '')
                ->label('Extra agent instructions')->help('Appended to the instructions agents receive when they connect.')
                ->tab(self::TAB_ADDRESSES)->textarea(2000),

            Def::make('internal_api_url', 'internal_api_url', '', ['nullable', 'string', 'max:255', 'regex:#^https?://[^\s/?\#]+(/[^\s?\#]*)?$#'])
                ->label('Internal API URL')->help('Base URL for the panel calling its own API, e.g. http://127.0.0.1. Empty = the panel URL.')
                ->tab(self::TAB_ADVANCED)->field('text')
                ->normalizeUsing(static fn (mixed $v): string => rtrim(trim((string) ($v ?? '')), '/')),
            Def::make('internal_api_host', 'internal_api_host', '', ['nullable', 'string', 'max:255', 'regex:'.$host])
                ->label('Internal API host header')->help('Host header for internal calls when the internal URL is an IP. Empty = host of the panel URL.')
                ->tab(self::TAB_ADVANCED)->field('text')->normalizeUsing($text),
        ];
    }
}
