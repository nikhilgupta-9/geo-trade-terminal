<?php

declare(strict_types=1);

namespace WorldSignal\Middleware;

use WorldSignal\Errors\ForbiddenException;
use WorldSignal\Http\JsonResponse;
use WorldSignal\Http\Request;
use WorldSignal\Workspace\CompanyContext;
use WorldSignal\Workspace\Role;

/** 403 unless the caller's role in the active company is at least $minimum. Runs after CompanyScopeMiddleware. */
final class RequireRoleMiddleware implements Middleware
{
    public function __construct(private readonly Role $minimum)
    {
    }

    public static function atLeast(Role $role): self
    {
        return new self($role);
    }

    public function process(Request $request, callable $next): JsonResponse
    {
        $ctx = $request->attribute(CompanyContext::ATTRIBUTE);
        if (! $ctx instanceof CompanyContext || ! $ctx->role->atLeast($this->minimum)) {
            throw new ForbiddenException();
        }

        return $next($request);
    }
}
