<?php

declare(strict_types=1);

namespace WorldSignal\Database\Migrations;

use RuntimeException;
use WorldSignal\Database\Database;

/**
 * Applies numbered SQL files (0001_name.sql, 0002_…) once each, in order,
 * from the command line only (never on a web request).
 *
 * - Applied files are recorded in schema_migrations with a SHA-256 checksum.
 *   If an applied file is later edited, the run stops: write a new migration instead.
 * - A MySQL named lock stops two runs from overlapping.
 * - MySQL commits DDL implicitly, so a failed file can be half-applied; the
 *   run stops at the first error and reports which statement failed.
 */
final class Migrator
{
    private const LOCK = 'worldsignal_migrations';

    public function __construct(
        private readonly Database $db,
        private readonly string $directory,
    ) {
    }

    /** @return list<array{migration: string, checksum: string, applied: bool, changed: bool}> */
    public function status(): array
    {
        $this->ensureTable();
        $applied = [];
        foreach ($this->db->run('SELECT migration, checksum FROM schema_migrations')->fetchAll() as $row) {
            $applied[$row['migration']] = $row['checksum'];
        }

        $out = [];
        foreach ($this->files() as $name => $path) {
            $checksum = hash_file('sha256', $path) ?: '';
            $out[] = [
                'migration' => $name,
                'checksum' => $checksum,
                'applied' => isset($applied[$name]),
                'changed' => isset($applied[$name]) && ! hash_equals($applied[$name], $checksum),
            ];
        }

        return $out;
    }

    /** @return list<string> names of migrations applied by this run */
    public function migrate(): array
    {
        $this->ensureTable();
        if ((int) $this->db->run('SELECT GET_LOCK(:name, 10)', ['name' => self::LOCK])->fetchColumn() !== 1) {
            throw new RuntimeException('Another migration run is in progress.');
        }

        try {
            $status = $this->status();
            foreach ($status as $row) {
                if ($row['changed']) {
                    throw new RuntimeException(sprintf('Applied migration %s has been edited. Revert the file and add a new migration instead.', $row['migration']));
                }
            }

            $batch = (int) $this->db->run('SELECT COALESCE(MAX(batch), 0) + 1 FROM schema_migrations')->fetchColumn();
            $files = $this->files();
            $done = [];
            foreach ($status as $row) {
                if ($row['applied']) {
                    continue;
                }
                $statements = SqlSplitter::split((string) file_get_contents($files[$row['migration']]));
                foreach ($statements as $index => $statement) {
                    try {
                        $this->db->pdo()->exec($statement);
                    } catch (\PDOException $e) {
                        throw new RuntimeException(sprintf('Migration %s failed at statement %d: %s', $row['migration'], $index + 1, $e->getMessage()), 0, $e);
                    }
                }
                $this->db->run(
                    'INSERT INTO schema_migrations (migration, checksum, batch) VALUES (:m, :c, :b)',
                    ['m' => $row['migration'], 'c' => $row['checksum'], 'b' => $batch],
                );
                $done[] = $row['migration'];
            }

            return $done;
        } finally {
            $this->db->run('SELECT RELEASE_LOCK(:name)', ['name' => self::LOCK]);
        }
    }

    private function ensureTable(): void
    {
        $this->db->pdo()->exec(
            'CREATE TABLE IF NOT EXISTS schema_migrations (
                id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                migration VARCHAR(190) NOT NULL UNIQUE,
                checksum CHAR(64) NOT NULL,
                batch INT UNSIGNED NOT NULL,
                applied_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci'
        );
    }

    /** @return array<string, string> name => path, sorted */
    private function files(): array
    {
        $files = [];
        foreach (glob($this->directory . '/*.sql') ?: [] as $path) {
            $name = basename($path);
            if (! preg_match('/^\d{4}_[a-z0-9_]+\.sql$/', $name)) {
                throw new RuntimeException(sprintf('Migration file %s does not follow the NNNN_name.sql pattern.', $name));
            }
            $files[$name] = $path;
        }
        ksort($files, SORT_STRING);

        return $files;
    }
}
