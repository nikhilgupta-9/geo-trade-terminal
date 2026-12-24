<?php

declare(strict_types=1);

namespace WorldSignal\Tests\Unit;

use WorldSignal\Errors\ValidationException;
use WorldSignal\Tests\TestCase;
use WorldSignal\Validation\Validator;

final class ValidatorTest extends TestCase
{
    public function testCleansValidInput(): void
    {
        $v = new Validator(['name' => '  Asha  ', 'email' => ' A@Example.TEST ', 'role' => 'admin', 'id' => '42']);

        self::assertSame('Asha', $v->string('name', 2, 10));
        self::assertSame('a@example.test', $v->email('email'));
        self::assertSame('admin', $v->enum('role', ['admin', 'member']));
        self::assertSame(42, $v->positiveInt('id'));
        $v->validate();
    }

    public function testCollectsAllErrors(): void
    {
        $v = new Validator(['name' => ['array'], 'email' => 'nope', 'role' => 'god', 'id' => '0', 'extra' => 1, 'ctrl' => "a\x00b"]);
        $v->string('name');
        $v->email('email');
        $v->enum('role', ['admin']);
        $v->positiveInt('id');
        $v->string('ctrl');
        $v->string('missing');
        $v->rejectUnknown(['name', 'email', 'role', 'id', 'ctrl', 'missing']);

        try {
            $v->validate();
            self::fail('Expected ValidationException');
        } catch (ValidationException $e) {
            self::assertSame(['name', 'email', 'role', 'id', 'ctrl', 'missing', 'extra'], array_keys($e->details()));
        }
    }

    public function testLengthLimitsCountCharactersNotBytes(): void
    {
        $v = new Validator(['name' => 'दिल्ली']);
        self::assertSame('दिल्ली', $v->string('name', 2, 6));
        self::assertSame([], $v->errors());
    }

    public function testOptionalFieldsMayBeAbsent(): void
    {
        $v = new Validator([]);
        self::assertNull($v->string('nick', required: false));
        self::assertNull($v->positiveInt('page', required: false));
        $v->validate();
        $this->addToAssertionCount(1);
    }
}
