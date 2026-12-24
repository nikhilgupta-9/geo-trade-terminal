<?php

declare(strict_types=1);

namespace WorldSignal\Middleware;

use WorldSignal\Http\JsonResponse;
use WorldSignal\Http\Request;
use WorldSignal\Logging\Logger;

/** One info line per request: method, path, status, duration. No bodies, no query values. */
final class AccessLogMiddleware implements Middleware
{
    public function __construct(private readonly Logger $logger)
    {
    }

    public function process(Request $request, callable $next): JsonResponse
    {
        $start = hrtime(true);
        $response = $next($request);
        $this->logger->info('request', [
            'request_id' => $request->requestId(),
            'method' => $request->method(),
            'path' => $request->path(),
            'status' => $response->status(),
            'ms' => round((hrtime(true) - $start) / 1_000_000, 1),
        ]);

        return $response;
    }
}
