<?php

declare(strict_types=1);

namespace EmpireMcp\Mcp;

use RuntimeException;

/** Bearer authentication failed. `tokenSent` adds `error="invalid_token"` to WWW-Authenticate. */
final class AuthException extends RuntimeException
{
    public function __construct(public readonly bool $tokenSent, public readonly bool $unavailable = false)
    {
        parent::__construct('Unauthorized');
    }
}
