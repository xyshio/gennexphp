<?php
declare(strict_types=1);

/**
 * RFC 4122 v4 UUID generator. `random_bytes()` is cryptographically
 * secure and available since PHP 7 — no extension needed.
 *
 * Format identical to JavaScript's `crypto.randomUUID()` so a string
 * from the PHP side round-trips through the frontend unchanged.
 */
function uuid_v4(): string
{
    $data = random_bytes(16);
    // Set version (4) and variant (10xx) per RFC 4122 §4.4.
    $data[6] = chr((ord($data[6]) & 0x0f) | 0x40);
    $data[8] = chr((ord($data[8]) & 0x3f) | 0x80);
    return vsprintf(
        '%s%s-%s-%s-%s-%s%s%s',
        str_split(bin2hex($data), 4)
    );
}
