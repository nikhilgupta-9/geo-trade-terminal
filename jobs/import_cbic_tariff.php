<?php

declare(strict_types=1);

/**
 * Imports the Customs Tariff of India (all chapters) into hs_codes and
 * duty_rates. Repeatable: run it again on a newer tariff and only the
 * lines that changed get a new duty_rates row; the old row is kept as
 * history (status superseded, effective_to set), never overwritten.
 *
 * Dry run by default. Nothing is written until you add --apply.
 *
 *   php jobs/import_cbic_tariff.php --dir=/path/to/cbic-chapters \
 *       --source-label="CBIC Customs Tariff" --source-date=2026-12-01 \
 *       [--source-url=https://...] [--effective-from=2026-12-01] \
 *       [--igst-csv=data/igst_rates.csv] [--report=import-report.json] [--apply]
 *
 * --dir      folder of chapter files: .pdf (needs pdftotext), .txt (pdftotext
 *            -layout output) or .csv (tariff_item, description, unit,
 *            standard_rate, preferential_rate). --file=... works for one file.
 * --source-date  the "updated up to" date CBIC prints on the tariff. Required
 *            with --apply so every rate can be traced to its source.
 *
 * See jobs/README.md for where to download the CBIC files.
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

require_once __DIR__ . '/../includes/tariff_parser.php';

$opts = getopt('', ['dir:', 'file:', 'source-label:', 'source-url:', 'source-date:', 'effective-from:', 'igst-csv:', 'report:', 'apply', 'help']);

if (isset($opts['help']) || (! isset($opts['dir']) && ! isset($opts['file']))) {
    fwrite(STDERR, "Usage: php jobs/import_cbic_tariff.php --dir=FOLDER --source-date=YYYY-MM-DD [--apply]\nSee the comment at the top of this file.\n");
    exit(2);
}

$apply = isset($opts['apply']);
$sourceLabel = (string) ($opts['source-label'] ?? 'CBIC Customs Tariff');
$sourceUrl = isset($opts['source-url']) ? (string) $opts['source-url'] : null;
$sourceDate = isset($opts['source-date']) ? (string) $opts['source-date'] : null;
$effectiveFrom = (string) ($opts['effective-from'] ?? $sourceDate ?? date('Y-m-d'));

foreach (['source-date' => $sourceDate, 'effective-from' => $effectiveFrom] as $name => $value) {
    if ($value !== null && ! preg_match('/^\d{4}-\d{2}-\d{2}$/', $value)) {
        fwrite(STDERR, "--{$name} must be YYYY-MM-DD\n");
        exit(2);
    }
}
if ($apply && $sourceDate === null) {
    fwrite(STDERR, "--apply needs --source-date (the date CBIC says the tariff is updated to)\n");
    exit(2);
}

// ---------------------------------------------------------------- files
$files = [];
if (isset($opts['dir'])) {
    $dir = rtrim((string) $opts['dir'], '/');
    foreach (glob($dir . '/*.{pdf,PDF,txt,TXT,csv,CSV}', GLOB_BRACE) ?: [] as $f) {
        $files[] = $f;
    }
}
foreach ((array) ($opts['file'] ?? []) as $f) {
    $files[] = (string) $f;
}
$files = array_values(array_unique($files));
natsort($files);
if ($files === []) {
    fwrite(STDERR, "No .pdf, .txt or .csv files found.\n");
    exit(2);
}

// When both chapter01.pdf and chapter01.txt exist, use the .txt only.
$byBase = [];
foreach ($files as $f) {
    $base = preg_replace('/\.(pdf|txt|csv)$/i', '', $f);
    $ext = strtolower(pathinfo($f, PATHINFO_EXTENSION));
    if (! isset($byBase[$base]) || $ext !== 'pdf') {
        $byBase[$base] = $f;
    }
}

$igstMap = isset($opts['igst-csv']) ? load_igst_prefix_csv((string) $opts['igst-csv']) : [];

// ---------------------------------------------------------------- parse
$allItems = [];
$perFile = [];
$warnings = [];

foreach ($byBase as $file) {
    $ext = strtolower(pathinfo($file, PATHINFO_EXTENSION));
    $sha = hash_file('sha256', $file);

    if ($ext === 'csv') {
        $parsed = parse_tariff_csv($file);
    } else {
        if ($ext === 'pdf') {
            $text = pdf_to_layout_text($file);
            if ($text === null) {
                $warnings[] = basename($file) . ': pdftotext is not installed here; convert it with `pdftotext -layout` and pass the .txt';
                continue;
            }
        } else {
            $text = (string) file_get_contents($file);
        }
        $parsed = parse_cbic_tariff_text($text, basename($file));
    }

    $chapters = array_values(array_unique(array_map(static fn ($i) => $i['chapter'], $parsed['items'])));
    $perFile[] = ['file' => basename($file), 'sha256' => $sha, 'items' => count($parsed['items']), 'chapters' => $chapters, 'warnings' => $parsed['warnings']];
    array_push($warnings, ...$parsed['warnings']);

    foreach ($parsed['items'] as $item) {
        if (isset($allItems[$item['code_normalized']])) {
            $warnings[] = "{$item['code']} is in more than one file, kept " . $allItems[$item['code_normalized']]['_file'];
            continue;
        }
        $item['_file'] = basename($file);
        $item['_sha'] = $sha;
        $allItems[$item['code_normalized']] = $item;
    }
}

// ---------------------------------------------------------------- coverage
$coverage = array_fill(1, 98, 0);
$kinds = ['ad_valorem' => 0, 'free' => 0, 'specific' => 0, 'compound' => 0];
$igstFound = 0;
foreach ($allItems as $item) {
    if ($item['chapter'] >= 1 && $item['chapter'] <= 98) {
        $coverage[$item['chapter']]++;
    }
    $kinds[$item['rate']['kind']]++;
    if (igst_for_code($item['code_normalized'], $igstMap) !== null) {
        $igstFound++;
    }
}
$missingChapters = array_keys(array_filter($coverage, static fn ($n, $ch) => $n === 0 && $ch !== 77, ARRAY_FILTER_USE_BOTH));

echo sprintf("Parsed %d tariff items from %d file(s).\n", count($allItems), count($perFile));
echo sprintf("Rate kinds: %d ad valorem, %d free, %d specific, %d compound.\n", $kinds['ad_valorem'], $kinds['free'], $kinds['specific'], $kinds['compound']);
echo sprintf("Chapters with items: %d of 97 (chapter 77 is reserved).\n", 97 - count($missingChapters));
if ($missingChapters !== []) {
    echo 'Missing chapters: ' . implode(', ', $missingChapters) . "\n";
}
echo sprintf("IGST found for %d of %d items%s.\n", $igstFound, count($allItems), $igstMap === [] ? ' (no --igst-csv given)' : '');
echo sprintf("%d warning(s).\n", count($warnings));
foreach (array_slice($warnings, 0, 20) as $w) {
    echo "  - {$w}\n";
}
if (count($warnings) > 20) {
    echo '  ... ' . (count($warnings) - 20) . " more in the report\n";
}

$report = [
    'source_label' => $sourceLabel,
    'source_url' => $sourceUrl,
    'source_date' => $sourceDate,
    'effective_from' => $effectiveFrom,
    'mode' => $apply ? 'apply' : 'dry_run',
    'items' => count($allItems),
    'rate_kinds' => $kinds,
    'coverage_by_chapter' => $coverage,
    'missing_chapters' => $missingChapters,
    'igst_found' => $igstFound,
    'files' => $perFile,
    'warnings' => $warnings,
];

// ---------------------------------------------------------------- write
if ($apply) {
    require_once __DIR__ . '/../config/database.php';
    $pdo = db(); // also applies pending migrations, including 0005

    $result = apply_tariff_items($pdo, $allItems, $igstMap, $perFile, $sourceLabel, $sourceUrl, $sourceDate, $effectiveFrom);
    $report['db'] = $result;
    echo sprintf("Database: %d new codes, %d rates changed, %d unchanged.\n", $result['inserted'], $result['changed'], $result['unchanged']);
} else {
    echo "Dry run: nothing written. Add --apply to write to the database in config/config.php.\n";
}

if (isset($opts['report'])) {
    file_put_contents((string) $opts['report'], json_encode($report, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
    echo "Report written to {$opts['report']}\n";
}

exit(0);

// ====================================================================

function pdf_to_layout_text(string $pdf): ?string
{
    $bin = trim((string) shell_exec('command -v pdftotext 2>/dev/null'));
    if ($bin === '') {
        return null;
    }
    $out = tempnam(sys_get_temp_dir(), 'tariff');
    exec(escapeshellarg($bin) . ' -layout -enc UTF-8 ' . escapeshellarg($pdf) . ' ' . escapeshellarg($out), $_, $code);
    $text = $code === 0 ? (string) file_get_contents($out) : null;
    @unlink($out);

    return $text;
}

/**
 * Upserts every item in one transaction. Per code:
 *  - new code: insert hs_codes + an active duty_rates row
 *  - same BCD text, pref text and IGST as the active row: leave it
 *  - anything different: close the active row (superseded, effective_to)
 *    and insert a new active row pointing at this import
 */
