<?php
declare(strict_types=1);

/**
 * Filesystem-backed JSON store for the family tree. Port of
 * lib/store.ts from the Node version.
 *
 * Concurrency: each PHP request runs as a separate process so there's
 * no in-process mutex like Node had. Instead we lean on `flock()`
 * around the read-modify-write cycle — Apache + Linux give us an
 * advisory exclusive lock that pairs with subsequent updates and
 * keeps two simultaneous requests from clobbering each other.
 *
 * Atomic write: write to `<file>.tmp` then rename. If the process is
 * killed mid-write the partial file lives at .tmp and the real
 * `family.json` stays intact.
 *
 * Daily backup: every successful write also rewrites
 * `data/family.{YYYY-MM-DD}.bak.json` (one per day, overwritten
 * within the same day). Same logic as the Node version.
 */

require_once __DIR__ . '/config.php';

function _store_paths(): array
{
    static $cached = null;
    if ($cached !== null) return $cached;
    $config = require __DIR__ . '/config.php';
    $dataDir = $config['data_dir'];
    $cached = [
        'data_dir'      => $dataDir,
        'file'          => $dataDir . '/family.json',
        'photos_dir'    => $dataDir . '/photos',
        'archives_dir'  => $dataDir . '/archive-scans',
    ];
    return $cached;
}

function _ensure_dirs(): void
{
    $p = _store_paths();
    foreach ([$p['data_dir'], $p['photos_dir'], $p['archives_dir']] as $d) {
        if (!is_dir($d)) @mkdir($d, 0755, true);
    }
}

function _empty_tree(string $name = 'My Family'): array
{
    $now = gmdate('Y-m-d\TH:i:s.000\Z');
    return [
        'version'  => 1,
        'metadata' => [
            'name'      => $name,
            'createdAt' => $now,
            'updatedAt' => $now,
        ],
        'persons'       => [],
        'relationships' => [],
    ];
}

/** Read the tree. Returns the parsed array. Creates an empty tree on
 *  first run if `family.json` doesn't exist yet. */
function read_tree(): array
{
    _ensure_dirs();
    $p = _store_paths();
    if (!is_file($p['file'])) {
        $fresh = _empty_tree();
        file_put_contents(
            $p['file'],
            json_encode($fresh, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE)
        );
        return $fresh;
    }
    $raw = file_get_contents($p['file']);
    if ($raw === false) {
        throw new RuntimeException('Could not read ' . $p['file']);
    }
    $tree = json_decode($raw, true);
    if (!is_array($tree)) {
        throw new RuntimeException('family.json is not valid JSON');
    }
    // Defensive: older snapshots may have skipped array fields.
    foreach ($tree['persons'] as &$person) {
        if (!isset($person['photos']) || !is_array($person['photos'])) {
            $person['photos'] = [];
        }
        if (!isset($person['archiveScans']) || !is_array($person['archiveScans'])) {
            $person['archiveScans'] = [];
        }
    }
    unset($person);
    return $tree;
}

/**
 * Read-modify-write under an exclusive flock. `$updater` is a closure
 * `(array $tree) => array` that returns the new tree (or the same
 * object after mutation). On success returns the persisted tree.
 *
 * The lock file is `family.json.lock` — held only for the duration of
 * the update. Lock is acquired in blocking mode (LOCK_EX), so two
 * concurrent updaters serialize naturally instead of failing.
 */
function update_tree(callable $updater): array
{
    _ensure_dirs();
    $p = _store_paths();
    $lockPath = $p['file'] . '.lock';
    $lockFp = fopen($lockPath, 'c');
    if ($lockFp === false) {
        throw new RuntimeException('Could not open lock file');
    }
    try {
        if (!flock($lockFp, LOCK_EX)) {
            throw new RuntimeException('Could not acquire family.json lock');
        }
        // Re-read INSIDE the lock so we don't write back stale data
        // overlapped with another writer's changes.
        $current = is_file($p['file'])
            ? (json_decode(file_get_contents($p['file']) ?: '', true) ?: _empty_tree())
            : _empty_tree();
        foreach ($current['persons'] ?? [] as &$person) {
            if (!isset($person['photos']) || !is_array($person['photos'])) {
                $person['photos'] = [];
            }
            if (!isset($person['archiveScans']) || !is_array($person['archiveScans'])) {
                $person['archiveScans'] = [];
            }
        }
        unset($person);

        $next = $updater($current);
        if (!is_array($next)) {
            throw new RuntimeException('Updater must return the tree');
        }
        $next['metadata']['updatedAt'] = gmdate('Y-m-d\TH:i:s.000\Z');

        // JSON_INVALID_UTF8_SUBSTITUTE swaps any bad-byte sequences for
        // U+FFFD instead of failing the whole encode — GEDCOM imports
        // occasionally bring Latin-1 fragments inside otherwise-UTF-8
        // payloads (legacy genealogy tools were lazy) and we'd rather
        // ship them with a replacement char than wipe the JSON store.
        $payload = json_encode(
            $next,
            JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE
                | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE
        );
        if ($payload === false) {
            throw new RuntimeException(
                'json_encode failed: ' . json_last_error_msg()
            );
        }

        // Atomic write: .tmp then rename.
        $tmp = $p['file'] . '.tmp';
        if (file_put_contents($tmp, $payload) === false) {
            throw new RuntimeException('Could not write family.json.tmp');
        }
        if (!rename($tmp, $p['file'])) {
            // Some Windows / shared-hosting setups need the dest gone
            // for rename to succeed. Best-effort fallback.
            @unlink($p['file']);
            if (!rename($tmp, $p['file'])) {
                throw new RuntimeException('Could not finalize family.json');
            }
        }

        // Daily backup — one file per day, overwritten within same day.
        $today = gmdate('Y-m-d');
        $bak = $p['data_dir'] . "/family.$today.bak.json";
        @file_put_contents($bak, $payload);

        return $next;
    } finally {
        flock($lockFp, LOCK_UN);
        fclose($lockFp);
    }
}

/** Used by photo / archive endpoints to look up file paths without
 *  pulling all of _store_paths() machinery. */
function store_paths(): array
{
    return _store_paths();
}
