<?php

declare(strict_types=1);

namespace WorldSignal\Tests\Integration;

/** Data of one company must never be visible to, or changeable by, another company's users. */
final class CompanyIsolationTest extends AuthTestCase
{
    private Client $alpha;

    private Client $beta;

    private int $betaMemberId;

    protected function setUp(): void
    {
        parent::setUp();
        $this->alpha = $this->register('owner@alpha.test', 'Alpha Exports');
        $this->beta = $this->register('owner@beta.test', 'Beta Exports');
        $this->register('staff@beta.test', 'Staff own co');
        $this->betaMemberId = $this->addMember($this->beta, 'staff@beta.test', 'member');
    }

    public function testEachOwnerSeesOnlyTheirOwnCompany(): void
    {
        self::assertSame('Alpha Exports', $this->call('GET', '/api/v1/company', null, $this->alpha)->payload()['data']['name']);
        self::assertSame('Beta Exports', $this->call('GET', '/api/v1/company', null, $this->beta)->payload()['data']['name']);

        $alphaMembers = array_column($this->call('GET', '/api/v1/company/members', null, $this->alpha)->payload()['data'], 'email');
        self::assertSame(['owner@alpha.test'], $alphaMembers);
    }

    public function testMembershipIdsOfAnotherCompanyAreNotFound(): void
    {
        $patch = $this->call('PATCH', '/api/v1/company/members/' . $this->betaMemberId, ['role' => 'viewer'], $this->alpha);
        self::assertSame(404, $patch->status());
        self::assertSame('NOT_FOUND', $this->errorCode($patch));

        $delete = $this->call('DELETE', '/api/v1/company/members/' . $this->betaMemberId, null, $this->alpha);
        self::assertSame(404, $delete->status());

        self::assertSame('member', $this->db->run('SELECT role FROM company_users WHERE id = :id', ['id' => $this->betaMemberId])->fetchColumn(), 'Beta data unchanged');
    }

    public function testCannotSwitchIntoACompanyYouDoNotBelongTo(): void
    {
        $res = $this->call('POST', '/api/v1/me/active-company', ['company_id' => $this->beta->companyId], $this->alpha);
        self::assertSame(404, $res->status());

        $nonExistent = $this->call('POST', '/api/v1/me/active-company', ['company_id' => 999999], $this->alpha);
        self::assertSame(404, $nonExistent->status());
        self::assertSame($res->payload()['error']['message'], $nonExistent->payload()['error']['message'], 'existing and missing companies look the same');

        self::assertSame('Alpha Exports', $this->call('GET', '/api/v1/company', null, $this->alpha)->payload()['data']['name'], 'still in own company');
    }

    public function testCompanyIdInTheRequestIsIgnored(): void
    {
        // No company endpoint accepts a company id; extra fields are rejected, query strings ignored.
        $res = $this->call('PATCH', '/api/v1/company', ['name' => 'Taken over', 'company_id' => $this->beta->companyId], $this->alpha);
        self::assertSame(422, $res->status());

        $req = new \WorldSignal\Http\Request('GET', '/api/v1/company', ['company_id' => (string) $this->beta->companyId], ['cookie' => 'ws_session=' . $this->alpha->token]);
        self::assertSame('Alpha Exports', $this->app->handle($req)->payload()['data']['name']);
        self::assertSame('Beta Exports', $this->db->run('SELECT name FROM companies WHERE id = :id', ['id' => $this->beta->companyId])->fetchColumn());
    }

    public function testAddingAnAlphaMemberDoesNotTouchBeta(): void
    {
        $this->register('shared@example.test', 'Shared own co');
        $this->addMember($this->alpha, 'shared@example.test', 'viewer');

        $betaEmails = array_column($this->call('GET', '/api/v1/company/members', null, $this->beta)->payload()['data'], 'email');
        self::assertNotContains('shared@example.test', $betaEmails);
    }

    public function testUserInTwoCompaniesActsInTheActiveOneOnly(): void
    {
        $this->register('consultant@example.test', 'Consultant co');
        $this->addMember($this->alpha, 'consultant@example.test', 'admin');
        $this->addMember($this->beta, 'consultant@example.test', 'viewer');
        $client = $this->login('consultant@example.test');

        $session = $this->call('GET', '/api/v1/auth/session', null, $client)->payload()['data'];
        self::assertCount(3, $session['companies']);

        self::assertSame(200, $this->call('POST', '/api/v1/me/active-company', ['company_id' => $this->alpha->companyId], $client)->status());
        self::assertSame(200, $this->call('PATCH', '/api/v1/company', ['name' => 'Alpha Exports Ltd'], $client)->status(), 'admin in Alpha');

        self::assertSame(200, $this->call('POST', '/api/v1/me/active-company', ['company_id' => $this->beta->companyId], $client)->status());
        self::assertSame(403, $this->call('PATCH', '/api/v1/company', ['name' => 'Beta hijack'], $client)->status(), 'only viewer in Beta');
        self::assertSame('Beta Exports', $this->call('GET', '/api/v1/company', null, $client)->payload()['data']['name']);
    }

    public function testRouteIdsMustBePositiveIntegers(): void
    {
        foreach (['0', '-1', 'abc', '1%20OR%201=1', '1.5'] as $id) {
            $res = $this->call('DELETE', '/api/v1/company/members/' . $id, null, $this->alpha);
            self::assertSame(404, $res->status(), 'id ' . $id);
        }
    }

    public function testEveryCompanyEndpointNeedsSignIn(): void
    {
        foreach ([['GET', '/api/v1/company'], ['PATCH', '/api/v1/company'], ['GET', '/api/v1/company/members'], ['POST', '/api/v1/company/members'],
            ['PATCH', '/api/v1/company/members/1'], ['DELETE', '/api/v1/company/members/1'], ['POST', '/api/v1/me/active-company'],
            ['POST', '/api/v1/auth/logout'], ['POST', '/api/v1/auth/logout-all'], ['GET', '/api/v1/auth/session']] as [$method, $path]) {
            $res = $this->call($method, $path, $method === 'GET' ? null : []);
            self::assertSame(401, $res->status(), "{$method} {$path}");
        }
    }
}