function apply_tariff_items(PDO $pdo, array $items, array $igstMap, array $perFile, string $label, ?string $url, string $sourceDate, string $effectiveFrom): array
{
    $counts = ['inserted' => 0, 'changed' => 0, 'unchanged' => 0];

    $pdo->beginTransaction();
    try {
        $importIds = [];
        $insImport = $pdo->prepare(
            'INSERT INTO tariff_imports (source_label, source_url, source_date, file_name, file_sha256, chapter, lines_parsed, warnings_json, status)
             VALUES (:label, :url, :date, :file, :sha, :chapter, :parsed, :warnings, \'applied\')'
        );
        foreach ($perFile as $f) {
            $insImport->execute([
                'label' => $label, 'url' => $url, 'date' => $sourceDate, 'file' => $f['file'], 'sha' => $f['sha256'],
                'chapter' => count($f['chapters']) === 1 ? $f['chapters'][0] : null,
                'parsed' => $f['items'], 'warnings' => json_encode($f['warnings'], JSON_UNESCAPED_UNICODE),
            ]);
            $importIds[$f['sha256']] = (int) $pdo->lastInsertId();
        }

        $findCode = $pdo->prepare('SELECT id FROM hs_codes WHERE code_normalized = :n AND CHAR_LENGTH(code_normalized) = 8 LIMIT 1');
        $insCode = $pdo->prepare(
            'INSERT INTO hs_codes (code, code_normalized, chapter, heading, description, unit, description_path, source, is_active)
             VALUES (:code, :n, :chapter, :heading, :desc, :unit, :path, \'cbic_tariff\', 1)'
        );
        $updCode = $pdo->prepare(
            'UPDATE hs_codes SET description = :desc, unit = :unit, description_path = :path, heading = :heading, source = \'cbic_tariff\', is_active = 1 WHERE id = :id'
        );
        $findRate = $pdo->prepare(
            'SELECT id, bcd_rate_text, bcd_pref_rate_text, igst_rate, igst_verified FROM duty_rates
             WHERE hs_code_id = :id AND status = \'active\' ORDER BY effective_from DESC, id DESC LIMIT 1'
        );
        $closeRate = $pdo->prepare(
            'UPDATE duty_rates SET status = \'superseded\', effective_to = :to WHERE hs_code_id = :id AND status = \'active\''
        );
        $insRate = $pdo->prepare(
            'INSERT INTO duty_rates (hs_code_id, tariff_import_id, bcd_rate, bcd_rate_text, bcd_rate_kind, bcd_pref_rate_text,
                                     sws_rate, igst_rate, igst_verified, aidc_rate, status, effective_from)
             VALUES (:id, :import, :bcd, :bcd_text, :kind, :pref, 10.000, :igst, :igst_ok, 0.000, \'active\', :from)'
        );

        foreach ($items as $item) {
            $findCode->execute(['n' => $item['code_normalized']]);
            $codeId = $findCode->fetchColumn();
            $params = [
                'desc' => mb_substr($item['description'], 0, 1000), 'unit' => $item['unit'],
                'path' => mb_substr($item['description_path'], 0, 1500), 'heading' => $item['heading'],
            ];
            if ($codeId === false) {
                $insCode->execute($params + ['code' => $item['code'], 'n' => $item['code_normalized'], 'chapter' => $item['chapter']]);
                $codeId = (int) $pdo->lastInsertId();
            } else {
                $codeId = (int) $codeId;
                $updCode->execute($params + ['id' => $codeId]);
            }

            $igst = igst_for_code($item['code_normalized'], $igstMap);
            $findRate->execute(['id' => $codeId]);
            $active = $findRate->fetch();

            if ($active !== false) {
                $sameBcd = (string) $active['bcd_rate_text'] === $item['rate']['text'];
                $samePref = (string) ($active['bcd_pref_rate_text'] ?? '') === (string) ($item['preferential_text'] ?? '');
                // Without an IGST file, keep whatever IGST the row has.
                $sameIgst = $igst === null || ((int) $active['igst_verified'] === 1 && (float) $active['igst_rate'] === $igst['rate']);
                if ($sameBcd && $samePref && $sameIgst) {
                    $counts['unchanged']++;
                    continue;
                }
                $closeRate->execute(['id' => $codeId, 'to' => $effectiveFrom]);
                $counts['changed']++;
            } else {
                $counts['inserted']++;
            }

            $insRate->execute([
                'id' => $codeId,
                'import' => $importIds[$item['_sha']] ?? null,
                // A purely specific rate ("Rs. 1500 per kg") has no percentage;
                // 0 here plus bcd_rate_kind = specific tells the calculator so.
                'bcd' => $item['rate']['ad_valorem'] ?? 0,
                'bcd_text' => mb_substr($item['rate']['text'], 0, 200),
                'kind' => $item['rate']['kind'],
                'pref' => $item['preferential_text'] !== null ? mb_substr($item['preferential_text'], 0, 200) : null,
                'igst' => $igst !== null ? $igst['rate'] : ($active !== false && $active['igst_rate'] !== null ? $active['igst_rate'] : null),
                'igst_ok' => $igst !== null ? 1 : ($active !== false ? (int) $active['igst_verified'] : 0),
                'from' => $effectiveFrom,
            ]);
        }

        $pdo->prepare(
            'UPDATE tariff_imports SET lines_inserted = :i, lines_changed = :c, lines_unchanged = :u WHERE id IN (' .
            implode(',', array_map('intval', $importIds ?: [0])) . ')'
        )->execute(['i' => $counts['inserted'], 'c' => $counts['changed'], 'u' => $counts['unchanged']]);

        $pdo->commit();
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        fwrite(STDERR, 'Import failed, nothing was written: ' . $e->getMessage() . "\n");
        exit(1);
    }

    return $counts;
}
