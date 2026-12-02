<?php

declare(strict_types=1);

namespace EmpireMcp\Mcp;

use EmpireMcp\Support\Policy;
use Pterodactyl\Models\User;

/** An authenticated MCP request: who, with which key, in which locale, under which policy. */
final readonly class McpSession
{
    public function __construct(
        public User $user,
        public string $apiKey,
        public ?int $connectionId,
        public string $clientName,
        public string $locale,
        public Policy $policy,
    ) {}
}
