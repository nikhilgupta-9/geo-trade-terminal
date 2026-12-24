<?php

declare(strict_types=1);

namespace WorldSignal\Tests\Unit;

use RuntimeException;
use WorldSignal\Config\Config;
use WorldSignal\Config\Env;
use WorldSignal\Tests\TestCase;

final class ConfigTest extends TestCase
{
    public function testDefaultsAreSafe(): void
    {
        $config = Config::fromEnv(new Env(['APP_URL' => 'https://app.example.test']), '/srv/storage');

        self::assertSame('production', $config->appEnv);
        self::assertFalse($config->appDebug);
        self::assertSame('/srv/storage/logs', $config->logPath);
        self::assertSame('', $config->appBasePath);
        self::assertFalse($config->databaseConfigured());
    }

    public function testDebugIsRefusedOutsideLocalAndTesting(): void
    {
        foreach (['staging', 'production'] as $env) {
            try {
                Config::fromEnv(new Env(['APP_ENV' => $env, 'APP_DEBUG' => 'true', 'APP_URL' => 'https://a.test']), '/tmp');
                self::fail("Debug should be refused for {$env}");
            } catch (RuntimeException $e) {
                self::assertStringContainsString('APP_DEBUG', $e->getMessage());
            }
        }

        self::assertTrue(Config::fromEnv(new Env(['APP_ENV' => 'local', 'APP_DEBUG' => '1']), '/tmp')->appDebug);
    }

    public function testRejectsUnknownEnvironmentLevelAndTimezone(): void
    {
        foreach ([['APP_ENV' => 'dev'], ['APP_ENV' => 'local', 'LOG_LEVEL' => 'loud'], ['APP_ENV' => 'local', 'APP_TIMEZONE' => 'Mars/Base']] as $values) {
            try {
                Config::fromEnv(new Env($values), '/tmp');
                self::fail('Expected rejection for ' . json_encode($values));
            } catch (RuntimeException) {
                $this->addToAssertionCount(1);
            }
        }
    }

    public function testBasePathIsNormalised(): void
    {
        self::assertSame('/worldsignal', Config::fromEnv(new Env(['APP_ENV' => 'local', 'APP_BASE_PATH' => 'worldsignal/']), '/tmp')->appBasePath);
        self::assertSame('', Config::fromEnv(new Env(['APP_ENV' => 'local', 'APP_BASE_PATH' => '/']), '/tmp')->appBasePath);
    }

    public function testStagingAndProductionNeedAppUrlAndSecureCookies(): void
    {
        foreach ([['APP_ENV' => 'production'], ['APP_ENV' => 'staging', 'APP_URL' => 'https://s.test', 'SESSION_SECURE_COOKIE' => 'false'], ['APP_ENV' => 'local', 'APP_URL' => 'https://s.test/path']] as $values) {
            try {
                Config::fromEnv(new Env($values), '/tmp');
                self::fail('accepted ' . json_encode($values));
            } catch (RuntimeException) {
                $this->addToAssertionCount(1);
            }
        }
        $staging = Config::fromEnv(new Env(['APP_ENV' => 'staging', 'APP_URL' => 'https://s.test']), '/tmp');
        self::assertTrue($staging->sessionSecureCookie);
        self::assertFalse(Config::fromEnv(new Env(['APP_ENV' => 'local']), '/tmp')->sessionSecureCookie);
    }

    public function testDatabaseSettings(): void
    {
        $config = Config::fromEnv(new Env([
            'APP_ENV' => 'local',
            'DB_HOST' => 'localhost', 'DB_PORT' => '3307', 'DB_DATABASE' => 'u1_ws', 'DB_USERNAME' => 'u1_ws', 'DB_PASSWORD' => 'x',
        ]), '/tmp');

        self::assertTrue($config->databaseConfigured());
        self::assertSame(3307, $config->dbPort);
        self::assertSame('utf8mb4', $config->dbCharset);
    }
}
