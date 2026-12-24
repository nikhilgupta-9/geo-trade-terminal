<?php

declare(strict_types=1);

/*
 * Database migrations. Run from the command line (SSH), never from the web.
 *
 *   php backend/bin/migrate.php            apply pending migrations
 *   php backend/bin/migrate.php status     list migrations and whether they are applied
 *
 * The .env file is taken from WORLDSIGNAL_ENV_FILE, else worldsignal/.env.
 */

use WorldSignal\Bootstrap;
use WorldSignal\Database\Database;
use WorldSignal\Database\Migrations\Migrator;

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

require __DIR__ . '/../bootstrap.php';
require __DIR__ . '/_env.php';

$container = Bootstrap::container(worldsignal_cli_env_file());
$migrator = new Migrator($container->get(Database::class), __DIR__ . '/../database/migrations');
$command = $argv[1] ?? 'up';

try {
    if ($command === 'status') {
        foreach ($migrator->status() as $row) {
            $state = $row['changed'] ? 'CHANGED AFTER APPLY' : ($row['applied'] ? 'applied' : 'pending');
            fwrite(STDOUT, sprintf("%-60s %s\n", $row['migration'], $state));
        }
        exit(0);
    }
    if ($command !== 'up') {
        fwrite(STDERR, "Usage: php bin/migrate.php [up|status]\n");
        exit(2);
    }

    $applied = $migrator->migrate();
    fwrite(STDOUT, $applied === [] ? "Nothing to migrate.\n" : 'Applied: ' . implode(', ', $applied) . "\n");
    exit(0);
} catch (Throwable $e) {
    fwrite(STDERR, 'Migration failed: ' . $e->getMessage() . "\n");
    exit(1);
}
