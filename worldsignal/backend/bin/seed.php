<?php

declare(strict_types=1);

/*
 * Development seed data (DEVELOPMENT FIXTURE – NOT REAL DATA).
 * Refuses to run unless APP_ENV is local or testing.
 *
 *   php backend/bin/seed.php
 *
 * The demo password is read from SEED_PASSWORD, or generated and printed once.
 */

use WorldSignal\Auth\UserRepository;
use WorldSignal\Bootstrap;
use WorldSignal\Config\Config;
use WorldSignal\Database\Seeders\DevelopmentSeeder;
use WorldSignal\Security\PasswordHasher;
use WorldSignal\Workspace\CompanyRepository;
use WorldSignal\Workspace\MembershipRepository;

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

require __DIR__ . '/../bootstrap.php';
require __DIR__ . '/_env.php';
// The fallback autoloader covers src/ only; load the seeder directly.
require_once __DIR__ . '/../database/seeders/DevelopmentSeeder.php';

$c = Bootstrap::container(worldsignal_cli_env_file());

$password = getenv('SEED_PASSWORD');
$generated = false;
if (! is_string($password) || $password === '') {
    $password = 'ws-' . bin2hex(random_bytes(8));
    $generated = true;
}

try {
    $seeder = new DevelopmentSeeder(
        $c->get(Config::class), $c->get(UserRepository::class), $c->get(CompanyRepository::class),
        $c->get(MembershipRepository::class), $c->get(PasswordHasher::class),
    );
    $created = $seeder->run($password);
    fwrite(STDOUT, $created === [] ? "Already seeded.\n" : implode("\n", $created) . "\n");
    if ($generated && $created !== []) {
        fwrite(STDOUT, "Demo password for new users: {$password}\n");
    }
    exit(0);
} catch (Throwable $e) {
    fwrite(STDERR, 'Seeding failed: ' . $e->getMessage() . "\n");
    exit(1);
}
