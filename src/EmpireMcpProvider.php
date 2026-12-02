<?php

namespace EmpireMcp;

use Pterodactyl\Extensions\ExtensionProvider;

/**
 * EmpirePanel MCP — service provider.
 *
 * Shared file: each area adds its registration ONLY inside its own marked block.
 * See docs/SPEC.md §3.
 */
class EmpireMcpProvider extends ExtensionProvider
{
    public function register(): void
    {
        // >>> core:register
        // Settings is shared so its definitions are built once; tools are discovered once per process.
        $this->app->singleton(\EmpireMcp\Support\Settings::class, fn () => new \EmpireMcp\Support\Settings($this->settings()));
        $this->app->singleton(\EmpireMcp\Mcp\ToolRegistry::class);
        // <<< core:register

        // >>> oauth:register
        // <<< oauth:register
    }

    public function boot(): void
    {
        // routes/client.php → /api/client/extensions/empire-mcp, routes/admin.php → /api/admin/extensions/empire-mcp
        $this->registerApiRoutes();
        // routes/root.php → /mcp (MCP endpoint + OAuth), public, throttled by the panel
        $this->registerRootRoutes($this->extensionPath('routes', 'root.php'));
        $this->loadExtensionTranslations();

        // >>> core:boot (settings definitions, rate limiter, audit pruning)
        // Admin settings (docs/SPEC.md §4.1). The per-call rate limit uses Laravel's RateLimiter directly (Policy::hit()).
        $this->registerSettings($this->app->make(\EmpireMcp\Support\Settings::class)->definition());
        // Activity-log entries created by a signed loopback request from this extension get the property via: mcp.
        \EmpireMcp\Support\ActivityTag::listen();
        // Audit rows are also pruned with a 1 % chance on every write.
        $this->registerSchedule(function (\Illuminate\Console\Scheduling\Schedule $schedule): void {
            $schedule->call(static fn () => \EmpireMcp\Mcp\Audit::prune())->daily()->name('empire-mcp-audit-prune');
        });
        // <<< core:boot

        // >>> oauth:boot
        // Daily housekeeping of OAuth clients, spent tokens and lapsed connections.
        $this->registerSchedule(function (\Illuminate\Console\Scheduling\Schedule $schedule): void {
            $schedule->call(static fn () => \EmpireMcp\OAuth\Pruner::run())->daily()->name('empire-mcp-oauth-prune');
        });

        // Discovery at the site root (RFC 9728 / RFC 8414 / OIDC path insertion for a server at /mcp). A manifest
        // cannot claim /.well-known (the prefix must start with a letter), so these are plain routes added from the
        // provider, as pandadevv/panel-mcp does. The panel's SPA catch-all is a fallback route, so they match first;
        // tests/OAuth/discovery.php proves it on beta.4, with and without route:cache. No session, no CSRF.
        \Illuminate\Support\Facades\Route::middleware([\EmpireMcp\Http\Middleware\OAuthCors::class, 'throttle:120,1,empire-mcp-wellknown'])->group(function (): void {
            $metadata = \EmpireMcp\Http\Controllers\OAuthMetadataController::class;
            foreach ([
                '/.well-known/oauth-protected-resource' => 'protectedResource',
                '/.well-known/oauth-protected-resource/mcp' => 'protectedResource',
                '/.well-known/oauth-authorization-server' => 'authorizationServer',
                '/.well-known/oauth-authorization-server/mcp' => 'authorizationServer',
                '/.well-known/openid-configuration/mcp' => 'authorizationServer',
            ] as $uri => $method) {
                \Illuminate\Support\Facades\Route::match(['GET', 'OPTIONS'], $uri, [$metadata, $method])
                    ->name('empire-mcp.wellknown.'.trim(str_replace('/', '.', $uri), '.'));
            }
        });
        // <<< oauth:boot
    }
}
