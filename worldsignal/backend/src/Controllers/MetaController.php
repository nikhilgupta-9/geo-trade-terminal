<?php

declare(strict_types=1);

namespace WorldSignal\Controllers;

use DateTimeImmutable;
use DateTimeZone;
use WorldSignal\Config\Config;
use WorldSignal\Http\JsonResponse;
use WorldSignal\Http\Request;

/** GET /api/v1/meta: what this API is, for the frontend's status bar and smoke tests. */
final class MetaController
{
    public function __construct(private readonly Config $config)
    {
    }

    public function show(Request $request): JsonResponse
    {
        return JsonResponse::success([
            'name' => $this->config->appName,
            'version' => $this->config->appVersion,
            'api_version' => 'v1',
            'environment' => $this->config->appEnv,
            'server_time' => (new DateTimeImmutable('now', new DateTimeZone('UTC')))->format(DATE_ATOM),
        ]);
    }
}
