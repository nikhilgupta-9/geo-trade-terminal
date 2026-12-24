<?php

declare(strict_types=1);

namespace WorldSignal\Tests\Integration;

/** Registration and login. */
final class AuthenticationTest extends AuthTestCase
{
    public function testRegisterCreatesUserCompanyOwnerAndSession(): void
    {
        $res = $this->call('POST', '/api/v1/auth/register', [
            'name' => 'Asha Rao', 'email' => '  Asha@Example.TEST ', 'password' => self::PASSWORD, 'company_name' => 'Rao Spices Pvt Ltd',
        ]);

        self::assertSame(201, $res->status(), $res->body());
        $data = $res->payload()['data'];
        self::assertSame('asha@example.test', $data['user']['email'], 'email is trimmed and lower-cased');
        self::assertSame('owner', $data['active_company']['role']);
        self::assertSame('Rao Spices Pvt Ltd', $data['active_company']['name']);
        self::assertMatchesRegularExpression('/^[a-f0-9]{64}$/', $data['csrf_token']);
        self::assertArrayNotHasKey('password_hash', $data['user']);

        $cookie = $res->cookies()[0];
        self::assertSame('ws_session', $cookie['name']);
        self::assertMatchesRegularExpression('/^[a-f0-9]{64}$/', $cookie['value']);
        self::assertTrue($cookie['httponly']);
        self::assertSame('Lax', $cookie['samesite']);

        $row = $this->db->run("SELECT password_hash FROM users WHERE email = 'asha@example.test'")->fetch();
        self::assertNotSame(self::PASSWORD, $row['password_hash']);
        self::assertTrue(password_verify(self::PASSWORD, $row['password_hash']));
        self::assertSame('rao-spices-pvt-ltd', $this->db->run('SELECT slug FROM companies')->fetchColumn());

        // Only the hash of the session token is stored.
        $stored = $this->db->run('SELECT token_hash FROM user_sessions')->fetchColumn();
        self::assertSame(hash('sha256', $cookie['value']), $stored);
        self::assertSame(0, (int) $this->db->run('SELECT COUNT(*) FROM user_sessions WHERE token_hash = :t', ['t' => $cookie['value']])->fetchColumn());
    }

    public function testRegisterValidation(): void
    {
        $res = $this->call('POST', '/api/v1/auth/register', ['name' => '', 'email' => 'not-an-email', 'password' => 'x', 'company_name' => 'A', 'role' => 'owner']);

        self::assertSame(422, $res->status());
        $details = $res->payload()['error']['details'];
        self::assertArrayHasKey('name', $details);
        self::assertArrayHasKey('email', $details);
        self::assertArrayHasKey('company_name', $details);
        self::assertSame(['Unknown field.'], $details['role'], 'unexpected fields such as a role are refused');
    }

    public function testRegisterRejectsWeakPasswords(): void
    {
        foreach (['short', 'password123', 'aaaaaaaaaaaa', 'priya.sharma@example.test', str_repeat('x', 73)] as $password) {
            $res = $this->call('POST', '/api/v1/auth/register', ['name' => 'Priya', 'email' => 'priya.sharma@example.test', 'password' => $password, 'company_name' => 'Sharma Co']);
            self::assertSame(422, $res->status(), 'accepted weak password: ' . $password);
            self::assertArrayHasKey('password', $res->payload()['error']['details']);
        }
    }

    public function testDuplicateEmailIsRefused(): void
    {
        $this->register('dup@example.test');
        $res = $this->call('POST', '/api/v1/auth/register', ['name' => 'Other', 'email' => 'DUP@example.test', 'password' => self::PASSWORD, 'company_name' => 'Other Co']);

        self::assertSame(409, $res->status());
        self::assertSame('EMAIL_TAKEN', $this->errorCode($res));
        self::assertSame(1, (int) $this->db->run('SELECT COUNT(*) FROM companies')->fetchColumn(), 'no second company created');
    }

    public function testCompanySlugsStayUnique(): void
    {
        $this->register('a@example.test', 'Acme Exports');
        $this->register('b@example.test', 'Acme Exports');

        self::assertSame(['acme-exports', 'acme-exports-2'], $this->db->run('SELECT slug FROM companies ORDER BY id')->fetchAll(\PDO::FETCH_COLUMN));
    }

    public function testLoginSucceedsAndIssuesANewSessionEachTime(): void
    {
        $registered = $this->register('login@example.test');
        $first = $this->login('LOGIN@example.test');
        $second = $this->login('login@example.test');

        self::assertNotSame($registered->token, $first->token);
        self::assertNotSame($first->token, $second->token);
        self::assertNotSame($first->csrf, $second->csrf);
        self::assertSame(3, (int) $this->db->run('SELECT COUNT(*) FROM user_sessions WHERE revoked_at IS NULL')->fetchColumn());
        self::assertNotNull($this->db->run('SELECT last_login_at FROM users')->fetchColumn());
    }

