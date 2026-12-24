<?php

declare(strict_types=1);

namespace WorldSignal\Tests\Integration;

/** Roles inside one company: owner, admin, member, viewer. */
final class AccessControlTest extends AuthTestCase
{
    /** @var array<string, Client> */
    private array $as = [];

    /** @var array<string, int> membership ids */
    private array $mid = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->as['owner'] = $this->register('owner@acme.test', 'Acme Exports');
        foreach (['admin', 'member', 'viewer'] as $role) {
            $this->register("{$role}@acme.test", "Own {$role} co");
            $this->mid[$role] = $this->addMember($this->as['owner'], "{$role}@acme.test", $role);
            $login = $this->login("{$role}@acme.test");
            // Their default workspace is their own company; switch to Acme.
            $switch = $this->call('POST', '/api/v1/me/active-company', ['company_id' => $this->as['owner']->companyId], $login);
            self::assertSame(200, $switch->status(), $switch->body());
            $this->as[$role] = $login;
        }
        $this->mid['owner'] = (int) $this->db->run('SELECT id FROM company_users WHERE user_id = :u', ['u' => $this->as['owner']->userId])->fetchColumn();
    }

    public function testEveryRoleCanReadTheCompanyAndMembers(): void
    {
        foreach (['owner', 'admin', 'member', 'viewer'] as $role) {
            $company = $this->call('GET', '/api/v1/company', null, $this->as[$role]);
            self::assertSame(200, $company->status(), $role);
            self::assertSame('Acme Exports', $company->payload()['data']['name']);
            self::assertSame($role, $company->payload()['data']['your_role']);

            $members = $this->call('GET', '/api/v1/company/members', null, $this->as[$role]);
            self::assertCount(4, $members->payload()['data'], $role);
        }
    }

    public function testOnlyOwnersAndAdminsCanChangeTheCompany(): void
    {
        foreach (['member', 'viewer'] as $role) {
            $res = $this->call('PATCH', '/api/v1/company', ['name' => 'Hacked'], $this->as[$role]);
            self::assertSame(403, $res->status(), $role);
            self::assertSame('FORBIDDEN', $this->errorCode($res));
        }
        self::assertSame(200, $this->call('PATCH', '/api/v1/company', ['name' => 'Acme Global'], $this->as['admin'])->status());
        self::assertSame(200, $this->call('PATCH', '/api/v1/company', ['name' => 'Acme Exports'], $this->as['owner'])->status());
    }

    public function testMembersAndViewersCannotManageMembers(): void
    {
        $this->register('new@acme.test', 'New co');
        foreach (['member', 'viewer'] as $role) {
            self::assertSame(403, $this->call('POST', '/api/v1/company/members', ['email' => 'new@acme.test', 'role' => 'viewer'], $this->as[$role])->status(), "{$role} add");
            self::assertSame(403, $this->call('PATCH', '/api/v1/company/members/' . $this->mid['viewer'], ['role' => 'admin'], $this->as[$role])->status(), "{$role} promote");
            self::assertSame(403, $this->call('DELETE', '/api/v1/company/members/' . $this->mid['viewer'], null, $this->as[$role])->status(), "{$role} remove");
        }
    }

    public function testAdminCanManageNonOwnersButNotOwners(): void
    {
        $this->register('new@acme.test', 'New co');
        self::assertSame(201, $this->call('POST', '/api/v1/company/members', ['email' => 'new@acme.test', 'role' => 'member'], $this->as['admin'])->status());
        self::assertSame(200, $this->call('PATCH', '/api/v1/company/members/' . $this->mid['viewer'], ['role' => 'member'], $this->as['admin'])->status());

        $this->register('owner2@acme.test', 'Owner2 co');
        self::assertSame(403, $this->call('POST', '/api/v1/company/members', ['email' => 'owner2@acme.test', 'role' => 'owner'], $this->as['admin'])->status(), 'admin cannot add an owner');
        self::assertSame(403, $this->call('PATCH', '/api/v1/company/members/' . $this->mid['member'], ['role' => 'owner'], $this->as['admin'])->status(), 'admin cannot promote to owner');
        self::assertSame(403, $this->call('PATCH', '/api/v1/company/members/' . $this->mid['owner'], ['role' => 'member'], $this->as['admin'])->status(), 'admin cannot demote an owner');
        self::assertSame(403, $this->call('DELETE', '/api/v1/company/members/' . $this->mid['owner'], null, $this->as['admin'])->status(), 'admin cannot remove an owner');
    }

    public function testCompanyAlwaysKeepsAnOwner(): void
    {
        $demote = $this->call('PATCH', '/api/v1/company/members/' . $this->mid['owner'], ['role' => 'admin'], $this->as['owner']);
        self::assertSame(409, $demote->status());
        self::assertSame('LAST_OWNER', $this->errorCode($demote));
        self::assertSame(409, $this->call('DELETE', '/api/v1/company/members/' . $this->mid['owner'], null, $this->as['owner'])->status());

        // With a second owner, the first can step down.
        self::assertSame(200, $this->call('PATCH', '/api/v1/company/members/' . $this->mid['admin'], ['role' => 'owner'], $this->as['owner'])->status());
        self::assertSame(200, $this->call('PATCH', '/api/v1/company/members/' . $this->mid['owner'], ['role' => 'admin'], $this->as['owner'])->status());
    }

    public function testRoleChangesTakeEffectImmediately(): void
    {
        self::assertSame(200, $this->call('PATCH', '/api/v1/company/members/' . $this->mid['admin'], ['role' => 'viewer'], $this->as['owner'])->status());

        // Same session, no re-login: the admin is now a viewer.
        self::assertSame(403, $this->call('PATCH', '/api/v1/company', ['name' => 'X Co'], $this->as['admin'])->status());
        self::assertSame('viewer', $this->call('GET', '/api/v1/company', null, $this->as['admin'])->payload()['data']['your_role']);
    }

    public function testRemovedMemberLosesAccessAtOnce(): void
    {
        self::assertSame(200, $this->call('DELETE', '/api/v1/company/members/' . $this->mid['member'], null, $this->as['owner'])->status());

        $res = $this->call('GET', '/api/v1/company', null, $this->as['member']);
        self::assertSame(403, $res->status());
        self::assertSame('NOT_A_MEMBER', $this->errorCode($res));
    }

    public function testAddMemberChecks(): void
    {
        $unknown = $this->call('POST', '/api/v1/company/members', ['email' => 'ghost@acme.test', 'role' => 'member'], $this->as['owner']);
        self::assertSame(404, $unknown->status());

        $dup = $this->call('POST', '/api/v1/company/members', ['email' => 'member@acme.test', 'role' => 'member'], $this->as['owner']);
        self::assertSame(409, $dup->status());
        self::assertSame('ALREADY_MEMBER', $this->errorCode($dup));

        $badRole = $this->call('POST', '/api/v1/company/members', ['email' => 'member@acme.test', 'role' => 'superadmin'], $this->as['owner']);
        self::assertSame(422, $badRole->status());
    }

    public function testSuspendedCompanyIsClosedToEveryone(): void
    {
        $this->db->run("UPDATE companies SET status = 'suspended' WHERE id = :id", ['id' => $this->as['owner']->companyId]);

        foreach (['owner', 'viewer'] as $role) {
            $res = $this->call('GET', '/api/v1/company', null, $this->as[$role]);
            self::assertSame(403, $res->status());
            self::assertSame('COMPANY_SUSPENDED', $this->errorCode($res));
        }
    }

    public function testMemberChangesAreAudited(): void
    {
        $this->call('PATCH', '/api/v1/company/members/' . $this->mid['viewer'], ['role' => 'member'], $this->as['owner']);

        $row = $this->db->run("SELECT user_id, company_id, meta FROM audit_logs WHERE action = 'member.role_changed'")->fetch();
        self::assertSame($this->as['owner']->userId, (int) $row['user_id']);
        self::assertSame(['from' => 'viewer', 'to' => 'member'], json_decode($row['meta'], true));
    }
}
