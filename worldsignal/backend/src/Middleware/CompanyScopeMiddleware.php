<?php

declare(strict_types=1);

namespace WorldSignal\Middleware;

use WorldSignal\Auth\AuthContext;
use WorldSignal\Errors\ForbiddenException;
use WorldSignal\Errors\UnauthenticatedException;
use WorldSignal\Http\JsonResponse;
use WorldSignal\Http\Request;
use WorldSignal\Workspace\CompanyContext;
use WorldSignal\Workspace\MembershipRepository;

/**
 * Resolves the active company from the SESSION (never from request input) and
 * re-checks on every request that the user is still a member and the company is
 * active. Removing someone from a company therefore takes effect immediately.
 */
final class CompanyScopeMiddleware implements Middleware
{
    public function __construct(private readonly MembershipRepository $memberships)
    {
    }

    public function process(Request $request, callable $next): JsonResponse
    {
        $auth = $request->attribute(AuthContext::ATTRIBUTE);
        if (! $auth instanceof AuthContext) {
            throw new UnauthenticatedException();
        }

        $companyId = $auth->session->activeCompanyId;
        if ($companyId === null) {
            throw new ForbiddenException('Choose a company workspace first.', 'NO_ACTIVE_COMPANY');
        }

        $membership = $this->memberships->membershipFor($auth->user->id, $companyId);
        if ($membership === null) {
            throw new ForbiddenException('You are no longer a member of this company.', 'NOT_A_MEMBER');
        }
        if ($membership['company_status'] !== 'active') {
            throw new ForbiddenException('This company workspace is suspended.', 'COMPANY_SUSPENDED');
        }

        return $next($request->withAttribute(CompanyContext::ATTRIBUTE, new CompanyContext($companyId, $auth->user->id, $membership['role'])));
    }
}
