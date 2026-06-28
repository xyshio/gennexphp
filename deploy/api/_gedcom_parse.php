<?php
declare(strict_types=1);

/**
 * GEDCOM 5.5.1 parser — PHP port of lib/gedcom/parse.ts from the Node
 * version. Tuned for MyHeritage exports.
 *
 * Scope: enough to round-trip what MyHeritage's "Export to GEDCOM"
 * emits — INDI/FAM records with NAME (+ GIVN / SURN / _MARNM / _AKA),
 * SEX, BIRT, DEAT, NOTE, FAMC, FAMS on individuals; HUSB, WIFE, CHIL,
 * MARR, DIV, ENGA on families. Anything else (RIN, _UID, RESI, OCCU,
 * OBJE, etc.) is silently skipped so unfamiliar dialects still
 * import cleanly — nothing throws on unknown tags.
 *
 * Output keys match the JSON shape consumed by the frontend so this
 * file can be `require`d from `api/gedcom-import.php` and the result
 * dropped straight into the family.json `persons[]` and
 * `relationships[]` arrays.
 *
 * Why the public function signature returns ['persons','relationships',
 * 'skipped','stats']: identical to the TS parser's ParseResult, lets
 * the UI display the same import-summary card without changes.
 */

require_once __DIR__ . '/_uuid.php';

const GEDCOM_MONTHS = [
    'JAN' => '01', 'FEB' => '02', 'MAR' => '03', 'APR' => '04',
    'MAY' => '05', 'JUN' => '06', 'JUL' => '07', 'AUG' => '08',
    'SEP' => '09', 'OCT' => '10', 'NOV' => '11', 'DEC' => '12',
];

/**
 * Tolerant GEDCOM date → ISO partial.
 *
 *   "12 MAR 1950"        → "1950-03-12"
 *   "MAR 1950"           → "1950-03"
 *   "1950"               → "1950"
 *   "ABT 1950" / "EST"   → "1950"  (qualifier dropped)
 *   "BEF 1950" / "AFT"   → "1950"  (bound dropped)
 *   "BET 1950 AND 1960"  → "1950"  (lower bound only)
 *
 * Returns null when nothing parseable was found — better than shipping
 * junk into the JSON store.
 */
function gedcom_parse_date(?string $raw): ?string
{
    if ($raw === null) return null;
    $s = strtoupper(trim($raw));
    if ($s === '') return null;
    $s = preg_replace('/^(ABT|EST|CAL|BEF|AFT)\s+/', '', $s);
    if (preg_match('/^BET\s+(.+?)\s+AND\s+.+$/', $s, $m)) {
        $s = trim($m[1]);
    }
    $s = preg_replace('/^INT\s+/', '', $s);
    $s = preg_replace('/\s*\(.*\)\s*$/', '', $s);

    if (preg_match('/^(\d{1,2})\s+([A-Z]{3})\s+(\d{3,4})$/', $s, $m)) {
        $mon = GEDCOM_MONTHS[$m[2]] ?? null;
        if ($mon !== null) {
            return str_pad($m[3], 4, '0', STR_PAD_LEFT)
                . '-' . $mon
                . '-' . str_pad($m[1], 2, '0', STR_PAD_LEFT);
        }
    }
    if (preg_match('/^([A-Z]{3})\s+(\d{3,4})$/', $s, $m)) {
        $mon = GEDCOM_MONTHS[$m[1]] ?? null;
        if ($mon !== null) {
            return str_pad($m[2], 4, '0', STR_PAD_LEFT) . '-' . $mon;
        }
    }
    if (preg_match('/^(\d{3,4})$/', $s, $m)) {
        return str_pad($m[1], 4, '0', STR_PAD_LEFT);
    }
    return null;
}

/**
 * Tokenize → flat list of [level, xref|null, tag, value|null]. Each
 * GEDCOM line matches: `LEVEL [@XREF@] TAG [VALUE]`. Anything that
 * doesn't fit the shape (rare, but happens for corrupted exports) is
 * silently skipped — no point dying on a single bad line.
 */
