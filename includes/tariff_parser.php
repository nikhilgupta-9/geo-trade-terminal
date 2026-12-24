<?php

declare(strict_types=1);

/**
 * Parser for the Customs Tariff of India as CBIC publishes it: one PDF per
 * chapter, turned into text with `pdftotext -layout`. Pure functions, no
 * database access, so it can be tested on its own (tests/tariff_parser_test.php).
 *
 * A CBIC chapter page looks like this once converted (columns are separated
 * by two or more spaces):
 *
 *   Tariff Item   Description of goods                      Unit   Rate of duty
 *                                                                  Standard  Preferential Areas
 *   (1)           (2)                                       (3)    (4)       (5)
 *   0101          LIVE HORSES, ASSES, MULES AND HINNIES
 *                 - Horses:
 *   0101 21 00    -- Pure-bred breeding animals             u      30%       -
 *   0101 29       -- Other:
 *   0101 29 10    --- Horses for polo                       u      30%       -
 *
 * Only 8-digit lines ("0101 21 00") are tariff items and carry a rate. The
 * 4-digit heading and the dashed lines above an item are its context: "Other"
 * alone means nothing, so every item also gets a description_path such as
 * "Live horses, asses, mules and hinnies > Horses > Other > Horses for polo".
 */

const TARIFF_ITEM_RE = '/^\s*(\d{4})\s?(\d{2})\s?(\d{2})(?=\s)\s+(.*)$/u';
const TARIFF_SUBHEADING_RE = '/^\s*(\d{4})\s?(\d{2})(?=\s)\s+(.*)$/u';
const TARIFF_HEADING_RE = '/^\s*(\d{4})(?=\s)\s{2,}(\S.*)$/u';

/**
 * Turns one rate cell into a structured rate.
 *
 * @return array{kind: string, ad_valorem: ?float, text: string}
 *   kind is free | ad_valorem | specific | compound.
 *   ad_valorem is the percentage part (0 for Free), or null for a purely
 *   specific rate such as "Rs. 1500 per kg".
 */
function parse_tariff_rate(string $raw): array
{
    $text = trim(preg_replace('/\s+/u', ' ', $raw) ?? $raw);
    $lower = strtolower($text);

    if ($lower === 'free' || $lower === 'nil') {
        return ['kind' => 'free', 'ad_valorem' => 0.0, 'text' => $text];
    }

    $hasPercent = preg_match('/(\d+(?:\.\d+)?)\s*%/u', $text, $pct) === 1;
    $hasSpecific = preg_match('/\b(rs\.?|₹|per\b|\/\s?kg)/iu', $text) === 1;

    if ($hasPercent && ! $hasSpecific) {
        return ['kind' => 'ad_valorem', 'ad_valorem' => (float) $pct[1], 'text' => $text];
    }

    if ($hasPercent && $hasSpecific) {
        return ['kind' => 'compound', 'ad_valorem' => (float) $pct[1], 'text' => $text];
    }

    if ($hasSpecific) {
        return ['kind' => 'specific', 'ad_valorem' => null, 'text' => $text];
    }

    throw new InvalidArgumentException("Not a tariff rate: '{$raw}'");
}

/** True when a cell looks like a standard-rate cell. */
function is_tariff_rate_cell(string $cell): bool
{
    $c = trim($cell);
    if ($c === '') {
        return false;
    }
    if (preg_match('/^(free|nil)$/i', $c)) {
        return true;
    }
    if (preg_match('/^\d+(\.\d+)?\s*%/u', $c)) {
        return true;
    }

    return preg_match('/^(rs\.?|₹)\s*\d/iu', $c) === 1;
}

/** True when a cell looks like a preferential-rate cell ("-" means none). */
function is_tariff_pref_cell(string $cell): bool
{
    $c = trim($cell);

    return $c === '-' || $c === '–' || is_tariff_rate_cell($c);
}

