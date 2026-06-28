<?php
declare(strict_types=1);

/**
 * Path / MIME helpers for photos + archive scans. Port of lib/photos.ts
 * from the Node version. Same whitelist regexes — any tightening
 * here MUST propagate to the frontend's filename rendering or it
 * breaks loading.
 */

require_once __DIR__ . '/_store.php';

const PHOTO_MIME_BY_EXT = [
    'jpg'  => 'image/jpeg',
    'jpeg' => 'image/jpeg',
    'png'  => 'image/png',
    'webp' => 'image/webp',
    'gif'  => 'image/gif',
];

const EXT_BY_MIME = [
    'image/jpeg' => 'jpg',
    'image/jpg'  => 'jpg',
    'image/png'  => 'png',
    'image/webp' => 'webp',
    'image/gif'  => 'gif',
];

/** Strict whitelist — blocks `../`, encoded slashes, weird extensions. */
function is_safe_photo_filename(string $name): bool
{
    return (bool)preg_match('/^[0-9a-f-]{8,40}\.(jpg|jpeg|png|webp|gif)$/i', $name);
}

function is_safe_person_id(string $id): bool
{
    return (bool)preg_match('/^[0-9a-zA-Z_-]{1,64}$/', $id);
}

function mime_for_filename(string $filename): string
{
    $ext = strtolower(pathinfo($filename, PATHINFO_EXTENSION));
    return PHOTO_MIME_BY_EXT[$ext] ?? 'application/octet-stream';
}

function ext_for_mime(string $mime): ?string
{
    return EXT_BY_MIME[strtolower($mime)] ?? null;
}

function photo_file_path(string $personId, string $filename): string
{
    return store_paths()['photos_dir'] . "/$personId/$filename";
}

function archive_scan_file_path(string $personId, string $filename): string
{
    return store_paths()['archives_dir'] . "/$personId/$filename";
}

function ensure_person_photo_dir(string $personId): void
{
    $dir = store_paths()['photos_dir'] . "/$personId";
    if (!is_dir($dir)) @mkdir($dir, 0755, true);
}

function ensure_person_archive_dir(string $personId): void
{
    $dir = store_paths()['archives_dir'] . "/$personId";
    if (!is_dir($dir)) @mkdir($dir, 0755, true);
}
