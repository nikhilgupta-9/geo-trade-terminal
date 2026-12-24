<?php

declare(strict_types=1);

namespace WorldSignal\Controllers;

use WorldSignal\Errors\NotFoundException;
use WorldSignal\Http\JsonResponse;
use WorldSignal\Http\Request;
use WorldSignal\Security\AuditLogger;
use WorldSignal\Validation\Validator;
use WorldSignal\Workspace\CompanyContext;
use WorldSignal\Workspace\CompanyRepository;
use WorldSignal\Workspace\MembershipRepository;
use WorldSignal\Workspace\Role;
use WorldSignal\Workspace\WorkspaceService;

/** The caller's ACTIVE company only. No endpoint takes a company id from the URL or body. */
final class CompanyController
{
    public function __construct(
        private readonly CompanyRepository $companies,
        private readonly MembershipRepository $memberships,
        private readonly WorkspaceService $workspace,
        private readonly AuditLogger $audit,
    ) {
    }

    /** GET /api/v1/company */
    public function show(Request $request): JsonResponse
    {
        $ctx = self::ctx($request);
        $company = $this->companies->current($ctx) ?? throw new NotFoundException('Company not found.');

        return JsonResponse::success($company->toArray() + ['your_role' => $ctx->role->value]);
    }

    /** PATCH /api/v1/company {name} — owner or admin */
    public function update(Request $request): JsonResponse
    {
        $ctx = self::ctx($request);
        $v = new Validator($request->json());
        $name = $v->string('name', 2, 160);
        $v->rejectUnknown(['name']);
        $v->validate();

        $this->companies->rename($ctx, (string) $name);
        $this->audit->record('company.renamed', $ctx->userId, $ctx->companyId, $request->clientIp());

        return $this->show($request);
    }

    /** GET /api/v1/company/members */
    public function members(Request $request): JsonResponse
    {
        return JsonResponse::success($this->memberships->members(self::ctx($request)));
    }

    /** POST /api/v1/company/members {email, role} — owner or admin */
    public function addMember(Request $request): JsonResponse
    {
        $v = new Validator($request->json());
        $email = $v->email('email');
        $role = $v->enum('role', Role::values());
        $v->rejectUnknown(['email', 'role']);
        $v->validate();

        return JsonResponse::success($this->workspace->addMember(self::ctx($request), (string) $email, Role::from((string) $role), $request->clientIp()), [], 201);
    }

    /** PATCH /api/v1/company/members/{id} {role} — owner or admin */
    public function updateMember(Request $request): JsonResponse
    {
        $v = new Validator($request->json());
        $role = $v->enum('role', Role::values());
        $v->rejectUnknown(['role']);
        $v->validate();

        $this->workspace->changeRole(self::ctx($request), (int) $request->routeParam('id'), Role::from((string) $role), $request->clientIp());

        return $this->members($request);
    }

    /** DELETE /api/v1/company/members/{id} — owner or admin */
    public function removeMember(Request $request): JsonResponse
    {
        $this->workspace->removeMember(self::ctx($request), (int) $request->routeParam('id'), $request->clientIp());

        return JsonResponse::success(['removed' => true]);
    }

    private static function ctx(Request $request): CompanyContext
    {
        $ctx = $request->attribute(CompanyContext::ATTRIBUTE);
        \assert($ctx instanceof CompanyContext);

        return $ctx;
    }
}