/** Counts the leading dashes of a description ("--- Other" is level 3). */
function tariff_dash_level(string $description): int
{
    if (preg_match('/^([-–]\s?)+/u', ltrim($description), $m)) {
        return substr_count(str_replace('–', '-', $m[0]), '-');
    }

    return 0;
}

/** Strips leading dashes and trailing colons: "-- Other :" becomes "Other". */
function tariff_clean_description(string $description): string
{
    $d = preg_replace('/^([-–]\s?)+/u', '', trim($description)) ?? $description;
    $d = preg_replace('/\s*:\s*$/u', '', $d) ?? $d;
    $d = preg_replace('/\s+/u', ' ', $d) ?? $d;

    return trim($d);
}

/** Sentence-cases the ALL-CAPS heading text CBIC uses. */
function tariff_heading_case(string $text): string
{
    if (mb_strtoupper($text, 'UTF-8') !== $text) {
        return $text;
    }
    $lower = mb_strtolower($text, 'UTF-8');

    return mb_strtoupper(mb_substr($lower, 0, 1, 'UTF-8'), 'UTF-8') . mb_substr($lower, 1, null, 'UTF-8');
}

/** Splits a layout line into its columns (two or more spaces apart). */
function tariff_columns(string $text): array
{
    return array_values(array_filter(
        array_map('trim', preg_split('/\s{2,}/u', trim($text)) ?: []),
        static fn (string $c) => $c !== ''
    ));
}

/**
 * Reads the rate columns off the end of an item line, if they are there.
 *
 * @return array{description: string, unit: ?string, standard: string, preferential: ?string}|null
 */
function tariff_split_item_columns(string $rest): ?array
{
    $cols = tariff_columns($rest);
    $n = count($cols);

    // description | unit | standard | preferential
    if ($n >= 4 && is_tariff_rate_cell($cols[$n - 2]) && is_tariff_pref_cell($cols[$n - 1])) {
        return [
            'description' => implode(' ', array_slice($cols, 0, $n - 3)),
            'unit' => $cols[$n - 3],
            'standard' => $cols[$n - 2],
            'preferential' => in_array($cols[$n - 1], ['-', '–'], true) ? null : $cols[$n - 1],
        ];
    }

    // description | unit | standard   (preferential column left blank)
    if ($n >= 3 && is_tariff_rate_cell($cols[$n - 1]) && ! is_tariff_rate_cell($cols[$n - 2])) {
        return [
            'description' => implode(' ', array_slice($cols, 0, $n - 2)),
            'unit' => $cols[$n - 2],
            'standard' => $cols[$n - 1],
            'preferential' => null,
        ];
    }

    // unit | standard | preferential, with the description wrapped onto
    // earlier lines (rare, but happens on long descriptions)
    if ($n === 3 && is_tariff_rate_cell($cols[1]) && is_tariff_pref_cell($cols[2])) {
        return ['description' => '', 'unit' => $cols[0], 'standard' => $cols[1], 'preferential' => in_array($cols[2], ['-', '–'], true) ? null : $cols[2]];
    }

    return null;
}

/**
 * Parses the text of one or more CBIC chapter files.
 *
 * @return array{items: list<array>, warnings: list<string>}
 *   Each item: code (0101.21.00), code_normalized (01012100), chapter,
 *   heading, description, description_path, unit, rate (parse_tariff_rate
 *   result), preferential_text, source_line.
 */
