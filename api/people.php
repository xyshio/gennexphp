<?php
declare(strict_types=1);

/**
 * People endpoint — list + create + single-person CRUD on the same
 * file. Disambiguates by HTTP method + presence of `?id=`.
 *
 *   GET    /api/people.php             → { persons: Person[] }
 *   POST   /api/people.php             → { person }
 *   GET    /api/people.php?id=<uuid>   → { person }
 *   PUT    /api/people.php?id=<uuid>   → { person }
 *   DELETE /api/people.php?id=<uuid>   → { ok: true }
 *
 * Validation mirrors the Zod schema from lib/schemas.ts — keep the
 * two in sync if the shape ever changes.
 */

require_once __DIR__ . '/_response.php';
require_once __DIR__ . '/_auth.php';
require_once __DIR__ . '/_store.php';
require_once __DIR__ . '/_uuid.php';

require_auth();

$id = $_GET['id'] ?? null;
$method = $_SERVER['REQUEST_METHOD'];

/* ============================== LIST =============================== */
if ($method === 'GET' && $id === null) {
    $tree = read_tree();
    json_response(['persons' => $tree['persons']]);
}

/* ============================== CREATE ============================= */
if ($method === 'POST' && $id === null) {
    $body = read_json_body();
    if ($body === null) json_error('invalid_input', 400);
    $parsed = validate_person_input($body);
    if (!$parsed['ok']) {
        json_error('invalid_input', 400, $parsed['error']);
    }
    $now = gmdate('Y-m-d\TH:i:s.000\Z');
    $person = array_merge(
        ['id' => uuid_v4()],
        $parsed['data'],
        [
            'photos'       => $parsed['data']['photos'] ?? [],
            'archiveScans' => $parsed['data']['archiveScans'] ?? [],
            'createdAt'    => $now,
            'updatedAt'    => $now,
        ],
    );
    update_tree(function (array $tree) use ($person) {
        $tree['persons'][] = $person;
        return $tree;
    });
    json_response(['person' => $person], 201);
}

/* ============================== READ-ONE =========================== */
if ($method === 'GET' && $id !== null) {
    $tree = read_tree();
    foreach ($tree['persons'] as $p) {
        if ($p['id'] === $id) json_response(['person' => $p]);
    }
    json_error('not_found', 404);
}

/* ============================== UPDATE ============================= */
if ($method === 'PUT' && $id !== null) {
    $body = read_json_body();
    if ($body === null) json_error('invalid_input', 400);
    $parsed = validate_person_input($body);
    if (!$parsed['ok']) {
        json_error('invalid_input', 400, $parsed['error']);
    }
    $updated = null;
    update_tree(function (array $tree) use ($id, $parsed, &$updated) {
        foreach ($tree['persons'] as &$p) {
            if ($p['id'] === $id) {
                $prev = $p;
                $p = array_merge(
                    $prev,
                    $parsed['data'],
                    [
                        // Always preserve identity + creation time.
                        'id'        => $prev['id'],
                        'createdAt' => $prev['createdAt'],
                        // Photos / archive scans are managed by their
                        // own endpoints, never accept changes here.
                        'photos'       => $prev['photos'] ?? [],
                        'archiveScans' => $prev['archiveScans'] ?? [],
                        'updatedAt' => gmdate('Y-m-d\TH:i:s.000\Z'),
                    ],
                );
                $updated = $p;
                break;
            }
        }
        unset($p);
        return $tree;
    });
    if ($updated === null) json_error('not_found', 404);
    json_response(['person' => $updated]);
}

/* ============================== DELETE ============================= */
if ($method === 'DELETE' && $id !== null) {
    $removed = false;
    update_tree(function (array $tree) use ($id, &$removed) {
        $before = count($tree['persons']);
        $tree['persons'] = array_values(array_filter(
            $tree['persons'],
            fn($p) => $p['id'] !== $id,
        ));
        $removed = count($tree['persons']) < $before;
        if ($removed) {
            // Cascade — drop relationships pointing at the gone person
            // so the graph doesn't dangle.
            $tree['relationships'] = array_values(array_filter(
                $tree['relationships'],
                function ($r) use ($id) {
                    if ($r['type'] === 'parent-child') {
                        return $r['parent'] !== $id && $r['child'] !== $id;
                    }
                    return $r['personA'] !== $id && $r['personB'] !== $id;
                },
            ));
            // Also clear central-person pointer when the deleted
            // person was it.
            if (($tree['metadata']['centralPersonId'] ?? null) === $id) {
                unset($tree['metadata']['centralPersonId']);
            }
        }
        return $tree;
    });
    if (!$removed) json_error('not_found', 404);
    json_response(['ok' => true]);
}

json_error('method_not_allowed', 405);

/* ===================================================================
 * Input validation — minimal hand-rolled equivalent of the Zod schema
 * from lib/schemas.ts. Same partial-date regex, same length caps,
 * same trim-empty-to-undefined semantics.
 * =================================================================== */

function validate_person_input(array $body): array
{
    $out = [];
    $err = null;

    $firstName = trim((string)($body['firstName'] ?? ''));
    if ($firstName === '' || strlen($firstName) > 120) {
        return ['ok' => false, 'error' => 'firstName missing or too long'];
    }
    $out['firstName'] = $firstName;

    $lastName = trim((string)($body['lastName'] ?? ''));
    if ($lastName === '' || strlen($lastName) > 120) {
        return ['ok' => false, 'error' => 'lastName missing or too long'];
    }
    $out['lastName'] = $lastName;

    foreach (['maidenName', 'birthPlace', 'deathPlace'] as $field) {
        $v = trim((string)($body[$field] ?? ''));
        if ($v === '') continue;
        if (strlen($v) > 200) return ['ok' => false, 'error' => "$field too long"];
        $out[$field] = $v;
    }

    if (isset($body['sex'])) {
        $s = (string)$body['sex'];
        if (in_array($s, ['M', 'F', 'U'], true)) {
            $out['sex'] = $s;
        }
    }

    foreach (['birthDate', 'deathDate'] as $field) {
        $v = trim((string)($body[$field] ?? ''));
        if ($v === '') continue;
        if (!preg_match('/^\d{4}(-\d{2}(-\d{2})?)?$/', $v)) {
            return ['ok' => false, 'error' => "$field bad format (use YYYY[-MM[-DD]])"];
        }
        $out[$field] = $v;
    }

    $notes = trim((string)($body['notes'] ?? ''));
    if ($notes !== '') {
        if (strlen($notes) > 10000) return ['ok' => false, 'error' => 'notes too long'];
        $out['notes'] = $notes;
    }

    return ['ok' => true, 'data' => $out, 'error' => $err];
}
