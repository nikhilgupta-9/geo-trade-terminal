<?php

declare(strict_types=1);

namespace WorldSignal\Controllers;

use WorldSignal\Auth\AuthContext;
use WorldSignal\Auth\AuthService;
use WorldSignal\Auth\Session;
use WorldSignal\Auth\SessionManager;
use WorldSignal\Auth\User;
use WorldSignal\Http\JsonResponse;
use WorldSignal\Http\Request;
use WorldSignal\Security\AuditLogger;
use WorldSignal\Validation\Validator;
use WorldSignal\Workspace\MembershipRepository;

final class AuthController
{
    public function __construct(
        private readonly AuthService $auth,
        private readonly SessionManager $sessions,
        private readonly MembershipRepository $memberships,
        private readonly AuditLogger $audit,
    ) {
    }

    /** POST /api/v1/auth/register {name, email, password, company_name} */
    public function register(Request $request): JsonResponse
    {
        $v = new Validator($request->json());
        $name = $v->string('name', 2, 120);
        $email = $v->email('email');
        $password = $v->password('password');
        $company = $v->string('company_name', 2, 160);
        $v->rejectUnknown(['name', 'email', 'password', 'company_name']);
        $v->validate();

        $result = $this->auth->register((string) $name, (string) $email, (string) $password, (string) $company, $request);

        return $this->sessions->withSessionCookie(
            JsonResponse::success($this->sessionPayload($result['user'], $result['session']), [], 201),
            $result['token'],
        );
    }

    /** POST /api/v1/auth/login {email, password} */
    public function login(Request $request): JsonResponse
    {
        $v = new Validator($request->json());
        $email = $v->email('email');
        $password = $v->password('password');
        $v->rejectUnknown(['email', 'password']);
        $v->validate();

        $result = $this->auth->login((string) $email, (string) $password, $request);

        return $this->sessions->withSessionCookie(
            JsonResponse::success($this->sessionPayload($result['user'], $result['session'])),
            $result['token'],
        );
    }

    /** POST /api/v1/auth/logout — ends this session. */
    public function logout(Request $request): JsonResponse
    {
        $auth = self::auth($request);
        $this->sessions->end($auth->session);
        $this->audit->record('logout', $auth->user->id, $auth->session->activeCompanyId, $request->clientIp());

        return $this->sessions->withClearedCookie(JsonResponse::success(['signed_out' => true]));
    }

    /** POST /api/v1/auth/logout-all — ends every session of this user, on every device. */
    public function logoutAll(Request $request): JsonResponse
    {
        $auth = self::auth($request);
        $count = $this->sessions->endAllForUser($auth->user->id);
        $this->audit->record('logout.all', $auth->user->id, $auth->session->activeCompanyId, $request->clientIp(), meta: ['sessions' => $count]);

        return $this->sessions->withClearedCookie(JsonResponse::success(['signed_out' => true, 'sessions_ended' => $count]));
    }

    /** GET /api/v1/auth/session — who am I, my companies, my CSRF token. */
    public function session(Request $request): JsonResponse
    {
        $auth = self::auth($request);

        return JsonResponse::success($this->sessionPayload($auth->user, $auth->session));
    }

    /** @return array<string, mixed> */
    private function sessionPayload(User $user, Session $session): array
    {
        $companies = $this->memberships->companiesForUser($user->id);
        $active = null;
        foreach ($companies as $c) {
            if ($c['company_id'] === $session->activeCompanyId) {
                $active = ['id' => $c['company_id'], 'name' => $c['name'], 'role' => $c['role']];
            }
        }

        return [
            'user' => $user->toArray(),
            'companies' => array_map(static fn (array $c): array => ['id' => $c['company_id'], 'name' => $c['name'], 'role' => $c['role'], 'status' => $c['status']], $companies),
            'active_company' => $active,
            'csrf_token' => $session->csrfToken,
            'expires_at' => str_replace(' ', 'T', $session->expiresAt) . 'Z',
        ];
    }

    private static function auth(Request $request): AuthContext
    {
        $auth = $request->attribute(AuthContext::ATTRIBUTE);
        \assert($auth instanceof AuthContext);

        return $auth;
    }
}
