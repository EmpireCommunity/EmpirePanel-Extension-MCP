<?php

declare(strict_types=1);

namespace EmpireMcp\OAuth;

use Pterodactyl\Models\User;

/** Translation helper for the `oauth` language group, using the user's panel language. */
final class OAuthText
{
    /** @param array<string, scalar> $replace */
    public static function t(string $key, array $replace = [], ?User $user = null): string
    {
        $locale = null;
        if ($user !== null && is_string($user->language) && $user->language !== '') {
            $candidate = str_replace('-', '_', $user->language);
            if (trans()->hasForLocale('ext-empire-mcp::oauth.'.$key, $candidate)) {
                $locale = $candidate;
            }
        }

        return (string) trans('ext-empire-mcp::oauth.'.$key, $replace, $locale);
    }
}
