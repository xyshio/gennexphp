<?php
declare(strict_types=1);

/**
 * Tiny JSON-response helpers. Sets the right Content-Type, exits the
 * script after writing — keeps each endpoint free of boilerplate.
 *
 * Note `JSON_UNESCAPED_UNICODE`: without it Polish characters get
 * mangled to `ł` etc — readable but bloats payloads and trips
 * up curl-based debugging. Safe to keep on.
 */

function json_response(mixed $payload, int $status = 200): never
{
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode(
        $payload,
        JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES
    );
    exit;
}

function json_error(string $error, int $status, ?string $message = null): never
{
    $body = ['error' => $error];
    if ($message !== null) $body['message'] = $message;
    json_response($body, $status);
}

/** Parse the request body as JSON. Returns `null` on empty / invalid
 *  input; callers do their own validation upstream. */
function read_json_body(): ?array
{
    $raw = file_get_contents('php://input');
    if ($raw === false || $raw === '') return null;
    $data = json_decode($raw, true);
    if (!is_array($data)) return null;
    return $data;
}