function gedcom_tokenize(string $text): array
{
    // Strip UTF-8 BOM that MyHeritage prepends, normalize CRLF.
    if (str_starts_with($text, "\xEF\xBB\xBF")) {
        $text = substr($text, 3);
    }
    $text = str_replace(["\r\n", "\r"], "\n", $text);

    $out = [];
    foreach (explode("\n", $text) as $raw) {
        if ($raw === '') continue;
        if (!preg_match(
            '/^(\d+)\s+(?:(@[^@]+@)\s+)?([A-Z_][A-Z0-9_]*)\s?(.*)?$/',
            $raw,
            $m
        )) {
            continue;
        }
        $value = isset($m[4]) ? trim($m[4]) : '';
        $out[] = [
            'level' => (int)$m[1],
            'xref'  => $m[2] !== '' ? $m[2] : null,
            'tag'   => $m[3],
            'value' => $value !== '' ? $value : null,
        ];
    }
    return $out;
}

/**
 * Build a forest of nodes. Each top-level (level=0) line opens a new
 * record; lines at higher levels nest under their nearest preceding
 * node with smaller level number. Children stored on the parent's
 * `children` key.
 */
function gedcom_build_forest(array $lines): array
{
    $roots = [];
    $stack = [];
    foreach ($lines as $ln) {
        $node = $ln;
        $node['children'] = [];

        if ($node['level'] === 0) {
            $roots[] = &$node;
            $stack = [&$node];
            unset($node);
            continue;
        }
        while (!empty($stack)
            && $stack[count($stack) - 1]['level'] >= $node['level']
        ) {
            array_pop($stack);
        }
        if (!empty($stack)) {
            $parent = &$stack[count($stack) - 1];
            $parent['children'][] = &$node;
        }
        $stack[] = &$node;
        unset($node);
    }
    return $roots;
}

/** First direct child with a matching tag, or null. Accepts null
 *  parent so chained lookups don't need a guard at each step. */
function gedcom_child(?array $node, string $tag): ?array
{
    if ($node === null) return null;
    foreach ($node['children'] as $c) {
        if ($c['tag'] === $tag) return $c;
    }
    return null;
}

/** Every direct child with a matching tag. */
function gedcom_children(array $node, string $tag): array
{
    $out = [];
    foreach ($node['children'] as $c) {
        if ($c['tag'] === $tag) $out[] = $c;
    }
    return $out;
}

/**
 * Multi-line text values use CONT (new line) and CONC (concatenated)
 * sub-records. Walk them once when extracting a NOTE / similar field.
 */
function gedcom_read_text(array $node): string
{
    $parts = [];
    if (!empty($node['value'])) $parts[] = $node['value'];
    foreach ($node['children'] as $c) {
        if ($c['tag'] === 'CONT') {
            $parts[] = "\n" . ($c['value'] ?? '');
        } elseif ($c['tag'] === 'CONC') {
            $parts[] = $c['value'] ?? '';
        }
    }
    return implode('', $parts);
}

/**
 * Parse a GEDCOM NAME line + sub-tags. Returns ['firstName',
 * 'lastName', 'maidenName'?]. Same maiden-name semantics as the TS
 * parser: when SURN ≠ _MARNM, _MARNM is treated as current lastName
 * and SURN as the birth-time maidenName.
 */
function gedcom_parse_name(?array $nameNode): array
{
    if ($nameNode === null) {
        return ['firstName' => '', 'lastName' => ''];
    }
    $raw = $nameNode['value'] ?? '';
    $firstName = $raw;
    $lastName = '';
    if (preg_match('/^(.*?)\s*\/(.+?)\/\s*(.*)$/', $raw, $m)) {
        $firstName = $m[1];
        $lastName = $m[2];
    }
    $givn = gedcom_child($nameNode, 'GIVN')['value'] ?? null;
    $surn = gedcom_child($nameNode, 'SURN')['value'] ?? null;
    $marnm = gedcom_child($nameNode, '_MARNM')['value'] ?? null;

    if ($givn !== null) $firstName = $givn;
    if ($surn !== null) $lastName = $surn;

    $out = [
        'firstName' => trim($firstName),
        'lastName'  => trim($lastName),
    ];
    if ($marnm !== null && $surn !== null && $marnm !== $surn) {
        $out['maidenName'] = trim($surn);
        $out['lastName'] = trim($marnm);
    }
    return $out;
}

