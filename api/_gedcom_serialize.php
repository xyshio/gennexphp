<?php
declare(strict_types=1);

/**
 * GEDCOM 5.5.1 serializer — PHP port of lib/gedcom/serialize.ts.
 *
 * Symmetry: feeding this output back through parse_gedcom() yields
 * the same persons + relationships (modulo stuff we don't store like
 * RIN / _UID). Lossless within our domain shape.
 *
 *   - Individuals get xrefs @I1@, @I2@, ...
 *   - Families get @F1@, @F2@, ...
 *   - A FAM record is emitted for every distinct PARENT-PAIR (or
 *     single-parent set) plus every marriage / partnership pair even
 *     when childless.
 *   - Surname semantics mirror the parser: when maidenName is set,
 *     SURN carries the birth surname and _MARNM carries the
 *     post-marriage lastName (MyHeritage convention).
 *   - Partnerships emitted as `ENGA` so the parser detects them on
 *     round-trip.
 */

const GEDCOM_MONTH_NAMES = [
    'JAN','FEB','MAR','APR','MAY','JUN','JUL','AUG','SEP','OCT','NOV','DEC',
];

/** Inverse of gedcom_parse_date. */
function format_gedcom_date(?string $iso): ?string
{
    if ($iso === null) return null;
    if (preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $iso, $m)) {
        $mNum = (int)$m[2];
        if ($mNum >= 1 && $mNum <= 12) {
            return (int)$m[3] . ' ' . GEDCOM_MONTH_NAMES[$mNum - 1] . ' ' . $m[1];
        }
    }
    if (preg_match('/^(\d{4})-(\d{2})$/', $iso, $m)) {
        $mNum = (int)$m[2];
        if ($mNum >= 1 && $mNum <= 12) {
            return GEDCOM_MONTH_NAMES[$mNum - 1] . ' ' . $m[1];
        }
    }
    if (preg_match('/^(\d{4})$/', $iso, $m)) {
        return $m[1];
    }
    return $iso;
}

function _gw_line(array &$lines, int $level, string $tag, ?string $value = null): void
{
    $v = $value !== null ? trim($value) : '';
    $lines[] = $v !== '' ? "$level $tag $v" : "$level $tag";
}

function _gw_ref(array &$lines, int $level, string $tag, string $xref): void
{
    $lines[] = "$level $tag $xref";
}

/** Multi-line text — first line as TAG, rest as CONT/CONC.
 *  248-char chunking keeps strict parsers happy. */
function _gw_text(array &$lines, int $level, string $tag, string $text): void
{
    $text = str_replace(["\r\n", "\r"], "\n", $text);
    $paragraphs = explode("\n", $text);
    $first = true;
    foreach ($paragraphs as $idx => $para) {
        $chunks = str_split($para, 248);
        if (empty($chunks)) $chunks = [''];
        foreach ($chunks as $ci => $chunk) {
            if ($first && $ci === 0) {
                _gw_line($lines, $level, $tag, $chunk);
                $first = false;
            } elseif ($ci === 0) {
                _gw_line($lines, $level + 1, 'CONT', $chunk);
            } else {
                _gw_line($lines, $level + 1, 'CONC', $chunk);
            }
        }
    }
}

/** Pick HUSB / WIFE for a parent pair based on sex; deterministic
 *  fallback for unknown / same-sex pairs. */
function _assign_husb_wife(string $a, string $b, array $byId): array
{
    $pa = $byId[$a] ?? null;
    $pb = $byId[$b] ?? null;
    $sexA = $pa['sex'] ?? null;
    $sexB = $pb['sex'] ?? null;
    if ($sexA === 'M' && $sexB !== 'M') return ['husb' => $a, 'wife' => $b];
    if ($sexB === 'M' && $sexA !== 'M') return ['husb' => $b, 'wife' => $a];
    if ($sexA === 'F' && $sexB !== 'F') return ['wife' => $a, 'husb' => $b];
    if ($sexB === 'F' && $sexA !== 'F') return ['wife' => $b, 'husb' => $a];
    $sorted = [$a, $b];
    sort($sorted);
    return ['husb' => $sorted[0], 'wife' => $sorted[1]];
}

