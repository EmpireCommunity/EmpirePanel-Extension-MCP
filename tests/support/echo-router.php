<?php

// Router for `php -S`: echoes what the PanelClient sent, so the smoke test can check headers, body and query.
$path = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);

if (str_ends_with($path, '/redirect')) {
    header('Location: http://127.0.0.1:8099/api/client/elsewhere', true, 302);

    exit;
}
if (str_ends_with($path, '/text')) {
    header('Content-Type: text/plain');
    echo "line1\nline2";

    exit;
}
if (str_ends_with($path, '/empty')) {
    http_response_code(204);

    exit;
}
if (str_ends_with($path, '/boom')) {
    header('Content-Type: application/json');
    http_response_code(409);
    echo json_encode(['errors' => [['code' => 'ConflictHttpException', 'detail' => 'Server is installing']]]);

    exit;
}

header('Content-Type: application/json');
echo json_encode([
    'method' => $_SERVER['REQUEST_METHOD'],
    'path' => $path,
    'query' => $_GET,
    'auth' => $_SERVER['HTTP_AUTHORIZATION'] ?? null,
    'accept' => $_SERVER['HTTP_ACCEPT'] ?? null,
    'host' => $_SERVER['HTTP_HOST'] ?? null,
    'mcp' => $_SERVER['HTTP_X_EMPIRE_MCP'] ?? null,
    'mcp_conn' => $_SERVER['HTTP_X_EMPIRE_MCP_CONNECTION'] ?? null,
    'mcp_sig' => $_SERVER['HTTP_X_EMPIRE_MCP_SIGNATURE'] ?? null,
    'content_type' => $_SERVER['CONTENT_TYPE'] ?? null,
    'body' => file_get_contents('php://input'),
]);
