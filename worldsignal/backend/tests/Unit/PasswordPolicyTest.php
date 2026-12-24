<?php

declare(strict_types=1);

namespace WorldSignal\Tests\Unit;

use WorldSignal\Security\PasswordPolicy;
use WorldSignal\Tests\TestCase;

final class PasswordPolicyTest extends TestCase
{
    public function testAcceptsReasonablePasswords(): void
    {
        $policy = new PasswordPolicy();

        foreach (['Correct-horse-42', 'correct horse battery staple', 'मेरा-पासवर्ड-123'] as $ok) {
            self::assertSame([], $policy->check($ok, 'someone@example.test'), $ok);
        }
    }

    public function testRejectsShortLongCommonRepeatedAndEmail(): void
    {
        $policy = new PasswordPolicy();

        self::assertNotSame([], $policy->check('Short1!', null));
        self::assertNotSame([], $policy->check(str_repeat('ab', 37), null), 'over 72 bytes');
        self::assertNotSame([], $policy->check('Password123', null), 'common, case-insensitive');
        self::assertNotSame([], $policy->check('zzzzzzzzzzzz', null), 'one repeated character');
        self::assertNotSame([], $policy->check('nikhil.gupta@example.test', 'nikhil.gupta@example.test'));
        self::assertNotSame([], $policy->check('nikhil.gupta', 'nikhil.gupta@example.test'), 'local part of the email');
    }
}
