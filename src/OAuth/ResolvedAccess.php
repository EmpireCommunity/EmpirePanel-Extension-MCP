<?php

declare(strict_types=1);

namespace EmpireMcp\OAuth;

/** What an OAuth access token resolves to (docs/SPEC.md §5.1). */
final readonly class ResolvedAccess
{
    public function __construct(
        public int $userId,
        /** Plaintext `ptlc_` Client API key used for loopback calls. Never log it. */
        public string $apiKey,
        public ?int $connectionId,
        public string $clientName,
    ) {}
}
