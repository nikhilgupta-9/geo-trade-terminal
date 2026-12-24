<?php

declare(strict_types=1);

namespace WorldSignal\Middleware;

use WorldSignal\Http\JsonResponse;
use WorldSignal\Http\Request;

interface Middleware
{
    /** @param callable(Request): JsonResponse $next */
    public function process(Request $request, callable $next): JsonResponse;
}
