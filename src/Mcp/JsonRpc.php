<?php

declare(strict_types=1);

namespace EmpireMcp\Mcp;

/** JSON-RPC 2.0 helpers. */
final class JsonRpc
{
    public const int PARSE_ERROR = -32700;

    public const int INVALID_REQUEST = -32600;

    public const int METHOD_NOT_FOUND = -32601;

    public const int INVALID_PARAMS = -32602;

    public const int INTERNAL_ERROR = -32603;

    public static function result(string|int $id, mixed $result): array
    {
        return ['jsonrpc' => '2.0', 'id' => $id, 'result' => $result];
    }

    public static function error(string|int|null $id, int $code, string $message): array
    {
        return ['jsonrpc' => '2.0', 'id' => $id, 'error' => ['code' => $code, 'message' => $message]];
    }

    /** A tool result carrying text. */
    public static function text(string $text, bool $isError = false): array
    {
        $result = ['content' => [['type' => 'text', 'text' => $text]]];
        if ($isError) {
            $result['isError'] = true;
        }

        return $result;
    }
}
