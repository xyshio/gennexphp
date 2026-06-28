<?php
declare(strict_types=1);

/**
 * PUT /api/settings.php?key=central-person  body: { personId: string|null }
 *
 * Currently only one setting — the tree-view's focal person. Lives in
 * family.json#metadata.centralPersonId, so the choice travels with
 * the data on backup.
 */

require_once __DIR__ . '/_response.php';
require_once __DIR__ . '/_auth.php';
require_once __DIR__ . '/_store.php';

require_auth();

$key = $_GET['key'] ?? null;
$method = $_SERVER['REQUEST_METHOD'];

// GET /api/settings.php?key=meta → snapshot of tree.metadata
// (centralPersonId + display name). Used by the frontend tree page
// to resolve the persisted central-person default in a single fetch.
if ($method === 'GET' && $key === 'meta') {
    $tree = read_tree();
    json_response([
        'name' => $tree['metadata']['name'] ?? null,
        'centralPersonId' => $tree['metadata']['centralPersonId'] ?? null,
    ]);
}

if ($method !== 'PUT') json_error('method_not_allowed', 405);
if ($key !== 'central-person') json_error('unknown_key', 400);

$body = read_json_body();
if ($body === null || !array_key_exists('personId', $body)) {
    json_error('invalid_input', 400);
}
$personId = $body['personId'];
if ($personId !== null && (!is_string($personId) || $personId === '')) {
    json_error('invalid_input', 400);
}

$ok = true;
update_tree(function (array $tree) use ($personId, &$ok) {
    if ($personId === null) {
        unset($tree['metadata']['centralPersonId']);
        return $tree;
    }
    $found = false;
    foreach ($tree['persons'] as $p) {
        if ($p['id'] === $personId) { $found = true; break; }
    }
    if (!$found) { $ok = false; return $tree; }
    $tree['metadata']['centralPersonId'] = $personId;
    return $tree;
});
if (!$ok) json_error('person_not_found', 404);
json_response(['ok' => true]);