function gedcom_parse_sex(?string $s): ?string
{
    if ($s === null) return null;
    $v = strtoupper(trim($s));
    if ($v === 'M') return 'M';
    if ($v === 'F') return 'F';
    return 'U';
}

/** Returns ['date' => ?string, 'place' => ?string]. */
function gedcom_parse_event(?array $node): array
{
    if ($node === null) return ['date' => null, 'place' => null];
    $dateNode = gedcom_child($node, 'DATE');
    $placeNode = gedcom_child($node, 'PLAC');
    return [
        'date'  => gedcom_parse_date($dateNode['value'] ?? null),
        'place' => isset($placeNode['value'])
            ? (trim($placeNode['value']) !== '' ? trim($placeNode['value']) : null)
            : null,
    ];
}

/**
 * Main entry. Parse GEDCOM text → array shaped exactly like the TS
 * ParseResult.
 */
function parse_gedcom(string $text): array
{
    $lines = gedcom_tokenize($text);
    $forest = gedcom_build_forest($lines);

    // First pass — assign UUIDs to every INDI / FAM xref so children
    // can resolve FAMC/FAMS pointers in the second pass.
    $xrefToUuid = [];
    foreach ($forest as $node) {
        if ($node['xref'] !== null
            && ($node['tag'] === 'INDI' || $node['tag'] === 'FAM')
        ) {
            $xrefToUuid[$node['xref']] = uuid_v4();
        }
    }

    $now = gmdate('Y-m-d\TH:i:s.000\Z');
    $persons = [];
    $relationships = [];
    $skipped = [];
    $bump = function (string $tag) use (&$skipped): void {
        $skipped[$tag] = ($skipped[$tag] ?? 0) + 1;
    };

    foreach ($forest as $node) {
        if ($node['xref'] === null) continue;

        if ($node['tag'] === 'INDI') {
            $id = $xrefToUuid[$node['xref']] ?? null;
            if ($id === null) continue;
            $nameNode = gedcom_child($node, 'NAME');
            $name = gedcom_parse_name($nameNode);
            $birth = gedcom_parse_event(gedcom_child($node, 'BIRT'));
            $death = gedcom_parse_event(gedcom_child($node, 'DEAT'));

            $noteParts = [];
            foreach (gedcom_children($node, 'NOTE') as $nn) {
                $t = gedcom_read_text($nn);
                if ($t !== '') $noteParts[] = $t;
            }
            $akaNode = gedcom_child($nameNode, '_AKA');
            $aka = $akaNode !== null ? trim($akaNode['value'] ?? '') : '';
            if ($aka !== '') $noteParts[] = "Also known as: $aka";
            $notes = implode("\n\n", $noteParts);

            // Track skipped sub-tags so the UI can show "what didn't
            // round-trip" without changing the JSON shape.
            $known = [
                'NAME', 'SEX', 'BIRT', 'DEAT', 'FAMC', 'FAMS', 'NOTE',
                'RIN', '_UID', '_UPD',
            ];
            foreach ($node['children'] as $c) {
                if (!in_array($c['tag'], $known, true)) {
                    $bump('INDI:' . $c['tag']);
                }
            }

            $sexNode = gedcom_child($node, 'SEX');
            $person = [
                'id'         => $id,
                'firstName'  => $name['firstName'] !== ''
                    ? $name['firstName']
                    : '(unknown)',
                'lastName'   => $name['lastName'] !== ''
                    ? $name['lastName']
                    : '(unknown)',
                'sex'        => gedcom_parse_sex($sexNode['value'] ?? null),
                'birthDate'  => $birth['date'],
                'birthPlace' => $birth['place'],
                'deathDate'  => $death['date'],
                'deathPlace' => $death['place'],
                'notes'      => $notes !== '' ? $notes : null,
                'photos'     => [],
                'archiveScans' => [],
                'createdAt'  => $now,
                'updatedAt'  => $now,
            ];
            if (isset($name['maidenName'])) {
                $person['maidenName'] = $name['maidenName'];
            }
            $persons[] = $person;
        } elseif ($node['tag'] === 'FAM') {
            // Family → 0-1 marriage / partnership edge + N parent-child edges.
            $husbVal = gedcom_child($node, 'HUSB')['value'] ?? null;
            $wifeVal = gedcom_child($node, 'WIFE')['value'] ?? null;
            $husbId = $husbVal !== null ? ($xrefToUuid[$husbVal] ?? null) : null;
            $wifeId = $wifeVal !== null ? ($xrefToUuid[$wifeVal] ?? null) : null;

            $known = [
                'HUSB', 'WIFE', 'CHIL', 'MARR', 'DIV', 'ENGA',
                'RIN', '_UID', '_UPD',
            ];
            foreach ($node['children'] as $c) {
                if (!in_array($c['tag'], $known, true)) {
                    $bump('FAM:' . $c['tag']);
                }
            }

            if ($husbId !== null && $wifeId !== null) {
                $marr = gedcom_child($node, 'MARR');
                $div = gedcom_child($node, 'DIV');
                $enga = gedcom_child($node, 'ENGA');
                // Same logic as TS: presence of MARR or DIV means
                // marriage; pure ENGA (no MARR, no DIV) means
                // partnership.
                $isMarriage = ($marr !== null) || ($div !== null) || ($enga === null);
                if ($isMarriage) {
                    $ev = gedcom_parse_event($marr);
                    $relationships[] = [
                        'id'       => uuid_v4(),
                        'type'     => 'marriage',
                        'personA'  => $husbId,
                        'personB'  => $wifeId,
                        'from'     => $ev['date'],
                        'to'       => null,
                        'divorced' => $div !== null,
                    ];
                } else {
                    $relationships[] = [
                        'id'      => uuid_v4(),
                        'type'    => 'partnership',
                        'personA' => $husbId,
                        'personB' => $wifeId,
                    ];
                }
            }

            // CHIL pointers — one parent-child edge per known parent.
            foreach (gedcom_children($node, 'CHIL') as $chilNode) {
                $chilVal = $chilNode['value'] ?? null;
                if ($chilVal === null) continue;
                $chilId = $xrefToUuid[$chilVal] ?? null;
                if ($chilId === null) continue;
                if ($husbId !== null) {
                    $relationships[] = [
                        'id'     => uuid_v4(),
                        'type'   => 'parent-child',
                        'parent' => $husbId,
                        'child'  => $chilId,
                    ];
                }
                if ($wifeId !== null) {
                    $relationships[] = [
                        'id'     => uuid_v4(),
                        'type'   => 'parent-child',
                        'parent' => $wifeId,
                        'child'  => $chilId,
                    ];
                }
            }
        }
    }

    // Final stats — same shape as TS ParseResult.stats.
    $indi = count($persons);
    $fam = 0;
    foreach ($forest as $n) {
        if ($n['tag'] === 'FAM' && $n['xref'] !== null) $fam++;
    }
    $pc = $m = $pa = 0;
    foreach ($relationships as $r) {
        if ($r['type'] === 'parent-child') $pc++;
        elseif ($r['type'] === 'marriage') $m++;
        elseif ($r['type'] === 'partnership') $pa++;
    }

    // Sorted skipped — most common first, same as TS.
    $skippedSorted = [];
    foreach ($skipped as $tag => $count) {
        $skippedSorted[] = ['tag' => $tag, 'count' => $count];
    }
    usort($skippedSorted, fn($a, $b) => $b['count'] - $a['count']);

    return [
        'persons'       => $persons,
        'relationships' => $relationships,
        'skipped'       => $skippedSorted,
        'stats'         => [
            'indi'         => $indi,
            'fam'          => $fam,
            'parentChild'  => $pc,
            'marriages'    => $m,
            'partnerships' => $pa,
        ],
    ];
}
