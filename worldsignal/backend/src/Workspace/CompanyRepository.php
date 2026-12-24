<?php

declare(strict_types=1);

namespace WorldSignal\Workspace;

use WorldSignal\Database\Database;

final class CompanyRepository
{
    public function __construct(private readonly Database $db)
    {
    }

    public function create(string $name, string $slug, int $createdBy): int
    {
        $this->db->run(
            'INSERT INTO companies (name, slug, created_by) VALUES (:name, :slug, :by)',
            ['name' => $name, 'slug' => $slug, 'by' => $createdBy],
        );

        return (int) $this->db->pdo()->lastInsertId();
    }

    /** The company of the current context. There is no unscoped "find any company" for request code. */
    public function current(CompanyContext $ctx): ?Company
    {
        $row = $this->db->run('SELECT id, name, slug, status, created_at FROM companies WHERE id = :id', ['id' => $ctx->companyId])->fetch();

        return $row ? Company::fromRow($row) : null;
    }

    public function rename(CompanyContext $ctx, string $name): void
    {
        $this->db->run('UPDATE companies SET name = :name WHERE id = :id', ['name' => $name, 'id' => $ctx->companyId]);
    }

    public function slugExists(string $slug): bool
    {
        return (bool) $this->db->run('SELECT 1 FROM companies WHERE slug = :s', ['s' => $slug])->fetchColumn();
    }

    /** Platform use only (seeders, tests, admin tools). */
    public function idBySlug(string $slug): ?int
    {
        $id = $this->db->run('SELECT id FROM companies WHERE slug = :s', ['s' => $slug])->fetchColumn();

        return $id === false ? null : (int) $id;
    }

    /** Platform use only (seeders, tests, admin tools). */
    public function setStatus(int $companyId, string $status): void
    {
        $this->db->run('UPDATE companies SET status = :s WHERE id = :id', ['s' => $status, 'id' => $companyId]);
    }
}
