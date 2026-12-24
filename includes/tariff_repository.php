<?php

declare(strict_types=1);

/** Read queries on the tariff master, shared by the api/ endpoints. */

/** The active rate row for each code: the newest active row only. */
const ACTIVE_RATE_JOIN = "LEFT JOIN duty_rates d ON d.id = (
        SELECT d2.id FROM duty_rates d2
        WHERE d2.hs_code_id = h.id AND d2.status = 'active'
        ORDER BY d2.effective_from DESC, d2.id DESC LIMIT 1)";

const HS_SELECT = "SELECT h.code, h.code_normalized, h.chapter, h.heading, h.description, h.description_path, h.unit, h.source,
            c.title AS chapter_title,
            d.bcd_rate, d.bcd_rate_text, d.bcd_rate_kind, d.bcd_pref_rate_text,
            d.sws_rate, d.igst_rate, d.igst_verified, d.aidc_rate, d.effective_from,
            ti.source_label, ti.source_date
        FROM hs_codes h
        LEFT JOIN hs_chapters c ON c.chapter = h.chapter
        " . ACTIVE_RATE_JOIN . "
        LEFT JOIN tariff_imports ti ON ti.id = d.tariff_import_id";

/** Shapes a row for JSON: numbers as numbers, nulls kept. */
function tariff_row_out(array $r): array
{
    $num = static fn ($v) => $v === null ? null : (float) $v;

    return [
        'code' => $r['code'],
        'code_normalized' => $r['code_normalized'],
        'chapter' => (int) $r['chapter'],
        'chapter_title' => $r['chapter_title'],
        'heading' => $r['heading'],
        'description' => $r['description'],
        'description_path' => $r['description_path'] ?: $r['description'],
        'unit' => $r['unit'],
        'is_tariff_item' => strlen((string) $r['code_normalized']) === 8,
        'rates' => $r['bcd_rate'] === null ? null : [
            'bcd' => $num($r['bcd_rate']),
            'bcd_text' => $r['bcd_rate_text'] ?? ($num($r['bcd_rate']) . '%'),
            'bcd_kind' => $r['bcd_rate_kind'] ?? 'ad_valorem',
            'bcd_preferential_text' => $r['bcd_pref_rate_text'],
            'sws' => $num($r['sws_rate']),
            'aidc' => $num($r['aidc_rate']),
            'igst' => $num($r['igst_rate']),
            'igst_verified' => (bool) (int) ($r['igst_verified'] ?? 0),
            'effective_from' => $r['effective_from'],
        ],
        'source' => $r['source_label'] ? ['label' => $r['source_label'], 'date' => $r['source_date']] : ['label' => 'Sample data (not from the CBIC tariff)', 'date' => null],
    ];
}

/**
 * Search by code (any number of digits, with or without dots and spaces)
 * or by words in the description. Tariff items (8 digits) come first.
 */
function tariff_search(PDO $pdo, string $q, ?int $chapter, int $limit): array
{
    $q = trim($q);
    $digits = preg_replace('/[\s.\-]/', '', $q) ?? '';
    $where = ['h.is_active = 1'];
    $params = [];

    if ($chapter !== null) {
        $where[] = 'h.chapter = :chapter';
        $params['chapter'] = $chapter;
    }

    if ($q !== '' && ctype_digit($digits)) {
        $where[] = 'h.code_normalized LIKE :prefix';
        $params['prefix'] = $digits . '%';
    } elseif ($q !== '') {
        $words = array_slice(array_filter(preg_split('/\s+/u', mb_strtolower($q)) ?: [], static fn ($w) => mb_strlen($w) >= 2), 0, 5);
        foreach ($words as $n => $w) {
            $where[] = "(LOWER(h.description_path) LIKE :w{$n} OR LOWER(h.description) LIKE :w{$n}b)";
            $params["w{$n}"] = '%' . $w . '%';
            $params["w{$n}b"] = '%' . $w . '%';
        }
    }

    $sql = HS_SELECT . ' WHERE ' . implode(' AND ', $where)
        . ' ORDER BY (CHAR_LENGTH(h.code_normalized) = 8) DESC, h.code_normalized ASC LIMIT ' . max(1, min($limit, 100));
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);

    return array_map('tariff_row_out', $stmt->fetchAll());
}

function tariff_find(PDO $pdo, string $code): ?array
{
    $digits = preg_replace('/\D/', '', $code) ?? '';
    if ($digits === '') {
        return null;
    }
    $stmt = $pdo->prepare(HS_SELECT . ' WHERE h.code_normalized = :n AND h.is_active = 1 LIMIT 1');
    $stmt->execute(['n' => $digits]);
    $row = $stmt->fetch();

    return $row === false ? null : tariff_row_out($row);
}

/** All 98 chapters with how many tariff items are loaded for each. */
function tariff_chapters(PDO $pdo): array
{
    $rows = $pdo->query(
        "SELECT c.chapter, c.title, c.is_reserved, s.roman AS section, s.title AS section_title,
                COUNT(h.id) AS items
         FROM hs_chapters c
         JOIN hs_sections s ON s.section_no = c.section_no
         LEFT JOIN hs_codes h ON h.chapter = c.chapter AND h.is_active = 1 AND CHAR_LENGTH(h.code_normalized) = 8
         GROUP BY c.chapter, c.title, c.is_reserved, s.roman, s.title
         ORDER BY c.chapter"
    )->fetchAll();

    return array_map(static fn ($r) => [
        'chapter' => (int) $r['chapter'],
        'title' => $r['title'],
        'section' => $r['section'],
        'section_title' => $r['section_title'],
        'is_reserved' => (bool) (int) $r['is_reserved'],
        'items_loaded' => (int) $r['items'],
    ], $rows);
}