function parse_cbic_tariff_text(string $text, string $sourceName = 'input'): array
{
    $items = [];
    $warnings = [];

    $lines = preg_split('/\R/u', str_replace("\f", "\n", $text)) ?: [];

    $headingText = null;      // "Live horses, asses, mules and hinnies"
    $context = [];            // dash level => description, for lines above an item
    $pending = null;          // item whose rate has not appeared yet
    $last = null;             // index into $items of the last complete item
    $lastContextLevel = null; // where a wrapped description line belongs
    $started = false;

    $flushPending = static function () use (&$pending, &$warnings, $sourceName): void {
        if ($pending !== null) {
            $warnings[] = "{$sourceName}: no rate found for {$pending['code']} ({$pending['description']}), skipped";
            $pending = null;
        }
    };

    foreach ($lines as $lineNo => $line) {
        $raw = rtrim($line);
        $trim = trim($raw);
        if ($trim === '') {
            continue;
        }

        // Page furniture: column headers, column numbers, page numbers,
        // "SECTION I", "CHAPTER 1", running heads.
        if (preg_match('/^\(1\)\s+\(2\)/', $trim)
            || preg_match('/^(tariff item|description of goods|rate of duty|standard|preferential)/i', $trim)
            || preg_match('/^(section|chapter)\s+[ivxlc\d]+\b/i', $trim)
            || preg_match('/^\d{1,4}$/', $trim)
        ) {
            continue;
        }

        if (preg_match(TARIFF_ITEM_RE, $raw, $m)) {
            $flushPending();
            $started = true;
            $code = "{$m[1]}.{$m[2]}.{$m[3]}";
            $rest = $m[4];
            $item = [
                'code' => $code,
                'code_normalized' => $m[1] . $m[2] . $m[3],
                'chapter' => (int) substr($m[1], 0, 2),
                'heading' => $m[1],
                'description' => '',
                'description_path' => '',
                'unit' => null,
                'rate' => null,
                'preferential_text' => null,
                'source_line' => $lineNo + 1,
                '_level' => 0,
                '_desc_raw' => '',
            ];

            $cols = tariff_split_item_columns($rest);
            if ($cols !== null) {
                $item['_desc_raw'] = $cols['description'];
                $item['unit'] = $cols['unit'] === '-' ? null : $cols['unit'];
                try {
                    $item['rate'] = parse_tariff_rate($cols['standard']);
                } catch (InvalidArgumentException $e) {
                    $warnings[] = "{$sourceName}:" . ($lineNo + 1) . " {$code}: " . $e->getMessage();
                    continue;
                }
                $item['preferential_text'] = $cols['preferential'];
                $items[] = finish_tariff_item($item, $headingText, $context);
                $last = array_key_last($items);
            } else {
                $item['_desc_raw'] = implode(' ', tariff_columns($rest));
                $pending = $item;
                $last = null;
            }
            $lastContextLevel = null;
            continue;
        }

        if (preg_match(TARIFF_SUBHEADING_RE, $raw, $m)) {
            // "0101 29   -- Other:" — a 6-digit group line, context only.
            $flushPending();
            $started = true;
            $desc = implode(' ', tariff_columns($m[3]));
            $level = max(1, tariff_dash_level($desc));
            $context = array_filter($context, static fn ($k) => $k < $level, ARRAY_FILTER_USE_KEY);
            $context[$level] = tariff_clean_description($desc);
            $lastContextLevel = $level;
            $last = null;
            continue;
        }

        if (preg_match(TARIFF_HEADING_RE, $raw, $m) && ! is_tariff_rate_cell($m[2])) {
            $flushPending();
            $started = true;
            $cols = tariff_columns($m[2]);
            $headingText = tariff_heading_case(tariff_clean_description($cols[0] ?? $m[2]));
            $context = [];
            $lastContextLevel = 0;
            $last = null;

            // A heading with no subdivisions is itself the item: "0802  ... kg  30%  -"
            // is printed as "0802 00 00" by CBIC, so nothing to do here.
            continue;
        }

        if (! $started) {
            continue; // chapter notes before the first heading
        }

        // A line without a code: either a dashed context line ("- Horses:"),
        // the rate columns of a pending item, or a wrapped continuation.
        if ($pending !== null) {
            $cols = tariff_split_item_columns($trim);
            if ($cols !== null) {
                $pending['_desc_raw'] = trim($pending['_desc_raw'] . ' ' . $cols['description']);
                $pending['unit'] = $cols['unit'] === '-' ? null : $cols['unit'];
                try {
                    $pending['rate'] = parse_tariff_rate($cols['standard']);
                    $pending['preferential_text'] = $cols['preferential'];
                    $items[] = finish_tariff_item($pending, $headingText, $context);
                    $last = array_key_last($items);
                } catch (InvalidArgumentException $e) {
                    $warnings[] = "{$sourceName}:" . ($lineNo + 1) . " {$pending['code']}: " . $e->getMessage();
                }
                $pending = null;
                continue;
            }
            $pending['_desc_raw'] = trim($pending['_desc_raw'] . ' ' . implode(' ', tariff_columns($trim)));
            continue;
        }

        $firstChar = mb_substr($trim, 0, 1, 'UTF-8');
        if ($firstChar === '-' || $firstChar === '–') {
            $level = tariff_dash_level($trim);
            $context = array_filter($context, static fn ($k) => $k < $level, ARRAY_FILTER_USE_KEY);
            $context[$level] = tariff_clean_description(implode(' ', tariff_columns($trim)));
            $lastContextLevel = $level;
            $last = null;
            continue;
        }

        // Wrapped text. Words like "whichever is higher" finish a rate
        // cell; anything else continues the last description we saw.
        if ($last !== null && in_array($items[$last]['rate']['kind'], ['specific', 'compound'], true)
            && preg_match('/^(whichever|is higher|per\b|of\b|kg\b|plus\b)/i', $trim)
        ) {
            $items[$last]['rate']['text'] .= ' ' . $trim;
            continue;
        }
        if ($last !== null) {
            $items[$last]['description'] = trim($items[$last]['description'] . ' ' . implode(' ', tariff_columns($trim)));
            $items[$last]['description_path'] = trim($items[$last]['description_path'] . ' ' . implode(' ', tariff_columns($trim)));
            continue;
        }
        if ($lastContextLevel !== null) {
            if ($lastContextLevel === 0 && $headingText !== null) {
                $headingText .= ' ' . tariff_heading_case(implode(' ', tariff_columns($trim)));
            } elseif (isset($context[$lastContextLevel])) {
                $context[$lastContextLevel] = tariff_clean_description($context[$lastContextLevel] . ' ' . implode(' ', tariff_columns($trim)));
            }
        }
    }

    $flushPending();

    // A code printed twice (page break repeats, or an error) keeps the first.
    $seen = [];
    $unique = [];
    foreach ($items as $item) {
        if (isset($seen[$item['code_normalized']])) {
            $warnings[] = "{$sourceName}: {$item['code']} appears more than once, kept the first";
            continue;
        }
        $seen[$item['code_normalized']] = true;
        $unique[] = $item;
    }

    return ['items' => $unique, 'warnings' => $warnings];
}

