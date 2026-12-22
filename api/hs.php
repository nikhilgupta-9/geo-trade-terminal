<?php

declare(strict_types=1);

/**
 * GET /api/hs.php?q=8517          code prefix (dots/spaces allowed)
 * GET /api/hs.php?q=smartphone    words in the description
 * GET /api/hs.php?chapter=85      browse a chapter
 * GET /api/hs.php?code=8517.13.00 one exact tariff item
 */

require_once __DIR__ . '/bootstrap.php';

if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    json_error('Use GET.', 405, 'METHOD_NOT_ALLOWED');
}

$pdo = api_db();

if (isset($_GET['code'])) {
    $item = tariff_find($pdo, (string) $_GET['code']);
    if ($item === null) {
        json_error('This HS code is not in the tariff data yet. You can still enter its rates by hand.', 404, 'HS_NOT_FOUND');
    }
    header('Cache-Control: public, max-age=3600');
    json_response(['status' => 'ok', 'data' => $item]);
}

$q = mb_substr(trim((string) ($_GET['q'] ?? '')), 0, 80);
$chapter = isset($_GET['chapter']) && ctype_digit((string) $_GET['chapter']) ? (int) $_GET['chapter'] : null;
if ($chapter !== null && ($chapter < 1 || $chapter > 98)) {
    json_error('Chapter must be 1 to 98.', 422, 'VALIDATION_ERROR');
}
if ($q === '' && $chapter === null) {
    json_error('Give q (code or words) or chapter.', 422, 'VALIDATION_ERROR');
}

$limit = isset($_GET['limit']) && ctype_digit((string) $_GET['limit']) ? (int) $_GET['limit'] : 25;
$results = tariff_search($pdo, $q, $chapter, $limit);

header('Cache-Control: public, max-age=600');
json_response(['status' => 'ok', 'count' => count($results), 'data' => $results]);
