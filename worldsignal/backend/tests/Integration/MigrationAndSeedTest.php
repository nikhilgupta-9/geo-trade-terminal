<?php

declare(strict_types=1);

namespace WorldSignal\Tests\Integration;

use RuntimeException;
use WorldSignal\Auth\UserRepository;
use WorldSignal\Config\Config;
use WorldSignal\Config\Env;
use WorldSignal\Database\Migrations\Migrator;
use WorldSignal\Database\Seeders\DevelopmentSeeder;
use WorldSignal\Security\PasswordHasher;
use WorldSignal\Workspace\CompanyRepository;
use WorldSignal\Workspace\MembershipRepository;

final class MigrationAndSeedTest extends AuthTestCase
{
    public function testMigrationsAreAppliedOnceAndRecorded(): void
    {
        $migrator = new Migrator($this->db, __DIR__ . '/../../database/migrations');

        self::assertSame([], $migrator->migrate(), 'second run applies nothing');
        $status = $migrator->status();
        self::assertSame(['0001_create_identity_tables.sql', '0002_create_sessions_rate_limits_audit.sql'], array_column($status, 'migration'));
        self::assertSame([true, true], array_column($status, 'applied'));

        $tables = $this->db->run('SHOW TABLES')->fetchAll(\PDO::FETCH_COLUMN);
        foreach (['users', 'companies', 'company_users', 'user_sessions', 'rate_limits', 'audit_logs', 'schema_migrations'] as $t) {
            self::assertContains($t, $tables);
        }
        $engines = $this->db->run("SELECT DISTINCT ENGINE FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE()")->fetchAll(\PDO::FETCH_COLUMN);
        self::assertSame(['InnoDB'], $engines);
    }

    public function testEditedMigrationIsRefused(): void
    {
        $dir = $this->tempDir();
        copy(__DIR__ . '/../../database/migrations/0001_create_identity_tables.sql', $dir . '/0001_create_identity_tables.sql');
        copy(__DIR__ . '/../../database/migrations/0002_create_sessions_rate_limits_audit.sql', $dir . '/0002_create_sessions_rate_limits_audit.sql');
        file_put_contents($dir . '/0002_create_sessions_rate_limits_audit.sql', "\n-- edited\n", FILE_APPEND);

        $migrator = new Migrator($this->db, $dir);
        self::assertTrue($migrator->status()[1]['changed']);
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('has been edited');
        $migrator->migrate();
    }

    public function testNewMigrationIsAppliedAndFailuresNameTheStatement(): void
    {
        $dir = $this->tempDir();
        foreach (glob(__DIR__ . '/../../database/migrations/*.sql') as $f) {
            copy($f, $dir . '/' . basename($f));
        }
        file_put_contents($dir . '/0003_probe.sql', "CREATE TABLE probe_t (id INT PRIMARY KEY);\nINSERT INTO probe_t VALUES (1);");
        $migrator = new Migrator($this->db, $dir);
        self::assertSame(['0003_probe.sql'], $migrator->migrate());

        file_put_contents($dir . '/0004_broken.sql', "CREATE TABLE ok_t (id INT);\nTHIS IS NOT SQL;");
        try {
            $migrator->migrate();
            self::fail('Expected failure');
        } catch (RuntimeException $e) {
            self::assertStringContainsString('0004_broken.sql failed at statement 2', $e->getMessage());
        }
        self::assertFalse($migrator->status()[3]['applied'], 'a failed migration is not recorded as applied');
    }

    public function testBadFileNameIsRejected(): void
    {
        $dir = $this->tempDir();
        file_put_contents($dir . '/create users.sql', 'SELECT 1;');

        $this->expectException(RuntimeException::class);
        (new Migrator($this->db, $dir))->status();
    }

    public function testDevelopmentSeederCreatesLabelledFixturesOnce(): void
    {
        $seeder = $this->seeder($this->container->get(Config::class));
        self::assertNotSame([], $seeder->run(self::PASSWORD));
        self::assertSame([], $seeder->run(self::PASSWORD), 'running twice adds nothing');

        self::assertSame(5, (int) $this->db->run('SELECT COUNT(*) FROM users')->fetchColumn());
        self::assertSame(0, (int) $this->db->run("SELECT COUNT(*) FROM users WHERE email NOT LIKE '%.test'")->fetchColumn(), 'only reserved .test emails');
        self::assertSame(2, (int) $this->db->run("SELECT COUNT(*) FROM companies WHERE name LIKE '%(DEVELOPMENT FIXTURE)'")->fetchColumn());

        // The seeded viewer really is a viewer.
        $viewer = $this->login('viewer@demo-exports.test');
        self::assertSame(403, $this->call('PATCH', '/api/v1/company', ['name' => 'X Corp'], $viewer)->status());
    }

    public function testDevelopmentSeederRefusesStagingAndProduction(): void
    {
        foreach (['staging', 'production'] as $env) {
            $config = Config::fromEnv(new Env(['APP_ENV' => $env, 'APP_URL' => 'https://x.test']), $this->tempDir());
            try {
                $this->seeder($config)->run(self::PASSWORD);
                self::fail("seeded on {$env}");
            } catch (RuntimeException $e) {
                self::assertStringContainsString('only runs when APP_ENV is local or testing', $e->getMessage());
            }
        }
        self::assertSame(0, (int) $this->db->run('SELECT COUNT(*) FROM users')->fetchColumn());
    }

    private function seeder(Config $config): DevelopmentSeeder
    {
        return new DevelopmentSeeder(
            $config, $this->container->get(UserRepository::class), $this->container->get(CompanyRepository::class),
            $this->container->get(MembershipRepository::class), $this->container->get(PasswordHasher::class),
        );
    }
}
