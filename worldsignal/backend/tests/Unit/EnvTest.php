<?php

declare(strict_types=1);

namespace WorldSignal\Tests\Unit;

use RuntimeException;
use WorldSignal\Config\Env;
use WorldSignal\Tests\TestCase;

final class EnvTest extends TestCase
{
    public function testParsesPlainQuotedAndExportedValues(): void
    {
        $values = Env::parse(<<<'ENV'
            # comment
            APP_NAME=WorldSignal
            export APP_ENV=local
            DB_PASSWORD="p@ss word#1"
            SINGLE='no $interpolation \n here'
            ESCAPED="line1\nline2"
            INLINE=value # trailing comment
            EMPTY=

            ENV);

        self::assertSame('WorldSignal', $values['APP_NAME']);
        self::assertSame('local', $values['APP_ENV']);
        self::assertSame('p@ss word#1', $values['DB_PASSWORD']);
        self::assertSame('no $interpolation \n here', $values['SINGLE']);
        self::assertSame("line1\nline2", $values['ESCAPED']);
        self::assertSame('value', $values['INLINE']);
        self::assertSame('', $values['EMPTY']);
    }

    public function testRejectsLineWithoutEquals(): void
    {
        $this->expectException(RuntimeException::class);
        Env::parse("NOT_A_PAIR\n");
    }

    public function testRejectsInvalidName(): void
    {
        $this->expectException(RuntimeException::class);
        Env::parse("1BAD=value\n");
    }

    public function testProcessEnvironmentOverridesFile(): void
    {
        $file = $this->tempDir() . '/.env';
        file_put_contents($file, "APP_ENV=local\nAPP_NAME=FromFile\n");

        $env = Env::load($file, ['APP_ENV' => 'staging']);

        self::assertSame('staging', $env->string('APP_ENV'));
        self::assertSame('FromFile', $env->string('APP_NAME'));
    }

    public function testMissingFileFailsWithoutLeakingPath(): void
    {
        try {
            Env::load('/definitely/not/here/.env', []);
            self::fail('Expected an exception');
        } catch (RuntimeException $e) {
            self::assertStringNotContainsString('/definitely', $e->getMessage());
        }
    }

    public function testTypedGetters(): void
    {
        $env = new Env(['A' => 'true', 'B' => 'off', 'N' => '42', 'BAD' => 'maybe']);

        self::assertTrue($env->bool('A'));
        self::assertFalse($env->bool('B', true));
        self::assertTrue($env->bool('MISSING', true));
        self::assertSame(42, $env->int('N', 0));
        self::assertSame(7, $env->int('MISSING', 7));

        $this->expectException(RuntimeException::class);
        $env->bool('BAD');
    }

    public function testRequiredThrowsWhenEmpty(): void
    {
        $this->expectException(RuntimeException::class);
        (new Env(['X' => '']))->required('X');
    }
}
