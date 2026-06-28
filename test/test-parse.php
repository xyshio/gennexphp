<?php
declare(strict_types=1);

/**
 * Smoke test for the PHP GEDCOM parser. Reads a .ged file passed as
 * the first CLI argument, runs `parse_gedcom()`, prints the same
 * `stats` + `skipped` summary the JS parser does. Goal: byte-for-byte
 * (well, count-for-count) parity with the Node version.
 *
 * Usage:
 *   php test/test-parse.php "C:/path/to/your.ged"
 */

require_once __DIR__ . '/../api/_gedcom_parse.php';

if ($argc < 2) {
    fwrite(STDERR, "Usage: php test/test-parse.php <path-to.ged>\n");
    exit(2);
}
$path = $argv[1];
if (!is_file($path)) {
    fwrite(STDERR, "Not a file: $path\n");
    exit(2);
}

$text = file_get_contents($path);
if ($text === false) {
    fwrite(STDERR, "Failed to read: $path\n");
    exit(2);
}

$t0 = microtime(true);
$result = parse_gedcom($text);
$elapsedMs = (microtime(true) - $t0) * 1000;

printf("File: %s\n", $path);
printf("Size: %.1f KB\n", strlen($text) / 1024);
printf("Parse time: %.0f ms\n", $elapsedMs);
echo "\n=== STATS ===\n";
foreach ($result['stats'] as $k => $v) {
    printf("  %-15s %d\n", $k, $v);
}
echo "\n=== SKIPPED TAGS ===\n";
foreach ($result['skipped'] as $row) {
    printf("  %-25s %d\n", $row['tag'], $row['count']);
}

// Spot check — show the first 3 persons in full so a human can eyeball
// names + dates + maiden-name handling without scrolling 1000 rows.
echo "\n=== FIRST 3 PERSONS ===\n";
foreach (array_slice($result['persons'], 0, 3) as $p) {
    echo json_encode($p, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT) . "\n";
}

echo "\n=== FIRST 3 RELATIONSHIPS ===\n";
foreach (array_slice($result['relationships'], 0, 3) as $r) {
    echo json_encode($r, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT) . "\n";
}
