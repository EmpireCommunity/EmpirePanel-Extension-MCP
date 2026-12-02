<?php

declare(strict_types=1);

namespace EmpireMcp\OAuth;

use EmpireMcp\Support\Locale;
use EmpireMcp\Support\Policy;
use EmpireMcp\Support\Settings;
use Pterodactyl\Models\User;

/**
 * Who may grant an agent access (admin settings `enabled`, `access_mode`, `allowed_users`).
 * It delegates to core's {@see Policy::adminDenial()} so the rule has a single implementation: root
 * administrators always pass, everyone else follows `access_mode`. Core's Policy re-checks on every
 * MCP call; this only stops grants and refreshes for users who could not use the connection anyway.
 */
final class AccessGate
{
    /** @return string|null a localized reason when denied, null when allowed */
    public static function denial(User $user): ?string
    {
        return (new Policy($user, app(Settings::class), Locale::resolve($user->language)))->adminDenial();
    }
}
