<?php
declare(strict_types=1);

/**
 * POST /api/gedcom-import.php
 *
 * Multipart: field `file` (the .ged), field `mode` (`replace` or
 * `append`). Replace wipes existing persons + relationships; append
 * stacks new rows on top with fresh UUIDs (no auto-dedup).
 *
 * On success returns the parser's stats + skipped-tag inventory so
 * the UI can show an import-summary screen with the same data as the
 * Node version.
 */

require_once __DIR__ . '/_response.php';
require_once __DIR__ . '/_auth.php';
require_once __DIR__ . '/_store.php';
require_once __DIR__ . '/_gedcom_parse.php';

require_auth();

if ($_SERVER['REQUEST_METHOD'] !== 'POST') json_error('method_not_allowed', 405);
if (!isset($_FILES['file'])) json_error('missing_file', 400);
$f = $_FILES['file'];
if ($f['error'] !== UPLOAD_ERR_OK) json_error('upload_failed', 400);
if ($f['size'] === 0) json_error('empty_file', 400);

$config = require __DIR__ . '/config.php';
if ($f['size'] > $config['gedcom_max']) {
    json_error('too_large', 413);
}

$mode = (string)($_POST['mode'] ?? 'replace');
if (!in_array($mode, ['replace', 'append'], true)) {
    json_error('bad_mode', 400);
}

$text = file_get_contents($f['tmp_name']);
if ($text === false) json_error('read_failed', 500);

try {
    $result = parse_gedcom($text);
} catch (Throwable $e) {
    json_error('parse_failed', 400, $e->getMessage());
}

update_tree(function (array $current) use ($result, $mode) {
    if ($mode === 'replace') {
        // Preserve original createdAt + name so re-import doesn't lose
        // unrelated metadata.
        $fresh = $current;
        $fresh['persons'] = $result['persons'];
        $fresh['relationships'] = $result['relationships'];
        unset($fresh['metadata']['centralPersonId']);
        return $fresh;
    }
    $current['persons'] = array_merge($current['persons'], $result['persons']);
    $current['relationships'] = array_merge($current['relationships'], $result['relationships']);
    return $current;
});

json_response([
    'mode'      => $mode,
    'stats'     => $result['stats'],
    'skipped'   => $result['skipped'],
    'importedPersonIds' => array_column($result['persons'], 'id'),
]);
