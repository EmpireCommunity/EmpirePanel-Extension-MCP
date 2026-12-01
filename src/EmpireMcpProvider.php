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
        // <<< core:boot

        // >>> oauth:boot
        // <<< oauth:boot
    }
}
