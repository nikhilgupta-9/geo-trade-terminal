<?php

declare(strict_types=1);

namespace WorldSignal\Middleware;

use WorldSignal\Auth\AuthContext;
use WorldSignal\Auth\SessionManager;
use WorldSignal\Errors\UnauthenticatedException;
use WorldSignal\Http\JsonResponse;
use WorldSignal\Http\Request;

/** 401 unless the request carries a live session of an active user. */
final class RequireAuthMiddleware implements Middleware
{
    public function __construct(private readonly SessionManager $sessions)
    {
    }

    public function process(Request $request, callable $next): JsonResponse
    {
        $auth = $this->sessions->resolve($request) ?? throw new UnauthenticatedException();

        return $next($request->withAttribute(AuthContext::ATTRIBUTE, $auth));
    }
}
