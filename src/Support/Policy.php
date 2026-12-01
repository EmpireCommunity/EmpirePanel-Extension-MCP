<?php

declare(strict_types=1);

namespace EmpireMcp\Support;

use EmpireMcp\Mcp\Tool;
use Illuminate\Support\Facades\RateLimiter;
use Pterodactyl\Models\User;

/**
 * The access policy of one user (SPEC §6.4), evaluated in this order:
 * admin `enabled` → `access_mode` (root administrators always pass every mode, `listed` included) → user `enabled` → group → level →
 * server allow-list → rate limit. Every denial is a localized sentence.
 *
 * Tools use: level(), levelAtLeast(), allowsServer(), serverFilter(), allowsGroup().
 */
final class Policy
{
    private const array RANK = ['read' => 0, 'standard' => 1, 'full' => 2];

    private ?array $prefs = null;

    public function __construct(
        public readonly User $user,
        private readonly Settings $settings,
        public readonly string $locale = Locale::FALLBACK,
    ) {}

    /** Reason this user may not use MCP at all (global switch, access mode, own switch), or null. */
    public function denial(): ?string
    {
        $reason = $this->adminDenial();
        if ($reason !== null) {
            return $reason;
        }

        return $this->prefs()['enabled'] ? null : $this->t('user_disabled');
    }

    /** Reason the admin settings keep this user out (global switch, access mode), or null. */
    public function adminDenial(): ?string
    {
        if (! $this->settings->enabled()) {
            return $this->t('disabled');
        }

        if ($this->user->root_admin) {
            return null;
        }

        $mode = $this->settings->accessMode();
        if ($mode === 'admins') {
            return $this->t('not_admin');
        }
        if ($mode === 'listed') {
            $allowed = $this->settings->allowedUsers();
            $names = [mb_strtolower((string) $this->user->username), mb_strtolower((string) $this->user->email)];
            if (array_intersect($names, $allowed) === []) {
                return $this->t('not_listed');
            }
        }

        return null;
    }

    public function allowed(): bool
    {
        return $this->denial() === null;
    }

    /** The user's stored preferences (defaults filled, not clamped). */
    public function prefs(): array
    {
        return $this->prefs ??= $this->settings->prefs($this->user);
    }

    /** Effective level = min(user level, admin max_level). */
    public function level(): string
    {
        return $this->settings->effective($this->prefs())['level'];
    }

    public function levelAtLeast(string $level): bool
    {
        return (self::RANK[$this->level()] ?? 0) >= (self::RANK[$level] ?? 99);
    }

    /** @return list<string> effective groups = user groups ∩ admin enabled groups */
    public function groups(): array
    {
        return $this->settings->effective($this->prefs())['groups'];
    }

    public function allowsGroup(string $group): bool
    {
        return in_array($group, $this->groups(), true);
    }

    /** Reason the tool may not be used (group, level), or null. Does not check the global/user switches. */
    public function toolDenial(Tool $tool): ?string
    {
        if (! $this->allowsGroup($tool->group())) {
            return $this->t('group_off', ['group' => $tool->group()]);
        }
        if (! $this->levelAtLeast($tool->level())) {
            return $this->t('level_low', ['level' => $tool->level()]);
        }

        return null;
    }

    public function allowsTool(Tool $tool): bool
    {
        return $this->toolDenial($tool) === null;
    }

    /** True when the 8-character identifier is on the allow-list (`all_servers` = every current and future server). */
    public function allowsServer(string $identifier): bool
    {
        $prefs = $this->prefs();

        return $prefs['all_servers'] || in_array(strtolower(substr($identifier, 0, 8)), $prefs['servers'], true);
    }

    /** Reason for a server denial, or null when allowed. */
    public function serverDenial(string $identifier): ?string
    {
        return $this->allowsServer($identifier) ? null : $this->t('server_denied', ['server' => substr($identifier, 0, 8)]);
    }

    /**
     * Identifiers the agent may touch, or null when every server is allowed. For list_servers:
     * `$f = $policy->serverFilter(); if ($f !== null) keep only identifiers in $f`.
     *
     * @return list<string>|null
     */
    public function serverFilter(): ?array
    {
        $prefs = $this->prefs();

        return $prefs['all_servers'] ? null : $prefs['servers'];
    }

    /** Keep only the allowed rows. `$identifierOf` maps a row to its 8-character identifier. */
    public function filterServers(array $rows, callable $identifierOf): array
    {
        $allowed = $this->serverFilter();
        if ($allowed === null) {
            return array_values($rows);
        }

        return array_values(array_filter($rows, static fn ($row): bool => in_array(strtolower(substr((string) $identifierOf($row), 0, 8)), $allowed, true)));
    }

    /**
     * Count one tool call against the per-user rate limit.
     *
     * @return int|null seconds to wait when the limit is exceeded, null when the call may proceed
     */
    public function hit(): ?int
    {
        $key = 'empire-mcp:rate:'.$this->user->id;
        $max = max(1, $this->settings->int('rate_limit_per_minute'));

        if (RateLimiter::tooManyAttempts($key, $max)) {
            return max(1, RateLimiter::availableIn($key));
        }
        RateLimiter::hit($key, 60);

        return null;
    }

    public function rateLimitedMessage(int $seconds): string
    {
        return $this->t('rate_limited', ['seconds' => $seconds]);
    }

    private function t(string $key, array $replace = []): string
    {
        return Locale::t('policy.'.$key, $replace, $this->locale);
    }
}
