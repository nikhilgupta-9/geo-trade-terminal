<?php

declare(strict_types=1);

namespace WorldSignal\Auth;

use WorldSignal\Database\Database;
use WorldSignal\Errors\ConflictException;
use WorldSignal\Errors\TooManyRequestsException;
use WorldSignal\Errors\UnauthenticatedException;
use WorldSignal\Errors\ValidationException;
use WorldSignal\Http\Request;
use WorldSignal\Security\AuditLogger;
use WorldSignal\Security\PasswordHasher;
use WorldSignal\Security\PasswordPolicy;
use WorldSignal\Security\RateLimiter;
use WorldSignal\Support\Clock;
use WorldSignal\Workspace\CompanyRepository;
use WorldSignal\Workspace\MembershipRepository;
use WorldSignal\Workspace\Role;

/**
 * Registration and login.
 *
 * Login failures always give the same message and take the same time whether the
 * email exists or not. Attempts are limited per email+IP and per IP; a limit stops
 * even a correct password until the window ends.
 */
final class AuthService
{
    public const LOGIN_WINDOW = 900;            // 15 minutes

    public const LOGIN_MAX_PER_ACCOUNT_IP = 5;  // per email + IP per window

    public const LOGIN_MAX_PER_IP = 30;         // per IP per window, any email

    public const REGISTER_WINDOW = 3600;

    public const REGISTER_MAX_PER_IP = 5;

    public function __construct(
        private readonly Database $db,
        private readonly UserRepository $users,
        private readonly CompanyRepository $companies,
        private readonly MembershipRepository $memberships,
        private readonly SessionManager $sessions,
        private readonly PasswordHasher $hasher,
        private readonly PasswordPolicy $policy,
        private readonly RateLimiter $limiter,
        private readonly AuditLogger $audit,
        private readonly Clock $clock,
    ) {
    }

    /**
     * Creates a user, their first company and the owner membership, then signs them in.
     *
     * @return array{user: User, company_id: int, token: string, session: Session}
     */
    public function register(string $name, string $email, string $password, string $companyName, Request $request): array
    {
        $ipKey = 'register:ip:' . $request->clientIp();
        if ($this->limiter->tooMany($ipKey, self::REGISTER_MAX_PER_IP, self::REGISTER_WINDOW)) {
            throw new TooManyRequestsException($this->limiter->retryAfter(self::REGISTER_WINDOW));
        }
        $this->limiter->hit($ipKey, self::REGISTER_WINDOW);

        $problems = $this->policy->check($password, $email);
        if ($problems !== []) {
            throw new ValidationException(['password' => $problems]);
        }
        if ($this->users->emailExists($email)) {
            throw new ConflictException('An account with this email already exists. Sign in instead.', 'EMAIL_TAKEN');
        }

        $hash = $this->hasher->hash($password);

        [$userId, $companyId] = $this->db->transaction(function () use ($email, $name, $hash, $companyName): array {
            $userId = $this->users->create($email, $name, $hash);
            $companyId = $this->companies->create($companyName, $this->uniqueSlug($companyName), $userId);
            $this->memberships->add($companyId, $userId, Role::Owner, $userId);

            return [$userId, $companyId];
        });

        $user = $this->users->findById($userId);
        \assert($user !== null);
        $this->users->markLogin($userId, $this->clock);
        $started = $this->sessions->start($user, $companyId, $request);
        $this->audit->record('user.registered', $userId, $companyId, $request->clientIp());

        return ['user' => $user, 'company_id' => $companyId] + $started;
    }

    /** @return array{user: User, company_id: ?int, token: string, session: Session} */
    public function login(string $email, string $password, Request $request): array
    {
        $ip = $request->clientIp();
        $accountKey = 'login:acct:' . hash('sha256', mb_strtolower($email)) . ':' . $ip;
        $ipKey = 'login:ip:' . $ip;

        if ($this->limiter->tooMany($accountKey, self::LOGIN_MAX_PER_ACCOUNT_IP, self::LOGIN_WINDOW)
            || $this->limiter->tooMany($ipKey, self::LOGIN_MAX_PER_IP, self::LOGIN_WINDOW)) {
            $this->audit->record('login.rate_limited', null, null, $ip, meta: ['email_hash' => hash('sha256', mb_strtolower($email))]);
            throw new TooManyRequestsException($this->limiter->retryAfter(self::LOGIN_WINDOW));
        }

        $user = $this->users->findByEmail($email);
        $valid = $user !== null
            ? $this->hasher->verify($password, $user->passwordHash)
            : $this->hasher->verifyDummy($password);

        if (! $valid || $user === null || ! $user->isActive()) {
            $this->limiter->hit($accountKey, self::LOGIN_WINDOW);
            $this->limiter->hit($ipKey, self::LOGIN_WINDOW);
            $this->audit->record('login.failed', $user?->id, null, $ip);
            throw new UnauthenticatedException('INVALID_CREDENTIALS', 'The email or password is not correct.');
        }

        if ($this->hasher->needsRehash($user->passwordHash)) {
            $this->users->updatePasswordHash($user->id, $this->hasher->hash($password));
        }

        $this->limiter->clear($accountKey);
        $this->users->markLogin($user->id, $this->clock);

        // Default workspace: the first active company the user belongs to.
        $companyId = null;
        foreach ($this->memberships->companiesForUser($user->id) as $membership) {
            if ($membership['status'] === 'active') {
                $companyId = $membership['company_id'];
                break;
            }
        }

        $started = $this->sessions->start($user, $companyId, $request);
        $this->audit->record('login.succeeded', $user->id, $companyId, $ip);

        return ['user' => $user, 'company_id' => $companyId] + $started;
    }

    private function uniqueSlug(string $name): string
    {
        $base = trim((string) preg_replace('/[^a-z0-9]+/', '-', strtolower((string) iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $name))), '-');
        $base = substr($base !== '' ? $base : 'company', 0, 60);
        $slug = $base;
        for ($i = 2; $this->companies->slugExists($slug); $i++) {
            $slug = $base . '-' . $i;
        }

        return $slug;
    }
}
