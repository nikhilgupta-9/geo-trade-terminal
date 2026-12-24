<?php

declare(strict_types=1);

namespace WorldSignal\Tests\Integration;

use WorldSignal\App;
use WorldSignal\Bootstrap;
use WorldSignal\Container;
use WorldSignal\Database\Database;
use WorldSignal\Database\Migrations\Migrator;
use WorldSignal\Http\JsonResponse;
use WorldSignal\Http\Request;
use WorldSignal\Security\PasswordHasher;
use WorldSignal\Support\Clock;
use WorldSignal\Tests\TestCase;

/**
 * Runs the real application in-process against a real MySQL/MariaDB test database
 * (WS_TEST_DB_*), rebuilt from the migrations before every test.
 */
abstract class AuthTestCase extends TestCase
{
    protected App $app;

    protected Container $container;

    protected Clock $clock;

    protected Database $db;

    protected const PASSWORD = 'Correct-horse-42';

    protected const ORIGIN = 'https://app.worldsignal.test';

    protected function setUp(): void
    {
        parent::setUp();
        $dbEnv = ServerTestCase::databaseEnvForTests();
        if ($dbEnv === null) {
            self::markTestSkipped('Set WS_TEST_DB_DATABASE, WS_TEST_DB_USERNAME and WS_TEST_DB_PASSWORD to run auth tests.');
        }

        $this->clock = new Clock();
        $this->clock->freeze('2026-12-24 10:00:00');
        [$this->app, $this->container] = Bootstrap::create(null, $dbEnv + [
            'APP_ENV' => 'testing',
            'APP_URL' => self::ORIGIN,
            'STORAGE_PATH' => $this->tempDir(),
            'LOG_LEVEL' => 'warning',
            'SESSION_IDLE_MINUTES' => '120',
            'SESSION_ABSOLUTE_HOURS' => '168',
        ], $this->clock);
        // Fast hashing for tests; production settings are covered in PasswordHasherTest.
        $this->container->instance(PasswordHasher::class, new PasswordHasher(PASSWORD_BCRYPT, ['cost' => 4]));

        $this->db = $this->container->get(Database::class);
        $this->resetDatabase();
    }

    private function resetDatabase(): void
    {
        $pdo = $this->db->pdo();
        $pdo->exec('SET FOREIGN_KEY_CHECKS = 0');
        foreach ($pdo->query('SHOW TABLES')->fetchAll(\PDO::FETCH_COLUMN) as $table) {
            $pdo->exec('DROP TABLE `' . str_replace('`', '', (string) $table) . '`');
        }
        $pdo->exec('SET FOREIGN_KEY_CHECKS = 1');
        (new Migrator($this->db, __DIR__ . '/../../database/migrations'))->migrate();
    }

    /**
     * @param array<string, mixed>|null  $json
     * @param array<string, string>      $headers
     */
    protected function call(string $method, string $path, ?array $json = null, ?Client $as = null, array $headers = [], string $ip = '198.51.100.7'): JsonResponse
    {
        $h = ['content-type' => 'application/json', 'user-agent' => 'PHPUnit'] + array_change_key_case($headers);
        if ($as !== null) {
            $h['cookie'] = 'ws_session=' . $as->token;
            if (! array_key_exists('x-csrf-token', $h) && ! in_array($method, ['GET', 'HEAD'], true)) {
                $h['x-csrf-token'] = $as->csrf;
            }
        }
        $h = array_filter($h, static fn ($v) => $v !== null);
        $body = $json === null ? '' : json_encode($json, JSON_THROW_ON_ERROR);

        return $this->app->handle(new Request($method, $path, [], $h, $body, $ip));
    }

    private int $ipCounter = 0;

    /** Registers from a fresh IP each time (so the per-IP sign-up limit does not interfere) unless $ip is given. */
    protected function register(string $email, string $company = 'Acme Exports', string $name = 'Test User', ?string $ip = null): Client
    {
        $ip ??= '10.20.' . intdiv(++$this->ipCounter, 250) . '.' . ($this->ipCounter % 250 + 1);
        $res = $this->call('POST', '/api/v1/auth/register', ['name' => $name, 'email' => $email, 'password' => self::PASSWORD, 'company_name' => $company], null, [], $ip);
        self::assertSame(201, $res->status(), $res->body());

        return Client::fromResponse($res);
    }

    protected function login(string $email, string $password = self::PASSWORD, string $ip = '198.51.100.7'): Client
    {
        $res = $this->call('POST', '/api/v1/auth/login', ['email' => $email, 'password' => $password], null, [], $ip);
        self::assertSame(200, $res->status(), $res->body());

        return Client::fromResponse($res);
    }

    /** Adds an existing user to $owner's active company with a role, returns the membership id. */
    protected function addMember(Client $owner, string $email, string $role): int
    {
        $res = $this->call('POST', '/api/v1/company/members', ['email' => $email, 'role' => $role], $owner);
        self::assertSame(201, $res->status(), $res->body());

        return (int) $res->payload()['data']['id'];
    }

    protected function errorCode(JsonResponse $res): ?string
    {
        return $res->payload()['error']['code'] ?? null;
    }
}
