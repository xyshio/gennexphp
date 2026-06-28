<?php
declare(strict_types=1);

/**
 * GET /api/photo-serve.php?id=<personId>&filename=<fname>
 *
 * Streams a profile photo from data/photos/{personId}/{filename}.
 * Strict whitelist on both segments — blocks ../ traversal etc.
 *
 * No auth check here on purpose: photos are immutable per UUID, the
 * URL has a 32-hex random component, and binary serving is the hot
 * path (`<img src>` from every avatar in the tree). If you want
 * strict auth, wrap the response with require_auth() — costs an
 * extra session check per image.
 */

require_once __DIR__ . '/_response.php';
require_once __DIR__ . '/_photos.php';

$id = $_GET['id'] ?? '';
$filename = $_GET['filename'] ?? '';

if (!is_safe_person_id($id) || !is_safe_photo_filename($filename)) {
    json_error('bad_path', 400);
}

$path = photo_file_path($id, $filename);
if (!is_file($path)) json_error('not_found', 404);

header('Content-Type: ' . mime_for_filename($filename));
header('Content-Length: ' . filesize($path));
header('Cache-Control: public, max-age=31536000, immutable');
readfile($path);
