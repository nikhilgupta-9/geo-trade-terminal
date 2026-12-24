<?php

declare(strict_types=1);

namespace WorldSignal\Auth;

final class User
{
    public function __construct(
        public readonly int $id,
        public readonly string $email,
        public readonly string $name,
        public readonly string $passwordHash,
        public readonly string $status,
        public readonly bool $isPlatformAdmin,
        public readonly ?string $lastLoginAt,
        public readonly string $createdAt,
    ) {
    }

    /** @param array<string, mixed> $row */
    public static function fromRow(array $row): self
    {
        return new self(
            (int) $row['id'],
            (string) $row['email'],
            (string) $row['name'],
            (string) $row['password_hash'],
            (string) $row['status'],
            (bool) $row['is_platform_admin'],
            $row['last_login_at'] !== null ? (string) $row['last_login_at'] : null,
            (string) $row['created_at'],
        );
    }

    public function isActive(): bool
    {
        return $this->status === 'active';
    }

    /** Public representation: never includes the password hash. */
    public function toArray(): array
    {
        return ['id' => $this->id, 'email' => $this->email, 'name' => $this->name];
    }
}
