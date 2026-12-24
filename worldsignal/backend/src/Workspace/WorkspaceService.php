<?php

declare(strict_types=1);

namespace WorldSignal\Workspace;

use WorldSignal\Auth\UserRepository;
use WorldSignal\Errors\ConflictException;
use WorldSignal\Errors\ForbiddenException;
use WorldSignal\Errors\NotFoundException;
use WorldSignal\Security\AuditLogger;

/**
 * Member management inside the caller's company. Rules:
 *  - only owners and admins manage members (enforced by route middleware AND here);
 *  - only owners can grant, change or remove the owner role;
 *  - a company always keeps at least one owner;
 *  - a membership id from another company is "not found", never "forbidden",
 *    so ids of other companies' data cannot be probed.
 */
final class WorkspaceService
{
    public function __construct(
        private readonly MembershipRepository $memberships,
        private readonly UserRepository $users,
        private readonly AuditLogger $audit,
    ) {
    }

    /** @return array<string, mixed> the new membership */
    public function addMember(CompanyContext $ctx, string $email, Role $role, string $ip): array
    {
        $this->requireManager($ctx);
        if ($role === Role::Owner && $ctx->role !== Role::Owner) {
            throw new ForbiddenException('Only an owner can add another owner.');
        }

        $user = $this->users->findByEmail($email);
        if ($user === null || ! $user->isActive()) {
            // Adding is limited to people who already have an account (invitations come later).
            throw new NotFoundException('No active WorldSignal account uses this email. Ask the person to sign up first.');
        }
        if ($this->memberships->userIsMember($ctx, $user->id)) {
            throw new ConflictException('This person is already a member of this company.', 'ALREADY_MEMBER');
        }

        $id = $this->memberships->add($ctx->companyId, $user->id, $role, $ctx->userId);
        $this->audit->record('member.added', $ctx->userId, $ctx->companyId, $ip, 'company_user', $id, ['role' => $role->value]);

        return ['id' => $id, 'user_id' => $user->id, 'name' => $user->name, 'email' => $user->email, 'role' => $role->value];
    }

    public function changeRole(CompanyContext $ctx, int $membershipId, Role $newRole, string $ip): void
    {
        $this->requireManager($ctx);
        $target = $this->memberships->findInCompany($ctx, $membershipId) ?? throw new NotFoundException('Member not found.');

        if (($target['role'] === Role::Owner || $newRole === Role::Owner) && $ctx->role !== Role::Owner) {
            throw new ForbiddenException('Only an owner can change owner roles.');
        }
        if ($target['role'] === Role::Owner && $newRole !== Role::Owner && $this->memberships->countOwners($ctx) <= 1) {
            throw new ConflictException('A company needs at least one owner. Make someone else an owner first.', 'LAST_OWNER');
        }

        $this->memberships->changeRole($ctx, $membershipId, $newRole);
        $this->audit->record('member.role_changed', $ctx->userId, $ctx->companyId, $ip, 'company_user', $membershipId, [
            'from' => $target['role']->value, 'to' => $newRole->value,
        ]);
    }

    public function removeMember(CompanyContext $ctx, int $membershipId, string $ip): void
    {
        $this->requireManager($ctx);
        $target = $this->memberships->findInCompany($ctx, $membershipId) ?? throw new NotFoundException('Member not found.');

        if ($target['role'] === Role::Owner && $ctx->role !== Role::Owner) {
            throw new ForbiddenException('Only an owner can remove an owner.');
        }
        if ($target['role'] === Role::Owner && $this->memberships->countOwners($ctx) <= 1) {
            throw new ConflictException('A company needs at least one owner. Make someone else an owner first.', 'LAST_OWNER');
        }

        $this->memberships->remove($ctx, $membershipId);
        $this->audit->record('member.removed', $ctx->userId, $ctx->companyId, $ip, 'company_user', $membershipId, ['user_id' => $target['user_id']]);
    }

    private function requireManager(CompanyContext $ctx): void
    {
        if (! $ctx->role->atLeast(Role::Admin)) {
            throw new ForbiddenException();
        }
    }
}
