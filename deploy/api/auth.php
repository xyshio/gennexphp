<?php
declare(strict_types=1);

/**
 * Auth endpoint — handles login + logout in one file.
 *
 *   POST /api/auth.php?action=login   body: { username, password }
 *   POST /api/auth.php?action=logout
 *   GET  /api/auth.php?action=me      → { username } | 401
 *
 * Mounted as a single file rather than three so the .htaccess /
 * deployment surface stays small.
 */

require_once __DIR__ . '/_response.php';
require_once __DIR__ . '/_auth.php';

$action = $_GET['action'] ?? '';

if ($action === 'login') {
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        json_error('method_not_allowed', 405);
    }
    $body = read_json_body();
    $username = trim((string)($body['username'] ?? ''));
    $password = (string)($body['password'] ?? '');
    if ($username === '' || $password === '') {
        json_error('invalid_input', 400);
    }
    if (!login($username, $password)) {
        json_error('invalid_credentials', 401);
    }
    json_response(['ok' => true, 'username' => $username]);
}

if ($action === 'logout') {
    logout();
    json_response(['ok' => true]);
}

if ($action === 'me') {
    start_session_safely();
    $user = $_SESSION['gennex_user'] ?? null;
    if (!is_string($user) || $user === '') {
        json_error('unauthenticated', 401);
    }
    json_response(['username' => $user]);
}

json_error('unknown_action', 400);
