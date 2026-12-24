<?php

declare(strict_types=1);

namespace WorldSignal\Security;

/**
 * Password hashing with PHP's password_* API.
 *
 * Argon2id is used when this PHP build supports it, otherwise bcrypt (cost 12).
 * password_verify() accepts both, so moving between servers keeps old hashes
 * valid, and needsRehash() upgrades them on the next successful login.
 */
final class PasswordHasher
{
    /** A real hash of a random string, verified when the email is unknown so timing does not reveal accounts. */
    private ?string $dummyHash = null;

    /**
     * @param string|null              $forceAlgorithm  tests only
     * @param array<string, int>|null  $forceOptions    tests only (e.g. a low bcrypt cost for speed)
     */
    public function __construct(
        private readonly ?string $forceAlgorithm = null,
        private readonly ?array $forceOptions = null,
    ) {
    }

    public function algorithm(): string
    {
        if ($this->forceAlgorithm !== null) {
            return $this->forceAlgorithm;
        }

        return defined('PASSWORD_ARGON2ID') ? PASSWORD_ARGON2ID : PASSWORD_BCRYPT;
    }

    /** @return array<string, int> */
    public function options(): array
    {
        if ($this->forceOptions !== null) {
            return $this->forceOptions;
        }

        return $this->algorithm() === PASSWORD_BCRYPT
            ? ['cost' => 12]
            : ['memory_cost' => 65536, 'time_cost' => 4, 'threads' => 1];
    }

    public function hash(string $password): string
    {
        return password_hash($password, $this->algorithm(), $this->options());
    }

    public function verify(string $password, string $hash): bool
    {
        return password_verify($password, $hash);
    }

    public function needsRehash(string $hash): bool
    {
        return password_needs_rehash($hash, $this->algorithm(), $this->options());
    }

    /** Spends the same time as a real check, for unknown accounts. Always false. */
    public function verifyDummy(string $password): bool
    {
        $this->dummyHash ??= $this->hash(bin2hex(random_bytes(16)));
        password_verify($password, $this->dummyHash);

        return false;
    }
}
