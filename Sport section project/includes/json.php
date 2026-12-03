<?php
// JSON response helpers for api/*.php (contract: TEAM_PLAN.md §4 "JSON-контракт").
// Success: {"ok":true,"data":{...}}; error: {"ok":false,"error":{"code":"...","message":"..."}}.
// Including this file switches the request into "API mode": PHP warnings and uncaught exceptions
// are logged on the server and answered with a JSON 500 instead of leaking HTML into the body.

ini_set('display_errors', '0');

function json_send(int $status, array $payload): never
{
    while (ob_get_level() > 0) {
        ob_end_clean();
    }
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    header('X-Content-Type-Options: nosniff');
    echo json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
    exit;
}

function json_ok(array $data, int $status = 200): never
{
    json_send($status, ['ok' => true, 'data' => $data]);
}

function json_error(int $status, string $code, string $message): never
{
    json_send($status, ['ok' => false, 'error' => ['code' => $code, 'message' => $message]]);
}

// Only the listed methods are allowed; anything else gets 405 with an Allow header.
function json_require_method(string ...$methods): void
{
    $method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
    if (!in_array($method, $methods, true)) {
        header('Allow: ' . implode(', ', $methods));
        json_error(405, 'method_not_allowed', 'This endpoint only accepts ' . implode(', ', $methods) . ' requests.');
    }
}

set_error_handler(static function (int $severity, string $message, string $file, int $line): bool {
    if (!(error_reporting() & $severity)) {
        return false;
    }
    throw new ErrorException($message, 0, $severity, $file, $line);
});

set_exception_handler(static function (Throwable $e): void {
    error_log('[api] ' . get_class($e) . ': ' . $e->getMessage() . ' in ' . $e->getFile() . ':' . $e->getLine());
    json_error(500, 'server_error', 'Something went wrong on the server. Please try again later.');
});
