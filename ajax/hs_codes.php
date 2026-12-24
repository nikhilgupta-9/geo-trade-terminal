<?php

declare(strict_types=1);

// Autocomplete for the [F5] calculator tab of the terminal. Kept for the
// current index.php; new code should use api/hs.php, which this now shares
// its search with (all chapters, code prefix or description words).

require_once __DIR__ . '/../includes/helpers.php';
require_once __DIR__ . '/../includes/tariff_repository.php';

try {
    require_once __DIR__ . '/../config/database.php';
    $pdo = db();

    $q = mb_substr(trim((string) ($_GET['q'] ?? '')), 0, 80);
    $rows = $q === '' ? [] : tariff_search($pdo, $q, null, 20);

    // Same field names the old front-end reads. IGST falls back to 18
    // only for display in that form, where the user can change it.
    $results = array_map(static fn (array $r) => [
        'code' => $r['code'],
        'chapter' => $r['chapter'],
        'description' => $r['description_path'],
        'bcd_rate' => $r['rates']['bcd'] ?? 10.0,
        'sws_rate' => $r['rates']['sws'] ?? 10.0,
        'igst_rate' => $r['rates']['igst'] ?? 18.0,
        'igst_verified' => $r['rates']['igst_verified'] ?? false,
        'aidc_rate' => $r['rates']['aidc'] ?? 0.0,
    ], $rows);

    json_response([
        'status' => 'ok',
        'count' => count($results),
        'data' => $results,
    ]);
} catch (Throwable $e) {
    error_log('hs_codes: ' . $e->getMessage());
    json_error('HS Code search failed.', 500, 'SEARCH_FAILED');
}