function serialize_gedcom(array $tree): string
{
    $lines = [];
    $byId = [];
    foreach ($tree['persons'] as $p) $byId[$p['id']] = $p;

    // ---- person xref allocation (deterministic by tree order) ----
    $personXref = [];
    foreach ($tree['persons'] as $i => $p) {
        $personXref[$p['id']] = '@I' . ($i + 1) . '@';
    }

    // ---- group parent-child edges into FAM records ----
    $childParents = [];
    foreach ($tree['relationships'] as $r) {
        if (($r['type'] ?? '') === 'parent-child') {
            $childParents[$r['child']] ??= [];
            $childParents[$r['child']][] = $r['parent'];
        }
    }

    $familyByKey = [];
    $nextFamN = 1;

    $getOrCreateFam = function (?string $a, ?string $b) use (
        &$familyByKey, &$nextFamN, $byId
    ): array {
        $ids = array_values(array_filter([$a, $b]));
        sort($ids);
        $key = implode('|', $ids);
        if (isset($familyByKey[$key])) return [$key, $familyByKey[$key]];
        $fam = [
            'xref' => '@F' . $nextFamN . '@',
            'husb' => null,
            'wife' => null,
            'children' => [],
            'marriage' => null,
            'partnership' => null,
        ];
        $nextFamN++;
        if ($a !== null && $b !== null) {
            $sides = _assign_husb_wife($a, $b, $byId);
            $fam['husb'] = $sides['husb'];
            $fam['wife'] = $sides['wife'];
        } elseif ($a !== null) {
            $p = $byId[$a] ?? null;
            if (($p['sex'] ?? null) === 'F') $fam['wife'] = $a;
            else $fam['husb'] = $a;
        }
        $familyByKey[$key] = $fam;
        return [$key, $fam];
    };

    // Assign children to families.
    foreach ($childParents as $childId => $parents) {
        sort($parents);
        [$key, $fam] = $getOrCreateFam($parents[0] ?? null, $parents[1] ?? null);
        $fam['children'][] = $childId;
        $familyByKey[$key] = $fam;
    }

    // Attach marriage / partnership records.
    foreach ($tree['relationships'] as $r) {
        $type = $r['type'] ?? '';
        if ($type === 'marriage' || $type === 'partnership') {
            [$key, $fam] = $getOrCreateFam($r['personA'], $r['personB']);
            if ($type === 'marriage') $fam['marriage'] = $r;
            else $fam['partnership'] = $r;
            $familyByKey[$key] = $fam;
        }
    }

    // Stable family ordering by xref number.
    $families = array_values($familyByKey);
    usort($families, function ($a, $b) {
        $na = (int)substr($a['xref'], 2, -1);
        $nb = (int)substr($b['xref'], 2, -1);
        return $na - $nb;
    });

    // FAMC + FAMS lookups for person records.
    $famsByPerson = [];
    $famcByPerson = [];
    foreach ($families as $fam) {
        if ($fam['husb']) $famsByPerson[$fam['husb']][] = $fam['xref'];
        if ($fam['wife']) $famsByPerson[$fam['wife']][] = $fam['xref'];
        foreach ($fam['children'] as $c) {
            if (!isset($famcByPerson[$c])) $famcByPerson[$c] = $fam['xref'];
        }
    }

    // ---- HEAD ----
    _gw_line($lines, 0, 'HEAD');
    _gw_line($lines, 1, 'GEDC');
    _gw_line($lines, 2, 'VERS', '5.5.1');
    _gw_line($lines, 2, 'FORM', 'LINEAGE-LINKED');
    _gw_line($lines, 1, 'CHAR', 'UTF-8');
    _gw_line($lines, 1, 'SOUR', 'gennex');
    _gw_line($lines, 2, 'NAME', 'gennex (PHP)');
    _gw_line($lines, 2, 'VERS', '0.1.0');
    _gw_line($lines, 1, 'DATE', format_gedcom_date(gmdate('Y-m-d')) ?? '');
    if (!empty($tree['metadata']['name'])) {
        _gw_line($lines, 1, 'FILE', $tree['metadata']['name']);
    }

    // ---- INDI records ----
    foreach ($tree['persons'] as $p) {
        $xref = $personXref[$p['id']];
        $lines[] = "0 $xref INDI";

        $surForName = (!empty($p['maidenName']) && ($p['maidenName'] ?? null) !== ($p['lastName'] ?? null))
            ? $p['maidenName']
            : ($p['lastName'] ?? '');
        _gw_line($lines, 1, 'NAME', trim(($p['firstName'] ?? '') . ' /' . $surForName . '/'));
        if (!empty($p['firstName'])) _gw_line($lines, 2, 'GIVN', $p['firstName']);
        if ($surForName !== '') _gw_line($lines, 2, 'SURN', $surForName);
        if (!empty($p['maidenName']) && !empty($p['lastName']) && $p['maidenName'] !== $p['lastName']) {
            _gw_line($lines, 2, '_MARNM', $p['lastName']);
        }

        if (!empty($p['sex'])) _gw_line($lines, 1, 'SEX', $p['sex']);

        if (!empty($p['birthDate']) || !empty($p['birthPlace'])) {
            _gw_line($lines, 1, 'BIRT');
            $d = format_gedcom_date($p['birthDate'] ?? null);
            if ($d) _gw_line($lines, 2, 'DATE', $d);
            if (!empty($p['birthPlace'])) _gw_line($lines, 2, 'PLAC', $p['birthPlace']);
        }
        if (!empty($p['deathDate']) || !empty($p['deathPlace'])) {
            _gw_line($lines, 1, 'DEAT');
            $d = format_gedcom_date($p['deathDate'] ?? null);
            if ($d) _gw_line($lines, 2, 'DATE', $d);
            if (!empty($p['deathPlace'])) _gw_line($lines, 2, 'PLAC', $p['deathPlace']);
        }

        if (!empty($p['notes'])) _gw_text($lines, 1, 'NOTE', $p['notes']);

        if (isset($famcByPerson[$p['id']])) {
            _gw_ref($lines, 1, 'FAMC', $famcByPerson[$p['id']]);
        }
        foreach ($famsByPerson[$p['id']] ?? [] as $f) {
            _gw_ref($lines, 1, 'FAMS', $f);
        }
    }

    // ---- FAM records ----
    foreach ($families as $fam) {
        $lines[] = "0 {$fam['xref']} FAM";
        if ($fam['husb']) _gw_ref($lines, 1, 'HUSB', $personXref[$fam['husb']]);
        if ($fam['wife']) _gw_ref($lines, 1, 'WIFE', $personXref[$fam['wife']]);
        foreach ($fam['children'] as $c) {
            _gw_ref($lines, 1, 'CHIL', $personXref[$c]);
        }
        if ($fam['marriage']) {
            _gw_line($lines, 1, 'MARR');
            $d = format_gedcom_date($fam['marriage']['from'] ?? null);
            if ($d) _gw_line($lines, 2, 'DATE', $d);
            if (!empty($fam['marriage']['to'])) {
                _gw_line($lines, 2, 'NOTE', 'Ended: ' . $fam['marriage']['to']);
            }
            if (!empty($fam['marriage']['divorced'])) _gw_line($lines, 1, 'DIV', 'Y');
        } elseif ($fam['partnership']) {
            // ENGA = engagement, the standard tag the parser uses to
            // distinguish partnership from marriage. Lossless round-trip.
            _gw_line($lines, 1, 'ENGA');
            $d = format_gedcom_date($fam['partnership']['from'] ?? null);
            if ($d) _gw_line($lines, 2, 'DATE', $d);
        }
    }

    // ---- TRLR ----
    _gw_line($lines, 0, 'TRLR');

    // BOM + CRLF endings to match MyHeritage convention.
    return "\xEF\xBB\xBF" . implode("\r\n", $lines) . "\r\n";
}
