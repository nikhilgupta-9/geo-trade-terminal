<?php

declare(strict_types=1);

namespace WorldSignal\Middleware;

use WorldSignal\Errors\UnsupportedMediaTypeException;
use WorldSignal\Http\JsonResponse;
use WorldSignal\Http\Request;

/**
 * Write requests with a body must be JSON. The body is parsed up front so a
 * malformed body fails with 400 before any controller code runs.
 */
final class JsonBodyMiddleware implements Middleware
{
    private const WRITE_METHODS = ['POST', 'PUT', 'PATCH', 'DELETE'];

    public function __construct(private readonly int $maxBytes = 1_048_576)
    {
    }

    public function process(Request $request, callable $next): JsonResponse
    {
        if (in_array($request->method(), self::WRITE_METHODS, true) && trim($request->body()) !== '') {
            if (! $request->isJson()) {
                throw new UnsupportedMediaTypeException();
            }
            if (strlen($request->body()) > $this->maxBytes) {
                return JsonResponse::error(413, 'PAYLOAD_TOO_LARGE', 'The request body is too large.');
            }
            $request->json();
        }

        return $next($request);
    }
}
