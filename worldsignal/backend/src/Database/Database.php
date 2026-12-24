<?php

declare(strict_types=1);

namespace WorldSignal\Database;

use PDO;
use PDOException;
use PDOStatement;
use WorldSignal\Config\Config;
use WorldSignal\Errors\ServiceUnavailableException;
use WorldSignal\Logging\Logger;

/**
 * Lazily opened PDO connection with safe defaults:
 * exceptions on error, real (not emulated) prepared statements, associative
 * fetches, utf8mb4 and a UTC session time zone.
 *
 * Repositories (Phase 2 onward) receive this object and use prepare()/run()
 * only; there is no API for building SQL from strings with user input.
 */
final class Database
{
    private ?PDO $pdo = null;

    /** @var \Closure(): PDO|null */
    private ?\Closure $factory;

    /** @param (\Closure(): PDO)|null $factory override for tests */
    public function __construct(
        private readonly Config $config,
        private readonly Logger $logger,
        ?\Closure $factory = null,
    ) {
        $this->factory = $factory;
    }

    public static function dsn(Config $config): string
    {
        return sprintf(
            'mysql:host=%s;port=%d;dbname=%s;charset=%s',
            $config->dbHost,
            $config->dbPort,
            $config->dbName,
            $config->dbCharset,
        );
    }

    /** @return array<int, mixed> */
    public static function options(Config $config): array
    {
        return [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false,
            PDO::ATTR_STRINGIFY_FETCHES => false,
            PDO::ATTR_TIMEOUT => $config->dbTimeoutSeconds,
        ];
    }

    public function pdo(): PDO
    {
        if ($this->pdo !== null) {
            return $this->pdo;
        }

        if (! $this->config->databaseConfigured()) {
            throw new ServiceUnavailableException('DATABASE_UNAVAILABLE', 'The database is not available right now.');
        }

        try {
            $pdo = $this->factory !== null
                ? ($this->factory)()
                : new PDO(self::dsn($this->config), $this->config->dbUser, $this->config->dbPassword, self::options($this->config));
            $pdo->exec("SET time_zone = '+00:00'");
        } catch (PDOException $e) {
            // The PDO message can contain the host and user name: log it, never show it.
            $this->logger->error('Database connection failed', ['exception' => $e]);
            throw new ServiceUnavailableException('DATABASE_UNAVAILABLE', 'The database is not available right now.', $e);
        }

        return $this->pdo = $pdo;
    }

    /**
     * Prepares and executes a statement with bound parameters.
     *
     * @param array<string|int, scalar|null> $params
     */
    public function run(string $sql, array $params = []): PDOStatement
    {
        $statement = $this->pdo()->prepare($sql);
        foreach ($params as $name => $value) {
            $key = is_int($name) ? $name + 1 : (str_starts_with($name, ':') ? $name : ':' . $name);
            $type = match (true) {
                is_int($value) => PDO::PARAM_INT,
                is_bool($value) => PDO::PARAM_BOOL,
                $value === null => PDO::PARAM_NULL,
                default => PDO::PARAM_STR,
            };
            $statement->bindValue($key, $value, $type);
        }
        $statement->execute();

        return $statement;
    }

    /**
     * @template T
     * @param callable(PDO): T $work
     * @return T
     */
    public function transaction(callable $work): mixed
    {
        $pdo = $this->pdo();
        $pdo->beginTransaction();
        try {
            $result = $work($pdo);
            $pdo->commit();

            return $result;
        } catch (\Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $e;
        }
    }

    /** True when a trivial query succeeds. Never throws. */
    public function ping(): bool
    {
        try {
            return (int) $this->run('SELECT 1')->fetchColumn() === 1;
        } catch (\Throwable $e) {
            if (! $e instanceof ServiceUnavailableException) {
                $this->logger->warning('Database ping failed', ['exception' => $e]);
            }

            return false;
        }
    }

    public function isConnected(): bool
    {
        return $this->pdo !== null;
    }
}
