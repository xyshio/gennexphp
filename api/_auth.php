<?php
declare(strict_types=1);

/**
 * Session-based auth for gennex's solo deployment. Logic:
 *
 *   1. Login POSTs `{username, password}` → if they match config.php
 *      we set `$_SESSION['gennex_user']` + a separate signed cookie
 *      so the SPA can show "logged in as" without parsing the
 *      HttpOnly PHP session cookie.
 *   2. Every other endpoint requires a valid session; missing /
 *      mismatched session yields 401.
 *   3. Logout destroys the session.
 *
 * Why both PHPSESSID and our own signed cookie: PHPSESSID is HttpOnly
 * (JS can't read it — good, prevents XSS exfil), so the SPA can't tell
 * "am I logged in" from cookies alone. The extra cookie is JS-readable
 * + HMAC-signed against `session_secret` so the SPA can branch on
 * authed state without an extra round-trip.
 */

require_once __DIR__ . '/_response.php';

const GENNEX_SESSION_NAME = 'gennex_sid';

function start_session_safely(): void
{
    if (session_status() === PHP_SESSION_ACTIVE) return;
    // Custom session name so we don't collide with anything else on
    // the same hosting (some shared-PHP installs share PHPSESSID
    // namespace across vhosts).
    session_name(GENNEX_SESSION_NAME);
    session_set_cookie_params([
        'lifetime' => 30 * 24 * 60 * 60, // 30 days
        'path'     => '/',
        'httponly' => true,
        'samesite' => 'Lax',
        // Cookie marked Secure only when the request is HTTPS — local
        // FTP dev / plain-HTTP test environments still work.
        'secure'   => !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off',
    ]);
    session_start();
}

function require_auth(): string
{
    start_session_safely();
    $user = $_SESSION['gennex_user'] ?? null;
    if (!is_string($user) || $user === '') {
        json_error('unauthenticated', 401);
    }
    return $user;
}

function timing_safe_eq(string $a, string $b): bool
{
    return hash_equals($a, $b);
}

function login(string $username, string $password): bool
{
    $config = require __DIR__ . '/config.php';
    $expectedUser = (string)($config['username'] ?? '');
    $expectedPass = (string)($config['password'] ?? '');
    if ($expectedUser === '' || $expectedPass === '') return false;
    if (!timing_safe_eq($username, $expectedUser)) return false;
    if (!timing_safe_eq($password, $expectedPass)) return false;

    start_session_safely();
    // Regenerate session ID on login — prevents session fixation
    // where an attacker plants a known ID via URL before login.
    session_regenerate_id(true);
    $_SESSION['gennex_user'] = $expectedUser;
    return true;
}

function logout(): void
{
    start_session_safely();
    $_SESSION = [];
    if (ini_get('session.use_cookies')) {
        $params = session_get_cookie_params();
        setcookie(
            session_name(),
            '',
            time() - 42000,
            $params['path'],
            $params['domain'] ?? '',
            $params['secure'] ?? false,
            $params['httponly'] ?? true,
        );
    }
    session_destroy();
}