/** Builds description and description_path from the item and its context. */
function finish_tariff_item(array $item, ?string $headingText, array $context): array
{
    $level = tariff_dash_level($item['_desc_raw']);
    $desc = tariff_clean_description($item['_desc_raw']);

    $path = [];
    if ($headingText !== null && $headingText !== '') {
        $path[] = $headingText;
    }
    ksort($context);
    foreach ($context as $ctxLevel => $ctxText) {
        if ($level === 0 || $ctxLevel < $level) {
            $path[] = $ctxText;
        }
    }
    if ($desc !== '') {
        $path[] = $desc;
    }

    $item['description'] = $desc !== '' ? $desc : ($headingText ?? $item['code']);
    $item['description_path'] = implode(' > ', $path);
    unset($item['_level'], $item['_desc_raw']);

    return $item;
}

/**
 * Reads a CSV export instead of a PDF: columns tariff_item, description,
 * unit, standard_rate, preferential_rate (header row required, extra
 * columns ignored). Useful when the tariff comes from a spreadsheet.
 */
function parse_tariff_csv(string $path): array
{
    $items = [];
    $warnings = [];
    $fh = fopen($path, 'r');
    if ($fh === false) {
        throw new RuntimeException("Cannot open {$path}");
    }
    $header = fgetcsv($fh, escape: '\\');
    $header = array_map(static fn ($h) => strtolower(trim((string) $h)), $header ?: []);
    foreach (['tariff_item', 'description', 'standard_rate'] as $required) {
        if (! in_array($required, $header, true)) {
            throw new RuntimeException("{$path}: CSV header needs a '{$required}' column");
        }
    }
    $row = 1;
    while (($cells = fgetcsv($fh, escape: '\\')) !== false) {
        $row++;
        $r = array_combine($header, array_pad(array_slice($cells, 0, count($header)), count($header), ''));
        $digits = preg_replace('/\D/', '', (string) $r['tariff_item']) ?? '';
        if (strlen($digits) !== 8) {
            $warnings[] = basename($path) . ":{$row}: '{$r['tariff_item']}' is not an 8-digit tariff item, skipped";
            continue;
        }
        try {
            $rate = parse_tariff_rate((string) $r['standard_rate']);
        } catch (InvalidArgumentException $e) {
            $warnings[] = basename($path) . ":{$row}: " . $e->getMessage();
            continue;
        }
        $desc = tariff_clean_description((string) $r['description']);
        $pref = trim((string) ($r['preferential_rate'] ?? ''));
        $items[] = [
            'code' => substr($digits, 0, 4) . '.' . substr($digits, 4, 2) . '.' . substr($digits, 6, 2),
            'code_normalized' => $digits,
            'chapter' => (int) substr($digits, 0, 2),
            'heading' => substr($digits, 0, 4),
            'description' => $desc,
            'description_path' => trim((string) ($r['description_path'] ?? '')) ?: $desc,
            'unit' => trim((string) ($r['unit'] ?? '')) ?: null,
            'rate' => $rate,
            'preferential_text' => ($pref === '' || $pref === '-') ? null : $pref,
            'source_line' => $row,
        ];
    }
    fclose($fh);

    return ['items' => $items, 'warnings' => $warnings];
}

