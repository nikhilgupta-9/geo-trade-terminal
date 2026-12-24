<?php

declare(strict_types=1);

namespace WorldSignal\Tests\Unit;

use PDO;
use PDOException;
use WorldSignal\Database\Database;
use WorldSignal\Errors\ServiceUnavailableException;
use WorldSignal\Logging\Logger;
use WorldSignal\Tests\TestCase;

final class DatabaseTest extends TestCase
{
    public function testDsnAndSafeOptions(): void
    {
        $config = $this->config(['DB_HOST' => 'localhost', 'DB_PORT' => '3306', 'DB_DATABASE' => 'u1_ws', 'DB_USERNAME' => 'u1']);

        self::assertSame('mysql:host=localhost;port=3306;dbname=u1_ws;charset=utf8mb4', Database::dsn($config));
        $options = Database::options($config);
        self::assertSame(PDO::ERRMODE_EXCEPTION, $options[PDO::ATTR_ERRMODE]);
        self::assertFalse($options[PDO::ATTR_EMULATE_PREPARES]);
        self::assertSame(PDO::FETCH_ASSOC, $options[PDO::ATTR_DEFAULT_FETCH_MODE]);
    }

    public function testUnconfiguredDatabaseIsUnavailable(): void
    {
        $db = new Database($this->config(), new Logger($this->tempDir()));

        self::assertFalse($db->ping());
        $this->expectException(ServiceUnavailableException::class);
        $db->pdo();
    }

    public function testConnectionFailureIsLoggedButNotShown(): void
    {
        $logger = new Logger($this->tempDir(), 'debug');
        $db = new Database(
            $this->config(['DB_DATABASE' => 'x', 'DB_USERNAME' => 'y']),
            $logger,
            static fn (): PDO => throw new PDOException('Access denied for user secret_user'),
        );

        try {
            $db->pdo();
            self::fail('Expected 503');
        } catch (ServiceUnavailableException $e) {
            self::assertStringNotContainsString('secret_user', $e->getMessage());
            self::assertSame('DATABASE_UNAVAILABLE', $e->errorCode());
        }
        self::assertStringContainsString('secret_user', (string) file_get_contents($logger->currentFile()));
    }
}
