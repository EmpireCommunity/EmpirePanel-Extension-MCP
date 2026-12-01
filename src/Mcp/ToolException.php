<?php

declare(strict_types=1);

namespace EmpireMcp\Mcp;

use RuntimeException;

/**
 * An error whose message is already translated and safe to show to the agent/user.
 * `status` carries the panel HTTP status when it came from the panel (0 otherwise).
 */
class ToolException extends RuntimeException
{
    public function __construct(string $message, public readonly int $status = 0)
    {
        parent::__construct($message);
    }
}
