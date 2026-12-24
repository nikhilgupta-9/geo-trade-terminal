<?php

declare(strict_types=1);

namespace WorldSignal\Auth;

use WorldSignal\Database\Database;
use WorldSignal\Support\Clock;

final class UserRepository
{
    private const COLUMNS = 'id, email, name, password_hash, status, is_platform_admin, last_login_at, created_at';

    public function __construct(private readonly Database $db)
    {
    }

    public function findByEmail(string $email): ?User
    {
        $row = $this->db->run('SELECT ' . self::COLUMNS . ' FROM users WHERE email = :email', ['email' => mb_strtolower(trim($email))])->fetch();

        return $row ? User::fromRow($row) : null;
    }

    public function findById(int $id): ?User
    {
        $row = $this->db->run('SELECT ' . self::COLUMNS . ' FROM users WHERE id = :id', ['id' => $id])->fetch();

        return $row ? User::fromRow($row) : null;
    }

    public function emailExists(string $email): bool
    {
        return (bool) $this->db->run('SELECT 1 FROM users WHERE email = :email', ['email' => mb_strtolower(trim($email))])->fetchColumn();
    }

    public function create(string $email, string $name, string $passwordHash): int
    {
        $this->db->run(
            'INSERT INTO users (email, name, password_hash) VALUES (:email, :name, :hash)',
            ['email' => mb_strtolower(trim($email)), 'name' => $name, 'hash' => $passwordHash],
        );

        return (int) $this->db->pdo()->lastInsertId();
    }

    public function updatePasswordHash(int $id, string $hash): void
    {
        $this->db->run('UPDATE users SET password_hash = :hash WHERE id = :id', ['hash' => $hash, 'id' => $id]);
    }

    public function markLogin(int $id, Clock $clock): void
    {
        $this->db->run('UPDATE users SET last_login_at = :t WHERE id = :id', ['t' => Clock::toDb($clock->now()), 'id' => $id]);
    }

    public function setStatus(int $id, string $status): void
    {
        $this->db->run('UPDATE users SET status = :s WHERE id = :id', ['s' => $status, 'id' => $id]);
    }
}
