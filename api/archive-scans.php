<?php
declare(strict_types=1);

/**
 * Archive-scans endpoint — mirror of photos.php for the secondary
 * image set (document scans, old album photos, gravestone shots).
 * Same upload + delete semantics, no "primary" concept.
 *
 *   POST   /api/archive-scans.php?id=<personId>                    (multipart, field "file")
 *   DELETE /api/archive-scans.php?id=<personId>&filename=<fname>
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

if ($method === 'POST') {
    if (!isset($_FILES['file'])) json_error('missing_file', 400);
    $f = $_FILES['file'];
    if ($f['error'] !== UPLOAD_ERR_OK) json_error('upload_failed', 400);
    if ($f['size'] === 0) json_error('empty_file', 400);

    $config = require __DIR__ . '/config.php';
    if ($f['size'] > $config['photo_max']) {
        json_error('too_large', 413);
    }
    $finfo = finfo_open(FILEINFO_MIME_TYPE);
    $mime = $finfo ? finfo_file($finfo, $f['tmp_name']) : null;
    if ($finfo) finfo_close($finfo);
    $ext = $mime ? ext_for_mime($mime) : null;
    if ($ext === null) json_error('unsupported_type', 415);

    $tree = read_tree();
    $found = false;
    foreach ($tree['persons'] as $p) {
        if ($p['id'] === $personId) { $found = true; break; }
    }
    if (!$found) json_error('person_not_found', 404);

    $newFilename = uuid_v4() . '.' . $ext;
    ensure_person_archive_dir($personId);
    if (!move_uploaded_file($f['tmp_name'], archive_scan_file_path($personId, $newFilename))) {
        if (!rename($f['tmp_name'], archive_scan_file_path($personId, $newFilename))) {
            json_error('disk_write_failed', 500);
        }
    }

    $updated = [];
    update_tree(function (array $tree) use ($personId, $newFilename, &$updated) {
        foreach ($tree['persons'] as &$p) {
            if ($p['id'] === $personId) {
                $p['archiveScans'][] = $newFilename;
                $p['updatedAt'] = gmdate('Y-m-d\TH:i:s.000\Z');
                $updated = $p['archiveScans'];
                break;
            }
        }
        unset($p);
        return $tree;
    });
    json_response(['filename' => $newFilename, 'archiveScans' => $updated], 201);
}

if ($method === 'DELETE') {
    if (!is_string($filename) || !is_safe_photo_filename($filename)) {
        json_error('bad_filename', 400);
    }
    $removed = false;
    update_tree(function (array $tree) use ($personId, $filename, &$removed) {
        foreach ($tree['persons'] as &$p) {
            if ($p['id'] === $personId) {
                $arr = $p['archiveScans'] ?? [];
                $before = count($arr);
                $p['archiveScans'] = array_values(array_filter(
                    $arr,
                    fn($f) => $f !== $filename,
                ));
                if (count($p['archiveScans']) < $before) {
                    $removed = true;
                    $p['updatedAt'] = gmdate('Y-m-d\TH:i:s.000\Z');
                }
                break;
            }
        }
        unset($p);
        return $tree;
    });
    @unlink(archive_scan_file_path($personId, $filename));
    if (!$removed) json_error('not_found', 404);
    json_response(['ok' => true]);
}

json_error('method_not_allowed', 405);
