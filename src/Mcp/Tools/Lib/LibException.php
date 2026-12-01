<?php

declare(strict_types=1);

namespace EmpireMcp\Mcp\Tools\Lib;

use RuntimeException;

/**
 * Raised by the pure helpers in this folder. The tool that called them turns it into a localized ToolException
 * with `$ctx->error('tools.errors.'.$e->key, $e->replace)`, so the helpers stay free of translation and I/O.
 */
final class LibException extends RuntimeException
{
    /** @param array<string, scalar> $replace */
    public function __construct(public readonly string $key, public readonly array $replace = [])
    {
        parent::__construct($key);
    }
}
