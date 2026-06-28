<?php
declare(strict_types=1);

/**
 * Profile-photo CRUD for a person.
 *
 *   POST   /api/photos.php?id=<personId>                       (multipart, field "file")
 *   DELETE /api/photos.php?id=<personId>&filename=<fname>
 *   PATCH  /api/photos.php?id=<personId>&filename=<fname>       body: { primary: true }
 *
 * Image binaries land at data/photos/{personId}/{uuid}.{ext}; their
 * filenames are pushed to person.photos[]. Photos[0] is the avatar
 * (used as the tree-card thumbnail).
 */

require_once __DIR__ . '/_response.php';
require_once __DIR__ . '/_auth.php';
require_once __DIR__ . '/_store.php';
require_once __DIR__ . '/_photos.php';
require_once __DIR__ . '/_uuid.php';

require_auth();

$personId = $_GET['id'] ?? null;
$filename = $_GET['filename'] ?? null;
$method = $_SERVER['REQUEST_METHOD'];

if (!is_string($personId) || !is_safe_person_id($personId)) {
    json_error('bad_id', 400);
}

/* ============================== UPLOAD ============================= */
if ($method === 'POST') {
    if (!isset($_FILES['file'])) json_error('missing_file', 400);
    $f = $_FILES['file'];
    if ($f['error'] !== UPLOAD_ERR_OK) json_error('upload_failed', 400);
    if ($f['size'] === 0) json_error('empty_file', 400);

    $config = require __DIR__ . '/config.php';
    if ($f['size'] > $config['photo_max']) {
        json_error('too_large', 413, sprintf(
            'Max %d MB',
            intdiv($config['photo_max'], 1024 * 1024)
        ));
    }

    // MIME from finfo (server-side detection — never trust browser MIME).
    $finfo = finfo_open(FILEINFO_MIME_TYPE);
    $mime = $finfo ? finfo_file($finfo, $f['tmp_name']) : null;
    if ($finfo) finfo_close($finfo);
    $ext = $mime ? ext_for_mime($mime) : null;
    if ($ext === null) {
        json_error('unsupported_type', 415, "Got $mime; want JPEG/PNG/WebP/GIF");
    }

    // Verify the person exists before touching the FS — saves orphans.
    $tree = read_tree();
    $found = false;
    foreach ($tree['persons'] as $p) {
        if ($p['id'] === $personId) { $found = true; break; }
    }
    if (!$found) json_error('person_not_found', 404);

    $newFilename = uuid_v4() . '.' . $ext;
    ensure_person_photo_dir($personId);
    if (!move_uploaded_file($f['tmp_name'], photo_file_path($personId, $newFilename))) {
        // php's built-in dev server flips this to rename().
        if (!rename($f['tmp_name'], photo_file_path($personId, $newFilename))) {
            json_error('disk_write_failed', 500);
        }
    }

    $updatedPhotos = [];
    update_tree(function (array $tree) use ($personId, $newFilename, &$updatedPhotos) {
        foreach ($tree['persons'] as &$p) {
            if ($p['id'] === $personId) {
                $p['photos'][] = $newFilename;
                $p['updatedAt'] = gmdate('Y-m-d\TH:i:s.000\Z');
                $updatedPhotos = $p['photos'];
                break;
            }
        }
        unset($p);
        return $tree;
    });

    json_response(['filename' => $newFilename, 'photos' => $updatedPhotos], 201);
}

/* ============================== DELETE ============================= */
if ($method === 'DELETE') {
    if (!is_string($filename) || !is_safe_photo_filename($filename)) {
        json_error('bad_filename', 400);
    }
    $removed = false;
    update_tree(function (array $tree) use ($personId, $filename, &$removed) {
        foreach ($tree['persons'] as &$p) {
            if ($p['id'] === $personId) {
                $before = count($p['photos']);
                $p['photos'] = array_values(array_filter(
                    $p['photos'],
                    fn($f) => $f !== $filename,
                ));
                if (count($p['photos']) < $before) {
                    $removed = true;
                    $p['updatedAt'] = gmdate('Y-m-d\TH:i:s.000\Z');
                }
                break;
            }
        }
        unset($p);
        return $tree;
    });
    // Best-effort unlink — missing file shouldn't break the JSON
    // convergence.
    @unlink(photo_file_path($personId, $filename));
    if (!$removed) json_error('not_found', 404);
    json_response(['ok' => true]);
}

/* ============================== SET PRIMARY ======================== */
if ($method === 'PATCH') {
    if (!is_string($filename) || !is_safe_photo_filename($filename)) {
        json_error('bad_filename', 400);
    }
    $body = read_json_body();
    if (empty($body['primary'])) {
        json_error('noop', 400, 'Only { primary: true } is supported');
    }
    $updatedPhotos = null;
    update_tree(function (array $tree) use ($personId, $filename, &$updatedPhotos) {
        foreach ($tree['persons'] as &$p) {
            if ($p['id'] === $personId) {
                $idx = array_search($filename, $p['photos'], true);
                if ($idx === false) break;
                if ($idx === 0) { $updatedPhotos = $p['photos']; break; }
                // Pull to front.
                array_splice($p['photos'], $idx, 1);
                array_unshift($p['photos'], $filename);
                $p['updatedAt'] = gmdate('Y-m-d\TH:i:s.000\Z');
                $updatedPhotos = $p['photos'];
                break;
            }
        }
        unset($p);
        return $tree;
    });
    if ($updatedPhotos === null) json_error('not_found', 404);
    json_response(['photos' => $updatedPhotos]);
}

json_error('method_not_allowed', 405);
