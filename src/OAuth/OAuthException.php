<?php

declare(strict_types=1);

namespace EmpireMcp\OAuth;

use RuntimeException;

/** An RFC 6749 error: `error` code plus a human readable description (English, protocol level). */
final class OAuthException extends RuntimeException
{
    public function __construct(
        public readonly string $error,
        string $description,
        public readonly int $status = 400,
    ) {
        parent::__construct($description);
    }
}
