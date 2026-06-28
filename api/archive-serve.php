<?php
declare(strict_types=1);

/**
 * GET /api/archive-serve.php?id=<personId>&filename=<fname>
 *
 * Streams an archive-scan binary from data/archive-scans/{personId}/.
 * Same defence + caching as photo-serve.php.
 */

require_once __DIR__ . '/_response.php';
require_once __DIR__ . '/_photos.php';

$id = $_GET['id'] ?? '';
$filename = $_GET['filename'] ?? '';

if (!is_safe_person_id($id) || !is_safe_photo_filename($filename)) {
    json_error('bad_path', 400);
}

$path = archive_scan_file_path($id, $filename);
if (!is_file($path)) json_error('not_found', 404);

header('Content-Type: ' . mime_for_filename($filename));
header('Content-Length: ' . filesize($path));
header('Cache-Control: public, max-age=31536000, immutable');
readfile($path);
