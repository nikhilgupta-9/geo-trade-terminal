<?php

declare(strict_types=1);

namespace WorldSignal\Security;

/**
 * Rules for new passwords. Kept simple and length-based (NIST 800-63B style):
 * 10+ characters, at most 72 bytes (bcrypt reads only the first 72 bytes, and the
 * host may only offer bcrypt), not the email, not a very common password.
 */
final class PasswordPolicy
{
    public const MIN_CHARS = 10;

    public const MAX_BYTES = 72;

    private const COMMON = [
        'password', 'password1', 'password12', 'password123', 'password1234', '1234567890', '12345678910',
        'qwertyuiop', 'qwerty1234', 'qwerty12345', 'iloveyou12', 'welcome123', 'admin12345', 'letmein123',
        'abcdefghij', 'abc1234567', '1q2w3e4r5t', 'zaq12wsxcde', 'india12345', 'worldsignal',
    ];

    /** @return list<string> problems; empty when acceptable */
    public function check(string $password, ?string $email = null): array
    {
        $problems = [];
        if (mb_strlen($password) < self::MIN_CHARS) {
            $problems[] = sprintf('Use at least %d characters.', self::MIN_CHARS);
        }
        if (strlen($password) > self::MAX_BYTES) {
            $problems[] = sprintf('Use at most %d bytes (about %d plain characters).', self::MAX_BYTES, self::MAX_BYTES);
        }
        $lower = mb_strtolower($password);
        if (in_array($lower, self::COMMON, true) || preg_match('/^(.)\1+$/u', $password)) {
            $problems[] = 'This password is too common. Choose something less predictable.';
        }
        if ($email !== null && $email !== '') {
            $local = mb_strtolower(explode('@', $email)[0]);
            if ($lower === mb_strtolower($email) || ($local !== '' && strlen($local) >= 4 && $lower === $local)) {
                $problems[] = 'The password must not be your email address.';
            }
        }

        return $problems;
    }
}
