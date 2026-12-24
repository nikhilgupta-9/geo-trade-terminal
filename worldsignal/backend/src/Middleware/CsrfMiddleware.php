<?php

declare(strict_types=1);

namespace WorldSignal\Middleware;

use WorldSignal\Auth\AuthContext;
use WorldSignal\Errors\CsrfMismatchException;
use WorldSignal\Http\JsonResponse;
use WorldSignal\Http\Request;

/**
 * For signed-in, state-changing requests: the X-CSRF-Token header must equal the
 * session's token. Runs after RequireAuthMiddleware. Safe methods pass.
 */
final class CsrfMiddleware implements Middleware
{
    public const HEADER = 'x-csrf-token';

    private const SAFE = ['GET', 'HEAD', 'OPTIONS'];

    public function process(Request $request, callable $next): JsonResponse
    {
        if (! in_array($request->method(), self::SAFE, true)) {
            $auth = $request->attribute(AuthContext::ATTRIBUTE);
            $sent = $request->header(self::HEADER) ?? '';
            if (! $auth instanceof AuthContext || $sent === '' || ! hash_equals($auth->session->csrfToken, $sent)) {
                throw new CsrfMismatchException();
            }
        }

        return $next($request);
    }
}
