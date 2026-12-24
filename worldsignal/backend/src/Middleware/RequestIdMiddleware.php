<?php

declare(strict_types=1);

namespace WorldSignal\Middleware;

use WorldSignal\Http\JsonResponse;
use WorldSignal\Http\Request;

/**
 * Gives every request an id (accepting a well-formed incoming X-Request-Id from a
 * proxy), so a user-visible error can be matched to the log line.
 */
final class RequestIdMiddleware implements Middleware
{
    public function process(Request $request, callable $next): JsonResponse
    {
        $incoming = $request->header('x-request-id');
        $id = ($incoming !== null && preg_match('/^[A-Za-z0-9._-]{8,64}$/', $incoming)) ? $incoming : self::generate();

        $response = $next($request->withAttribute('request_id', $id));

        return $response->withMeta('request_id', $id)->withHeader('X-Request-Id', $id);
    }

    public static function generate(): string
    {
        // 16 random bytes, hex: unique enough, no extension needed.
        return bin2hex(random_bytes(16));
    }
}
