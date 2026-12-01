<?php

declare(strict_types=1);

namespace EmpireMcp\Mcp;

use RuntimeException;

/** A JSON-RPC protocol error (not a tool failure): carries the JSON-RPC error code. */
final class RpcException extends RuntimeException
{
    public function __construct(public readonly int $rpcCode, string $message)
    {
        parent::__construct($message);
    }
}
