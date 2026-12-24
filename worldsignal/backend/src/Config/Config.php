<?php

declare(strict_types=1);

namespace WorldSignal\Config;

use RuntimeException;

/**
 * Typed, read-only application settings built once from the environment.
 * Nothing else in the code base reads getenv() or $_ENV directly.
 */
final class Config
{
    public const ENVIRONMENTS = ['local', 'testing', 'staging', 'production'];

    public const LOG_LEVELS = ['debug', 'info', 'notice', 'warning', 'error', 'critical'];

    private function __construct(
        public readonly string $appName,
        public readonly string $appEnv,
        public readonly bool $appDebug,
        public readonly string $appVersion,
        public readonly string $appBasePath,
        public readonly string $timezone,
        public readonly string $dbHost,
        public readonly int $dbPort,
        public readonly string $dbName,
        public readonly string $dbUser,
        public readonly string $dbPassword,
        public readonly string $dbCharset,
        public readonly int $dbTimeoutSeconds,
        public readonly string $logPath,
        public readonly string $logLevel,
    ) {
    }

    public static function fromEnv(Env $env, string $defaultStoragePath): self
    {
        $appEnv = $env->string('APP_ENV', 'production') ?? 'production';
        if (! in_array($appEnv, self::ENVIRONMENTS, true)) {
            throw new RuntimeException('APP_ENV must be one of: ' . implode(', ', self::ENVIRONMENTS) . '.');
        }

        $debug = $env->bool('APP_DEBUG', false);
        if ($debug && in_array($appEnv, ['staging', 'production'], true)) {
            // Debug output can leak internals; only allowed on a developer machine or in tests.
            throw new RuntimeException('APP_DEBUG must be false when APP_ENV is staging or production.');
        }

        $basePath = '/' . trim($env->string('APP_BASE_PATH', '') ?? '', '/');

        $storage = rtrim($env->string('STORAGE_PATH', '') ?: $defaultStoragePath, '/');

        $logLevel = strtolower($env->string('LOG_LEVEL', 'info') ?? 'info');
        if (! in_array($logLevel, self::LOG_LEVELS, true)) {
            throw new RuntimeException('LOG_LEVEL must be one of: ' . implode(', ', self::LOG_LEVELS) . '.');
        }

        $timezone = $env->string('APP_TIMEZONE', 'UTC') ?? 'UTC';
        if (! in_array($timezone, timezone_identifiers_list(), true)) {
            throw new RuntimeException('APP_TIMEZONE is not a valid timezone identifier.');
        }

        return new self(
            appName: $env->string('APP_NAME', 'WorldSignal') ?? 'WorldSignal',
            appEnv: $appEnv,
            appDebug: $debug,
            appVersion: $env->string('APP_VERSION', '0.1.0') ?? '0.1.0',
            appBasePath: $basePath === '/' ? '' : $basePath,
            timezone: $timezone,
            dbHost: $env->string('DB_HOST', '127.0.0.1') ?? '127.0.0.1',
            dbPort: $env->int('DB_PORT', 3306),
            dbName: $env->string('DB_DATABASE', '') ?? '',
            dbUser: $env->string('DB_USERNAME', '') ?? '',
            dbPassword: $env->string('DB_PASSWORD', '') ?? '',
            dbCharset: $env->string('DB_CHARSET', 'utf8mb4') ?? 'utf8mb4',
            dbTimeoutSeconds: $env->int('DB_TIMEOUT_SECONDS', 5),
            logPath: $env->string('LOG_PATH', '') ?: $storage . '/logs',
            logLevel: $logLevel,
        );
    }

    public function isProduction(): bool
    {
        return $this->appEnv === 'production';
    }

    public function databaseConfigured(): bool
    {
        return $this->dbName !== '' && $this->dbUser !== '';
    }
}