    public function testWrongPasswordAndUnknownEmailLookTheSame(): void
    {
        $this->register('known@example.test');

        $wrong = $this->call('POST', '/api/v1/auth/login', ['email' => 'known@example.test', 'password' => 'Not-the-password-1']);
        $unknown = $this->call('POST', '/api/v1/auth/login', ['email' => 'nobody@example.test', 'password' => 'Not-the-password-1']);

        foreach ([$wrong, $unknown] as $res) {
            self::assertSame(401, $res->status());
            self::assertSame('INVALID_CREDENTIALS', $this->errorCode($res));
            self::assertSame([], $res->cookies(), 'no session cookie on failure');
        }
        self::assertSame($wrong->payload()['error']['message'], $unknown->payload()['error']['message']);
    }

    public function testDisabledUserCannotLogIn(): void
    {
        $client = $this->register('disabled@example.test');
        $this->db->run("UPDATE users SET status = 'disabled' WHERE id = :id", ['id' => $client->userId]);

        $res = $this->call('POST', '/api/v1/auth/login', ['email' => 'disabled@example.test', 'password' => self::PASSWORD]);

        self::assertSame(401, $res->status());
        self::assertSame('INVALID_CREDENTIALS', $this->errorCode($res));
    }

    public function testLoginIsRateLimitedPerAccountAndIp(): void
    {
        $this->register('target@example.test');

        for ($i = 1; $i <= 5; $i++) {
            $res = $this->call('POST', '/api/v1/auth/login', ['email' => 'target@example.test', 'password' => 'Wrong-guess-' . $i]);
            self::assertSame(401, $res->status());
        }

        // 6th attempt: blocked, even with the right password.
        $blocked = $this->call('POST', '/api/v1/auth/login', ['email' => 'target@example.test', 'password' => self::PASSWORD]);
        self::assertSame(429, $blocked->status());
        self::assertSame('RATE_LIMITED', $this->errorCode($blocked));
        self::assertArrayHasKey('Retry-After', $blocked->headers());

        // Another IP is not blocked for this account.
        $this->login('target@example.test', self::PASSWORD, '203.0.113.50');

        // After the window, the original IP can log in again.
        $this->clock->advance('+16 minutes');
        $this->login('target@example.test');
    }

    public function testSuccessfulLoginResetsTheAccountCounter(): void
    {
        $this->register('reset@example.test');
        for ($i = 0; $i < 4; $i++) {
            $this->call('POST', '/api/v1/auth/login', ['email' => 'reset@example.test', 'password' => 'Wrong-guess-x' . $i]);
        }
        $this->login('reset@example.test');

        $res = $this->call('POST', '/api/v1/auth/login', ['email' => 'reset@example.test', 'password' => 'Wrong-again-1']);
        self::assertSame(401, $res->status(), 'counter was reset by the successful login');
    }

    public function testRegistrationIsRateLimitedPerIp(): void
    {
        for ($i = 1; $i <= 5; $i++) {
            $this->register("bulk{$i}@example.test", "Bulk {$i}", 'Bulk', '192.0.2.10');
        }
        $res = $this->call('POST', '/api/v1/auth/register', ['name' => 'Bulk', 'email' => 'bulk6@example.test', 'password' => self::PASSWORD, 'company_name' => 'Bulk 6'], null, [], '192.0.2.10');

        self::assertSame(429, $res->status());
    }

    public function testFailedAndSuccessfulLoginsAreAudited(): void
    {
        $this->register('audit@example.test');
        $this->call('POST', '/api/v1/auth/login', ['email' => 'audit@example.test', 'password' => 'Wrong-password-9']);
        $this->login('audit@example.test');

        $actions = $this->db->run('SELECT action FROM audit_logs ORDER BY id')->fetchAll(\PDO::FETCH_COLUMN);
        self::assertSame(['user.registered', 'login.failed', 'login.succeeded'], $actions);
        self::assertSame(0, (int) $this->db->run("SELECT COUNT(*) FROM audit_logs WHERE meta LIKE '%Wrong-password%'")->fetchColumn(), 'passwords never reach the audit log');
    }

    public function testOldPasswordHashIsUpgradedOnLogin(): void
    {
        $client = $this->register('rehash@example.test');
        $old = password_hash(self::PASSWORD, PASSWORD_BCRYPT, ['cost' => 5]);
        $this->db->run('UPDATE users SET password_hash = :h WHERE id = :id', ['h' => $old, 'id' => $client->userId]);

        $this->login('rehash@example.test');

        $new = (string) $this->db->run('SELECT password_hash FROM users WHERE id = :id', ['id' => $client->userId])->fetchColumn();
        self::assertNotSame($old, $new);
        self::assertTrue(password_verify(self::PASSWORD, $new));
    }
}
