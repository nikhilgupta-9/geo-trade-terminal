<?php

declare(strict_types=1);

// Shared start of every api/*.php endpoint: JSON helpers, the DB, and
// cache headers. Public, read-only endpoints: no login, no cookies.

require_once __DIR__ . '/../includes/helpers.php';
require_once __DIR__ . '/../includes/tariff_repository.php';

header('X-Content-Type-Options: nosniff');

function api_db(): PDO
{
    try {
        require_once __DIR__ . '/../config/database.php';

        return db();
    } catch (Throwable $e) {
        error_log('api: ' . $e->getMessage());
        json_error('The tariff database is not reachable right now.', 503, 'DB_UNAVAILABLE');
    }
}
