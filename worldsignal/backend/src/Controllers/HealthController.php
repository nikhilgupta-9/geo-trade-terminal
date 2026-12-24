<?php

declare(strict_types=1);

namespace WorldSignal\Controllers;

use DateTimeImmutable;
use DateTimeZone;
use WorldSignal\Config\Config;
use WorldSignal\Database\Database;
use WorldSignal\Http\JsonResponse;
use WorldSignal\Http\Request;

/**
 * GET /api/v1/health
 *
 * Public, so it says only "ok" or "unavailable" per check: no versions,
 * host names, table names or error text.
 */
final class HealthController
{
    public function __construct(
        private readonly Config $config,
        private readonly Database $database,
    ) {
    }

    public function show(Request $request): JsonResponse
    {
        if ($this->config->databaseConfigured()) {
            $database = $this->database->ping() ? 'ok' : 'unavailable';
        } else {
            $database = 'not_configured';
        }

        // On a developer machine the API may run without a database; elsewhere it must have one.
        $databaseRequired = ! in_array($this->config->appEnv, ['local', 'testing'], true);
        $healthy = $database === 'ok' || ($database === 'not_configured' && ! $databaseRequired);

        $checks = ['database' => $database];
        $time = (new DateTimeImmutable('now', new DateTimeZone('UTC')))->format(DATE_ATOM);

        if (! $healthy) {
            return JsonResponse::error(503, 'SERVICE_DEGRADED', 'Some parts of the service are not available.', ['checks' => $checks])
                ->withHeader('Retry-After', '30');
        }

        return JsonResponse::success(['status' => 'ok', 'checks' => $checks, 'time' => $time]);
    }
}
