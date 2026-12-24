<?php

declare(strict_types=1);

namespace WorldSignal\Auth;

final class Session
{
    public function __construct(
        public readonly int $id,
        public readonly int $userId,
        public readonly ?int $activeCompanyId,
        public readonly string $csrfToken,
        public readonly string $lastSeenAt,
        public readonly string $expiresAt,
    ) {
    }

    /** @param array<string, mixed> $row */
    public static function fromRow(array $row): self
    {
        return new self(
            (int) $row['id'],
            (int) $row['user_id'],
            $row['active_company_id'] !== null ? (int) $row['active_company_id'] : null,
            (string) $row['csrf_token'],
            (string) $row['last_seen_at'],
            (string) $row['expires_at'],
        );
    }
}
