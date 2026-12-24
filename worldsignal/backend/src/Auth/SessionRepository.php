<?php

declare(strict_types=1);

namespace WorldSignal\Auth;

use DateTimeImmutable;
use WorldSignal\Database\Database;
use WorldSignal\Support\Clock;

final class SessionRepository
{
    public function __construct(private readonly Database $db)
    {
    }

    public function create(string $tokenHash, int $userId, ?int $companyId, string $csrf, string $ip, string $userAgent, DateTimeImmutable $now, DateTimeImmutable $expires): int
    {
        $this->db->run(
            'INSERT INTO user_sessions (token_hash, user_id, active_company_id, csrf_token, ip_address, user_agent, created_at, last_seen_at, expires_at)
             VALUES (:hash, :user, :company, :csrf, :ip, :ua, :now, :now2, :expires)',
            [
                'hash' => $tokenHash, 'user' => $userId, 'company' => $companyId, 'csrf' => $csrf,
                'ip' => $ip !== '' ? substr($ip, 0, 45) : null, 'ua' => $userAgent !== '' ? $userAgent : null,
                'now' => Clock::toDb($now), 'now2' => Clock::toDb($now), 'expires' => Clock::toDb($expires),
            ],
        );

        return (int) $this->db->pdo()->lastInsertId();
    }

    /** Active (not revoked) session for a token hash, or null. Expiry is checked by the caller. */
    public function findActiveByHash(string $tokenHash): ?Session
    {
        $row = $this->db->run(
            'SELECT id, user_id, active_company_id, csrf_token, last_seen_at, expires_at
             FROM user_sessions WHERE token_hash = :hash AND revoked_at IS NULL',
            ['hash' => $tokenHash],
        )->fetch();

        return $row ? Session::fromRow($row) : null;
    }

    public function touch(int $id, DateTimeImmutable $now): void
    {
        $this->db->run('UPDATE user_sessions SET last_seen_at = :t WHERE id = :id', ['t' => Clock::toDb($now), 'id' => $id]);
    }

    public function setActiveCompany(int $id, ?int $companyId): void
    {
        $this->db->run('UPDATE user_sessions SET active_company_id = :c WHERE id = :id', ['c' => $companyId, 'id' => $id]);
    }

    public function revoke(int $id, DateTimeImmutable $now): void
    {
        $this->db->run('UPDATE user_sessions SET revoked_at = :t WHERE id = :id AND revoked_at IS NULL', ['t' => Clock::toDb($now), 'id' => $id]);
    }

    public function revokeAllForUser(int $userId, DateTimeImmutable $now): int
    {
        return $this->db->run(
            'UPDATE user_sessions SET revoked_at = :t WHERE user_id = :u AND revoked_at IS NULL',
            ['t' => Clock::toDb($now), 'u' => $userId],
        )->rowCount();
    }

    /** Housekeeping: delete sessions that ended more than 30 days ago. */
    public function prune(DateTimeImmutable $now): int
    {
        $cutoff = Clock::toDb($now->modify('-30 days'));

        return $this->db->run(
            'DELETE FROM user_sessions WHERE expires_at < :c1 OR (revoked_at IS NOT NULL AND revoked_at < :c2)',
            ['c1' => $cutoff, 'c2' => $cutoff],
        )->rowCount();
    }
}
