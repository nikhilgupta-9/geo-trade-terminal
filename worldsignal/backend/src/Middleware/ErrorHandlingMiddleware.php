<?php

declare(strict_types=1);

namespace WorldSignal\Middleware;

use Throwable;
use WorldSignal\Errors\ErrorHandler;
use WorldSignal\Http\JsonResponse;
use WorldSignal\Http\Request;

final class ErrorHandlingMiddleware implements Middleware
{
    public function __construct(private readonly ErrorHandler $handler)
    {
    }

    public function process(Request $request, callable $next): JsonResponse
    {
        try {
            return $next($request);
        } catch (Throwable $e) {
            return $this->handler->toResponse($e, $request->requestId());
        }
    }
}
