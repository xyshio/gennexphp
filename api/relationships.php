<?php
declare(strict_types=1);

/**
 * Relationships endpoint.
 *
 *   GET    /api/relationships.php             → { relationships: [...] }
 *   POST   /api/relationships.php             → { relationship }
 *   DELETE /api/relationships.php?id=<uuid>   → { ok: true }
 *
 * The Zod-equivalent shape allows three discriminated types:
 *   { type: "parent-child", parent, child, adoptive? }
 *   { type: "marriage",     personA, personB, from?, to?, divorced? }
 *   { type: "partnership",  personA, personB, from?, to? }
 *
 * Self-reference + existence checks live INSIDE the update_tree lock
 * so a fresh delete of a referenced person can't race-create a stale
 * relationship.
 */

require_once __DIR__ . '/_response.php';
require_once __DIR__ . '/_auth.php';
require_once __DIR__ . '/_store.php';
require_once __DIR__ . '/_uuid.php';

require_auth();

$id = $_GET['id'] ?? null;
$method = $_SERVER['REQUEST_METHOD'];

if ($method === 'GET') {
    $tree = read_tree();
    json_response(['relationships' => $tree['relationships']]);
}

if ($method === 'POST') {
    $body = read_json_body();
    if ($body === null) json_error('invalid_input', 400);
    $check = validate_relationship_input($body);
    if (!$check['ok']) json_error('invalid_input', 400, $check['error']);
    $rel = array_merge(['id' => uuid_v4()], $check['data']);

    try {
        update_tree(function (array $tree) use ($rel) {
            $ids = array_column($tree['persons'], 'id');
            $idSet = array_flip($ids);

            $required = $rel['type'] === 'parent-child'
                ? [$rel['parent'], $rel['child']]
                : [$rel['personA'], $rel['personB']];
            foreach ($required as $personId) {
                if (!isset($idSet[$personId])) {
                    throw new RuntimeException("unknown_person:$personId");
                }
            }
            $tree['relationships'][] = $rel;
            return $tree;
        });
    } catch (RuntimeException $e) {
        if (str_starts_with($e->getMessage(), 'unknown_person:')) {
            $missing = substr($e->getMessage(), strlen('unknown_person:'));
            json_error('unknown_person', 400, $missing);
        }
        throw $e;
    }
    json_response(['relationship' => $rel], 201);
}

if ($method === 'DELETE') {
    if ($id === null) json_error('missing_id', 400);
    $removed = false;
    update_tree(function (array $tree) use ($id, &$removed) {
        $before = count($tree['relationships']);
        $tree['relationships'] = array_values(array_filter(
            $tree['relationships'],
            fn($r) => $r['id'] !== $id,
        ));
        $removed = count($tree['relationships']) < $before;
        return $tree;
    });
    if (!$removed) json_error('not_found', 404);
    json_response(['ok' => true]);
}

json_error('method_not_allowed', 405);

function validate_relationship_input(array $body): array
{
    $type = $body['type'] ?? null;
    if ($type === 'parent-child') {
        $parent = trim((string)($body['parent'] ?? ''));
        $child = trim((string)($body['child'] ?? ''));
        if ($parent === '' || $child === '') {
            return ['ok' => false, 'error' => 'parent/child required'];
        }
        if ($parent === $child) {
            return ['ok' => false, 'error' => 'self_reference'];
        }
        $data = ['type' => 'parent-child', 'parent' => $parent, 'child' => $child];
        if (!empty($body['adoptive'])) $data['adoptive'] = true;
        return ['ok' => true, 'data' => $data];
    }
    if ($type === 'marriage' || $type === 'partnership') {
        $a = trim((string)($body['personA'] ?? ''));
        $b = trim((string)($body['personB'] ?? ''));
        if ($a === '' || $b === '') {
            return ['ok' => false, 'error' => 'personA/personB required'];
        }
        if ($a === $b) {
            return ['ok' => false, 'error' => 'self_reference'];
        }
        $data = ['type' => $type, 'personA' => $a, 'personB' => $b];
        foreach (['from', 'to'] as $field) {
            $v = trim((string)($body[$field] ?? ''));
            if ($v === '') continue;
            if (!preg_match('/^\d{4}(-\d{2}(-\d{2})?)?$/', $v)) {
                return ['ok' => false, 'error' => "$field bad format"];
            }
            $data[$field] = $v;
        }
        if ($type === 'marriage' && !empty($body['divorced'])) {
            $data['divorced'] = true;
        }
        return ['ok' => true, 'data' => $data];
    }
    return ['ok' => false, 'error' => 'bad type'];
}
