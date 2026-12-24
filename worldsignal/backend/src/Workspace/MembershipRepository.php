<?php

declare(strict_types=1);

namespace WorldSignal\Workspace;

use WorldSignal\Database\Database;

/**
 * company_users. Methods that serve requests are scoped by CompanyContext;
 * the two lookups used to BUILD a context (membershipFor, companiesForUser)
 * take the signed-in user's id from the session.
 */
final class MembershipRepository
{
    public function __construct(private readonly Database $db)
    {
    }

    public function add(int $companyId, int $userId, Role $role, ?int $addedBy): int
    {
        $this->db->run(
            'INSERT INTO company_users (company_id, user_id, role, added_by) VALUES (:c, :u, :r, :by)',
            ['c' => $companyId, 'u' => $userId, 'r' => $role->value, 'by' => $addedBy],
        );

        return (int) $this->db->pdo()->lastInsertId();
    }

    /** @return array{role: Role, company_status: string}|null the user's membership in a company */
    public function membershipFor(int $userId, int $companyId): ?array
    {
        $row = $this->db->run(
            'SELECT cu.role, c.status FROM company_users cu JOIN companies c ON c.id = cu.company_id
             WHERE cu.user_id = :u AND cu.company_id = :c',
            ['u' => $userId, 'c' => $companyId],
        )->fetch();

        return $row ? ['role' => Role::from($row['role']), 'company_status' => (string) $row['status']] : null;
    }

    /** @return list<array{company_id: int, name: string, slug: string, status: string, role: string}> */
    public function companiesForUser(int $userId): array
    {
        $rows = $this->db->run(
            'SELECT c.id AS company_id, c.name, c.slug, c.status, cu.role
             FROM company_users cu JOIN companies c ON c.id = cu.company_id
             WHERE cu.user_id = :u ORDER BY c.name, c.id',
            ['u' => $userId],
        )->fetchAll();

        return array_map(static fn (array $r): array => [
            'company_id' => (int) $r['company_id'], 'name' => (string) $r['name'], 'slug' => (string) $r['slug'],
            'status' => (string) $r['status'], 'role' => (string) $r['role'],
        ], $rows);
    }

    /** @return list<array<string, mixed>> */
    public function members(CompanyContext $ctx): array
    {
        $rows = $this->db->run(
            'SELECT cu.id, cu.user_id, u.name, u.email, cu.role, cu.created_at
             FROM company_users cu JOIN users u ON u.id = cu.user_id
             WHERE cu.company_id = :c ORDER BY cu.id',
            ['c' => $ctx->companyId],
        )->fetchAll();

        return array_map(static fn (array $r): array => [
            'id' => (int) $r['id'], 'user_id' => (int) $r['user_id'], 'name' => (string) $r['name'],
            'email' => (string) $r['email'], 'role' => (string) $r['role'], 'joined_at' => (string) $r['created_at'],
        ], $rows);
    }

    /** @return array{id: int, user_id: int, role: Role}|null a membership row, only if it belongs to the context's company */
    public function findInCompany(CompanyContext $ctx, int $membershipId): ?array
    {
        $row = $this->db->run(
            'SELECT id, user_id, role FROM company_users WHERE id = :id AND company_id = :c',
            ['id' => $membershipId, 'c' => $ctx->companyId],
        )->fetch();

        return $row ? ['id' => (int) $row['id'], 'user_id' => (int) $row['user_id'], 'role' => Role::from($row['role'])] : null;
    }

    public function userIsMember(CompanyContext $ctx, int $userId): bool
    {
        return (bool) $this->db->run(
            'SELECT 1 FROM company_users WHERE company_id = :c AND user_id = :u',
            ['c' => $ctx->companyId, 'u' => $userId],
        )->fetchColumn();
    }

    public function countOwners(CompanyContext $ctx): int
    {
        return (int) $this->db->run(
            "SELECT COUNT(*) FROM company_users WHERE company_id = :c AND role = 'owner'",
            ['c' => $ctx->companyId],
        )->fetchColumn();
    }

    public function changeRole(CompanyContext $ctx, int $membershipId, Role $role): void
    {
        $this->db->run(
            'UPDATE company_users SET role = :r WHERE id = :id AND company_id = :c',
            ['r' => $role->value, 'id' => $membershipId, 'c' => $ctx->companyId],
        );
    }

    public function remove(CompanyContext $ctx, int $membershipId): void
    {
        $this->db->run('DELETE FROM company_users WHERE id = :id AND company_id = :c', ['id' => $membershipId, 'c' => $ctx->companyId]);
    }
}
