<?php

declare(strict_types=1);

namespace WorldSignal\Tests\Unit;

use RuntimeException;
use WorldSignal\Logging\Logger;
use WorldSignal\Tests\TestCase;

final class LoggerTest extends TestCase
{
    public function testWritesJsonLineAndCreatesDirectory(): void
    {
        $dir = $this->tempDir() . '/logs/nested';
        $logger = new Logger($dir, 'debug');
        $logger->info('hello', ['request_id' => 'r1']);

        $lines = file($logger->currentFile(), FILE_IGNORE_NEW_LINES);
        self::assertCount(1, $lines);
        $record = json_decode($lines[0], true);
        self::assertSame('info', $record['level']);
        self::assertSame('hello', $record['message']);
        self::assertSame('r1', $record['context']['request_id']);
        self::assertMatchesRegularExpression('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}\.\d{3}Z$/', $record['ts']);
    }

    public function testRespectsMinimumLevel(): void
    {
        $logger = new Logger($this->tempDir(), 'warning');
        $logger->info('skip me');
        $logger->error('keep me');

        $lines = file($logger->currentFile(), FILE_IGNORE_NEW_LINES);
        self::assertCount(1, $lines);
        self::assertStringContainsString('keep me', $lines[0]);
    }

    public function testRedactsSecretsAtAnyDepth(): void
    {
        $clean = Logger::sanitise([
            'password' => 'hunter2',
            'nested' => ['api_key' => 'k', 'Authorization' => 'Bearer x', 'ok' => 'visible'],
        ]);

        self::assertSame('[redacted]', $clean['password']);
        self::assertSame('[redacted]', $clean['nested']['api_key']);
        self::assertSame('[redacted]', $clean['nested']['Authorization']);
        self::assertSame('visible', $clean['nested']['ok']);
    }

    public function testDescribesExceptionsWithPrevious(): void
    {
        $e = new RuntimeException('outer', 0, new RuntimeException('inner'));
        $clean = Logger::sanitise(['exception' => $e]);

        self::assertSame(RuntimeException::class, $clean['exception']['class']);
        self::assertSame('inner', $clean['exception']['previous']['message']);
    }
}
