<?php

declare(strict_types=1);

namespace WorldSignal\Tests\Integration;

use WorldSignal\Config\Config;
use WorldSignal\Config\Env;
use WorldSignal\Database\Database;
use WorldSignal\Database\Migrations\Migrator;
use WorldSignal\Logging\Logger;

/** Real HTTP through the front controller: the cookie flags the browser actually receives. */
final class HttpAuthTest extends ServerTestCase
{
    public function testStagingCookieIsSecureHttpOnlyLaxAndSessionWorks(): void
    {
        $dbEnv = self::testDatabaseEnv();
        if ($dbEnv === null) {
            self::markTestSkipped('No test database configured.');
        }
        $db = new Database(Config::fromEnv(new Env(['APP_ENV' => 'testing'] + $dbEnv), $this->tempDir()), new Logger($this->tempDir()));
        $pdo = $db->pdo();
        $pdo->exec('SET FOREIGN_KEY_CHECKS = 0');
        foreach ($pdo->query('SHOW TABLES')->fetchAll(\PDO::FETCH_COLUMN) as $t) {
            $pdo->exec('DROP TABLE `' . $t . '`');
        }
        $pdo->exec('SET FOREIGN_KEY_CHECKS = 1');
        (new Migrator($db, __DIR__ . '/../../database/migrations'))->migrate();

        $this->startServer(['APP_ENV' => 'staging', 'APP_URL' => 'https://staging.worldsignal.test'] + $dbEnv);

        $res = $this->request('POST', '/api/v1/auth/register', json_encode([
            'name' => 'Http User', 'email' => 'http@example.test', 'password' => 'Correct-horse-42', 'company_name' => 'Http Co',
        ]), ['Content-Type' => 'application/json', 'Origin' => 'https://staging.worldsignal.test']);

        self::assertSame(201, $res['status'], $res['body']);
        $cookie = $res['headers']['set-cookie'];
        self::assertMatchesRegularExpression('/^ws_session=[a-f0-9]{64};/', $cookie);
        self::assertStringContainsString('; secure', strtolower($cookie));
        self::assertStringContainsString('; httponly', strtolower($cookie));
        self::assertStringContainsString('; samesite=lax', strtolower($cookie));
        self::assertStringContainsString('; path=/', strtolower($cookie));

        preg_match('/^ws_session=([a-f0-9]{64})/', $cookie, $m);
        $session = $this->request('GET', '/api/v1/auth/session', null, ['Cookie' => 'ws_session=' . $m[1]]);
        self::assertSame(200, $session['status']);
        self::assertSame('http@example.test', $session['json']['data']['user']['email']);

        $wrongOrigin = $this->request('POST', '/api/v1/auth/login', '{"email":"http@example.test","password":"Correct-horse-42"}', ['Content-Type' => 'application/json', 'Origin' => 'https://evil.test']);
        self::assertSame(403, $wrongOrigin['status']);
    }
}
