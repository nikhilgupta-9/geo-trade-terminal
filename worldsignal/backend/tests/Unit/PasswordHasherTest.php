<?php

declare(strict_types=1);

namespace WorldSignal\Tests\Unit;

use WorldSignal\Security\PasswordHasher;
use WorldSignal\Tests\TestCase;

final class PasswordHasherTest extends TestCase
{
    public function testProductionDefaultsUseArgon2idOrBcryptCost12(): void
    {
        $hasher = new PasswordHasher();
        $hash = $hasher->hash('Correct-horse-42');

        if (defined('PASSWORD_ARGON2ID')) {
            self::assertStringStartsWith('$argon2id$', $hash);
        } else {
            self::assertStringStartsWith('$2y$12$', $hash);
        }
        self::assertTrue($hasher->verify('Correct-horse-42', $hash));
        self::assertFalse($hasher->verify('correct-horse-42', $hash));
        self::assertFalse($hasher->needsRehash($hash));
    }

    public function testBcryptFallbackWhenArgonIsUnavailable(): void
    {
        // Hostinger's PHP has the sodium extension disabled; bcrypt must work on its own.
        $hasher = new PasswordHasher(PASSWORD_BCRYPT);
        $hash = $hasher->hash('Correct-horse-42');

        self::assertStringStartsWith('$2y$12$', $hash);
        self::assertTrue($hasher->verify('Correct-horse-42', $hash));
    }

    public function testHashesAreSaltedAndOldOnesAreFlaggedForRehash(): void
    {
        $hasher = new PasswordHasher(PASSWORD_BCRYPT, ['cost' => 4]);

        self::assertNotSame($hasher->hash('same-password-1'), $hasher->hash('same-password-1'));
        self::assertTrue((new PasswordHasher(PASSWORD_BCRYPT))->needsRehash($hasher->hash('same-password-1')));
    }

    public function testDummyVerificationNeverSucceeds(): void
    {
        self::assertFalse((new PasswordHasher(PASSWORD_BCRYPT, ['cost' => 4]))->verifyDummy('anything'));
    }
}
