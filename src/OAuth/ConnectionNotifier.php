<?php

declare(strict_types=1);

namespace EmpireMcp\OAuth;

use Illuminate\Support\Facades\Log;
use Pterodactyl\Models\User;
use Throwable;

/**
 * Security notice to the account owner when a NEW agent connects (admin setting `notify_on_connect`).
 * It goes through the panel's own notification/mail system, queued like the panel's account e-mails, and
 * never fails the token exchange. The notice carries no secrets: only the app name, the panel name and
 * the link to the account's connections.
 *
 * The idea of notifying on connect comes from pandadevv/panel-mcp (MIT), `OAuthController::notify()`.
 */
final class ConnectionNotifier
{
    public static function newConnection(User $user, string $clientName): void
    {
        try {
            if (! OAuthConfig::notifyOnConnect() || ! is_string($user->email) || $user->email === '') {
                return;
            }

            $panel = (string) config('app.name', 'Pterodactyl');
            $text = static fn (string $key, array $replace = []): string => OAuthText::t('mail.'.$key, $replace + ['panel' => $panel, 'app' => $clientName], $user);

            $user->notify(new AgentConnected(
                subject: $text('subject'),
                greeting: $text('greeting', ['name' => (string) $user->username]),
                lines: [$text('connected'), $text('not_you')],
                actionText: $text('action'),
                actionUrl: OAuthConfig::baseUrl().'/account/mcp',
            ));
        } catch (Throwable $e) {
            // Mail may be unconfigured or down: the connection itself is fine.
            Log::warning('EmpirePanel MCP: connection notice could not be sent', ['user' => $user->id, 'error' => $e->getMessage()]);
        }
    }
}
