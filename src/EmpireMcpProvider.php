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
        // <<< oauth:boot
    }
}
