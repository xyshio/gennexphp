<?php
declare(strict_types=1);

/**
 * gennex — central config. Edit the values below for your hosting,
 * then upload this file alongside the rest of `api/`.
 *
 * NEVER commit real credentials to a public repo. This file is
 * blocked from direct HTTP access by .htaccess `Deny from all` rules
 * — even so, treat it as a secret.
 *
 * To rotate credentials safely after deployment:
 *   1. Update GENNEX_USERNAME / GENNEX_PASSWORD / GENNEX_SESSION_SECRET
 *   2. Re-upload the file via FTP
 *   3. All existing browser sessions get invalidated automatically
 *      because the new SESSION_SECRET can't verify old signatures.
 */

return [
    // Single hardcoded user — solo app, no DB-backed accounts.
    'username' => 'xyshio',
    'password' => 'Misie2222',

    // HMAC secret used to sign session cookies. Any long random string
    // works; rotating it invalidates every existing login. Easy
    // generator: `php -r "echo bin2hex(random_bytes(32));"`.
    'session_secret' => 'gennex-default-session-secret-please-change-me-7f3a91',

    // Data directory — JSON store + photo binaries. Default: one level
    // up from the api/ folder, i.e. /public_html/gennex/data/. Path
    // is absolute on disk; relative form makes shared hostings happier.
    'data_dir' => __DIR__ . '/../data',

    // Upload caps (bytes). Photos / archive scans must each fit under
    // photo_max; .ged imports under gedcom_max. Apache + PHP also have
    // their own caps in php.ini — see .htaccess for matching overrides.
    'photo_max'  => 15 * 1024 * 1024,   // 15 MB
    'gedcom_max' => 50 * 1024 * 1024,   // 50 MB
];