/**
 * IGST rates by HS prefix, from a CSV with columns hs_prefix, igst_rate
 * and optionally source_ref. The longest matching prefix wins, the way
 * the IGST rate schedule is written (chapter, heading, sub-heading or
 * tariff item).
 *
 * @return array<string, array{rate: float, source_ref: string}>
 */
function load_igst_prefix_csv(string $path): array
{
    $map = [];
    $fh = fopen($path, 'r');
    if ($fh === false) {
        throw new RuntimeException("Cannot open {$path}");
    }
    $header = array_map(static fn ($h) => strtolower(trim((string) $h)), fgetcsv($fh, escape: '\\') ?: []);
    while (($cells = fgetcsv($fh, escape: '\\')) !== false) {
        $r = array_combine($header, array_pad(array_slice($cells, 0, count($header)), count($header), ''));
        $prefix = preg_replace('/\D/', '', (string) ($r['hs_prefix'] ?? '')) ?? '';
        if ($prefix === '' || ! is_numeric($r['igst_rate'] ?? null)) {
            continue;
        }
        $map[$prefix] = ['rate' => (float) $r['igst_rate'], 'source_ref' => (string) ($r['source_ref'] ?? '')];
    }
    fclose($fh);
    krsort($map, SORT_STRING);

    return $map;
}

/** Longest-prefix IGST lookup for an 8-digit code. */
function igst_for_code(string $codeNormalized, array $igstMap): ?array
{
    for ($len = strlen($codeNormalized); $len >= 2; $len--) {
        $prefix = substr($codeNormalized, 0, $len);
        if (isset($igstMap[$prefix])) {
            return $igstMap[$prefix];
        }
    }

    return null;
}
