<?php

declare(strict_types=1);

namespace WorldSignal\Tests\Integration;

use PDO;
use WorldSignal\Config\Config;
use WorldSignal\Config\Env;
use WorldSignal\Database\Database;
use WorldSignal\Logging\Logger;

/**
 * Runs against a real MySQL/MariaDB given by WS_TEST_DB_* variables
 * (CI starts a MariaDB service). Skipped when they are not set.
 */
final class DatabaseIntegrationTest extends ServerTestCase
{
    private function database(): Database
    {
        $env = self::testDatabaseEnv();
        if ($env === null) {
            self::markTestSkipped('Set WS_TEST_DB_DATABASE, WS_TEST_DB_USERNAME and WS_TEST_DB_PASSWORD to run database tests.');
        }

        return new Database(Config::fromEnv(new Env(['APP_ENV' => 'testing'] + $env), $this->tempDir()), new Logger($this->tempDir()));
    }

    public function testConnectsWithSafeSettings(): void
    {
        $db = $this->database();

        self::assertTrue($db->ping());
        self::assertSame('+00:00', $db->run('SELECT @@session.time_zone')->fetchColumn());
        self::assertFalse((bool) $db->pdo()->getAttribute(PDO::ATTR_EMULATE_PREPARES));
        self::assertSame('utf8mb4', $db->run("SELECT @@character_set_connection")->fetchColumn());
    }

    public function testPreparedStatementsKeepInputAsData(): void
    {
        $db = $this->database();
        $db->run('CREATE TEMPORARY TABLE ws_probe (id INT AUTO_INCREMENT PRIMARY KEY, label VARCHAR(100) NOT NULL, amount DECIMAL(20,2) NULL)');

        $hostile = "x'); DROP TABLE ws_probe; --";
        $db->run('INSERT INTO ws_probe (label, amount) VALUES (:label, :amount)', ['label' => $hostile, 'amount' => null]);

        $row = $db->run('SELECT label, amount FROM ws_probe WHERE label = :label', ['label' => $hostile])->fetch();
        self::assertSame($hostile, $row['label']);
        self::assertNull($row['amount'], 'Missing values must stay NULL, never 0');
    }

    public function testTransactionRollsBackOnError(): void
    {
        $db = $this->database();
        $db->run('CREATE TEMPORARY TABLE ws_tx (id INT PRIMARY KEY)');

        try {
            $db->transaction(static function (PDO $pdo): void {
                $pdo->exec('INSERT INTO ws_tx (id) VALUES (1)');
                throw new \RuntimeException('fail inside');
            });
        } catch (\RuntimeException) {
        }

        self::assertSame(0, (int) $db->run('SELECT COUNT(*) FROM ws_tx')->fetchColumn());
    }

    public function testHealthReportsDatabaseOkThroughHttp(): void
    {
        $env = self::testDatabaseEnv();
        if ($env === null) {
            self::markTestSkipped('No test database configured.');
        }
        $this->startServer(['APP_ENV' => 'staging', 'APP_URL' => 'https://staging.worldsignal.test'] + $env);

        $res = $this->request('GET', '/api/v1/health');

        self::assertSame(200, $res['status']);
        self::assertSame('ok', $res['json']['data']['checks']['database']);
    }
}
