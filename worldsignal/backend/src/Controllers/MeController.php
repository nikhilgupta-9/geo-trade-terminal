<?php

declare(strict_types=1);

namespace WorldSignal\Controllers;

use WorldSignal\Auth\AuthContext;
use WorldSignal\Auth\SessionRepository;
use WorldSignal\Errors\ForbiddenException;
use WorldSignal\Errors\NotFoundException;
use WorldSignal\Http\JsonResponse;
use WorldSignal\Http\Request;
use WorldSignal\Security\AuditLogger;
use WorldSignal\Validation\Validator;
use WorldSignal\Workspace\MembershipRepository;

final class MeController
{
    public function __construct(
        private readonly MembershipRepository $memberships,
        private readonly SessionRepository $sessions,
        private readonly AuditLogger $audit,
    ) {
    }

    /** POST /api/v1/me/active-company {company_id} — switch workspace (must be a member). */
    public function switchCompany(Request $request): JsonResponse
    {
        $auth = $request->attribute(AuthContext::ATTRIBUTE);
        \assert($auth instanceof AuthContext);

        $v = new Validator($request->json());
        $companyId = $v->positiveInt('company_id');
        $v->rejectUnknown(['company_id']);
        $v->validate();

        $membership = $this->memberships->membershipFor($auth->user->id, (int) $companyId);
        if ($membership === null) {
            // Same answer whether the company exists or not.
            throw new NotFoundException('Company not found.');
        }
        if ($membership['company_status'] !== 'active') {
            throw new ForbiddenException('This company workspace is suspended.', 'COMPANY_SUSPENDED');
        }

        $this->sessions->setActiveCompany($auth->session->id, (int) $companyId);
        $this->audit->record('company.switched', $auth->user->id, (int) $companyId, $request->clientIp());

        return JsonResponse::success(['active_company_id' => (int) $companyId, 'role' => $membership['role']->value]);
    }
}
