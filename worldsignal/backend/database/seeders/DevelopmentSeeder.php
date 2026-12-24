<?php

declare(strict_types=1);

namespace WorldSignal\Database\Seeders;

use RuntimeException;
use WorldSignal\Auth\UserRepository;
use WorldSignal\Config\Config;
use WorldSignal\Security\PasswordHasher;
use WorldSignal\Workspace\CompanyRepository;
use WorldSignal\Workspace\MembershipRepository;
use WorldSignal\Workspace\Role;

/**
 * DEVELOPMENT FIXTURE – NOT REAL DATA.
 *
 * Two demo companies and five demo users, one per role, for trying the app on a
 * developer machine. Refuses to run on staging or production. Emails use the
 * reserved .test domain so they can never reach a real person.
 */
final class DevelopmentSeeder
{
    public const COMPANIES = [
        'demo-exports' => 'Demo Exports (DEVELOPMENT FIXTURE)',
        'sample-traders' => 'Sample Traders (DEVELOPMENT FIXTURE)',
    ];

    /** email => [name, company slug, role] */
    public const USERS = [
        'owner@demo-exports.test' => ['Demo Owner', 'demo-exports', Role::Owner],
        'admin@demo-exports.test' => ['Demo Admin', 'demo-exports', Role::Admin],
        'member@demo-exports.test' => ['Demo Member', 'demo-exports', Role::Member],
        'viewer@demo-exports.test' => ['Demo Viewer', 'demo-exports', Role::Viewer],
        'owner@sample-traders.test' => ['Sample Owner', 'sample-traders', Role::Owner],
    ];

    public function __construct(
        private readonly Config $config,
        private readonly UserRepository $users,
        private readonly CompanyRepository $companies,
        private readonly MembershipRepository $memberships,
        private readonly PasswordHasher $hasher,
    ) {
    }

    /** @return list<string> what was created */
    public function run(string $password): array
    {
        if (! in_array($this->config->appEnv, ['local', 'testing'], true)) {
            throw new RuntimeException('The development seeder only runs when APP_ENV is local or testing.');
        }

        $created = [];
        $hash = $this->hasher->hash($password);
        $companyIds = [];
        foreach (self::USERS as $email => [$name, $slug, $role]) {
            $user = $this->users->findByEmail($email);
            $userId = $user?->id ?? $this->users->create($email, $name, $hash);
            if ($user === null) {
                $created[] = 'user ' . $email;
            }

            if (! isset($companyIds[$slug])) {
                $companyIds[$slug] = $this->companyId($slug) ?? $this->companies->create(self::COMPANIES[$slug], $slug, $userId);
            }
            if ($this->memberships->membershipFor($userId, $companyIds[$slug]) === null) {
                $this->memberships->add($companyIds[$slug], $userId, $role, null);
                $created[] = sprintf('%s is %s of %s', $email, $role->value, $slug);
            }
        }

        return $created;
    }

    private function companyId(string $slug): ?int
    {
        // Only seeders look companies up by slug.
        return $this->companies->idBySlug($slug);
    }
}
