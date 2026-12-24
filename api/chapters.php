<?php

declare(strict_types=1);

/** GET /api/chapters.php: the 98 chapters and how many items each has loaded. */

require_once __DIR__ . '/bootstrap.php';

$chapters = tariff_chapters(api_db());
$loaded = count(array_filter($chapters, static fn ($c) => $c['items_loaded'] > 0));

header('Cache-Control: public, max-age=3600');
json_response(['status' => 'ok', 'chapters_with_data' => $loaded, 'data' => $chapters]);
