<?php

declare(strict_types=1);

namespace WorldSignal\Tests\Integration;

/** Session lifetime, logout and CSRF/origin protection. */
final class SessionTest extends AuthTestCase
{
    public function testSessionEndpointNeedsAValidCookie(): void
    {
        $client = $this->register('s@example.test');

        self::assertSame(200, $this->call('GET', '/api/v1/auth/session', null, $client)->status());

        $none = $this->call('GET', '/api/v1/auth/session');
        self::assertSame(401, $none->status());
        self::assertSame('UNAUTHENTICATED', $this->errorCode($none));

        foreach (['garbage', str_repeat('0', 64), strtoupper($client->token)] as $bad) {
            $res = $this->call('GET', '/api/v1/auth/session', null, new Client($bad, '', 0, null));
            self::assertSame(401, $res->status(), 'accepted token ' . $bad);
        }
    }

    public function testSessionPayload(): void
    {
        $client = $this->register('payload@example.test', 'Payload Co', 'Pay Load');
        $data = $this->call('GET', '/api/v1/auth/session', null, $client)->payload()['data'];

        self::assertSame(['id' => $client->userId, 'email' => 'payload@example.test', 'name' => 'Pay Load'], $data['user']);
        self::assertSame($client->csrf, $data['csrf_token']);
        self::assertCount(1, $data['companies']);
        self::assertSame('2026-12-31T10:00:00Z', $data['expires_at'], 'absolute expiry is 7 days after login');
    }

    public function testIdleSessionExpires(): void
    {
        $client = $this->register('idle@example.test');

        $this->clock->advance('+119 minutes');
        self::assertSame(200, $this->call('GET', '/api/v1/auth/session', null, $client)->status(), 'still alive just before the idle limit');

        // Use refreshed last_seen; now go idle past the limit.
        $this->clock->advance('+121 minutes');
        self::assertSame(401, $this->call('GET', '/api/v1/auth/session', null, $client)->status());
        self::assertNotNull($this->db->run('SELECT revoked_at FROM user_sessions')->fetchColumn(), 'expired session is revoked');
    }

    public function testActivityKeepsSessionAliveUntilAbsoluteLimit(): void
    {
        $client = $this->register('active@example.test');

        for ($hours = 0; $hours < 167; $hours++) {
            $this->clock->advance('+60 minutes');
            self::assertSame(200, $this->call('GET', '/api/v1/auth/session', null, $client)->status(), "alive after {$hours}h of activity");
        }
        $this->clock->advance('+61 minutes');
        self::assertSame(401, $this->call('GET', '/api/v1/auth/session', null, $client)->status(), 'ended at the 7-day absolute limit');
    }

    public function testLogoutRevokesTheSessionAndClearsTheCookie(): void
    {
        $client = $this->register('logout@example.test');
        $other = $this->login('logout@example.test');

        $res = $this->call('POST', '/api/v1/auth/logout', null, $client);
        self::assertSame(200, $res->status());
        $cookie = $res->cookies()[0];
        self::assertSame('', $cookie['value']);
        self::assertLessThan(time(), $cookie['expires']);

        self::assertSame(401, $this->call('GET', '/api/v1/auth/session', null, $client)->status(), 'old token is dead');
        self::assertSame(200, $this->call('GET', '/api/v1/auth/session', null, $other)->status(), 'other device still signed in');
    }

    public function testLogoutAllEndsEverySession(): void
    {
        $a = $this->register('all@example.test');
        $b = $this->login('all@example.test');
        $c = $this->login('all@example.test');

        $res = $this->call('POST', '/api/v1/auth/logout-all', null, $b);
        self::assertSame(3, $res->payload()['data']['sessions_ended']);

        foreach ([$a, $b, $c] as $client) {
            self::assertSame(401, $this->call('GET', '/api/v1/auth/session', null, $client)->status());
        }
    }

    public function testDisablingAUserEndsTheirSessions(): void
    {
        $client = $this->register('kick@example.test');
        $this->db->run("UPDATE users SET status = 'disabled' WHERE id = :id", ['id' => $client->userId]);

        self::assertSame(401, $this->call('GET', '/api/v1/auth/session', null, $client)->status());
    }

    public function testStateChangingRequestsNeedTheCsrfToken(): void
    {
        $client = $this->register('csrf@example.test');

        $missing = $this->call('POST', '/api/v1/auth/logout', null, $client, ['x-csrf-token' => null]);
        self::assertSame(419, $missing->status());
        self::assertSame('CSRF_MISMATCH', $this->errorCode($missing));

        $wrong = $this->call('POST', '/api/v1/auth/logout', null, $client->withCsrf(str_repeat('a', 64)));
        self::assertSame(419, $wrong->status());

        // Another session's token does not work either.
        $other = $this->login('csrf@example.test');
        self::assertSame(419, $this->call('POST', '/api/v1/auth/logout', null, $client->withCsrf($other->csrf))->status());

        self::assertSame(200, $this->call('GET', '/api/v1/auth/session', null, $client)->status(), 'GET does not need the token, and the session survived');
        self::assertSame(200, $this->call('POST', '/api/v1/auth/logout', null, $client)->status());
    }

    public function testCrossSiteOriginIsBlocked(): void
    {
        $this->register('origin@example.test');

        $evilLogin = $this->call('POST', '/api/v1/auth/login', ['email' => 'origin@example.test', 'password' => self::PASSWORD], null, ['origin' => 'https://evil.example']);
        self::assertSame(403, $evilLogin->status());
        self::assertSame('ORIGIN_NOT_ALLOWED', $this->errorCode($evilLogin));

        $evilReferer = $this->call('POST', '/api/v1/auth/login', ['email' => 'origin@example.test', 'password' => self::PASSWORD], null, ['referer' => 'https://evil.example/page']);
        self::assertSame(403, $evilReferer->status());

        $ok = $this->call('POST', '/api/v1/auth/login', ['email' => 'origin@example.test', 'password' => self::PASSWORD], null, ['origin' => self::ORIGIN]);
        self::assertSame(200, $ok->status());

        $client = Client::fromResponse($ok);
        $evilLogout = $this->call('POST', '/api/v1/auth/logout', null, $client, ['origin' => 'https://evil.example']);
        self::assertSame(403, $evilLogout->status(), 'blocked even with a valid CSRF token');
    }
}
