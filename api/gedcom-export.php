<?php
declare(strict_types=1);

/**
 * GET /api/gedcom-export.php
 *
 * Reads family.json, serializes to GEDCOM 5.5.1 text, sends as
 * download. Filename = `{treeName}_{YYYY-MM-DD}.ged`.
 */

require_once __DIR__ . '/_response.php';
require_once __DIR__ . '/_auth.php';
require_once __DIR__ . '/_store.php';
require_once __DIR__ . '/_gedcom_serialize.php';

require_auth();

$tree = read_tree();
$body = serialize_gedcom($tree);

$safeName = preg_replace('/[^a-zA-Z0-9_-]+/', '_', $tree['metadata']['name'] ?? 'family');
$safeName = trim(substr($safeName, 0, 40), '_');
if ($safeName === '') $safeName = 'family';
$filename = $safeName . '_' . gmdate('Y-m-d') . '.ged';

header('Content-Type: text/vnd.familysearch.gedcom; charset=utf-8');
header('Content-Disposition: attachment; filename="' . $filename . '"');
header('Cache-Control: no-store');
echo $body;
