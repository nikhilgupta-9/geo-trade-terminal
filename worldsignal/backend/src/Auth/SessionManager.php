<?php

declare(strict_types=1);

namespace WorldSignal\Auth;

use WorldSignal\Config\Config;
use WorldSignal\Http\JsonResponse;
use WorldSignal\Http\Request;
use WorldSignal\Support\Clock;

/**
 * Database-backed login sessions.
 *
 * - The cookie holds 32 random bytes (hex). Only SHA-256(token) is stored.
 * - Every login creates a NEW token (no session fixation).
 * - A session ends after SESSION_IDLE_MINUTES without use, or SESSION_ABSOLUTE_HOURS
 *   after login, or on logout / "log out everywhere".
 * - The cookie is HttpOnly, SameSite=Lax, and Secure on staging/production.
 * - Each session has its own CSRF token for state-changing requests.
 */
final class SessionManager
{
    /** last_seen_at is written at most once per this many seconds, to spare the database. */
    private const TOUCH_INTERVAL = 60;

    public function __construct(
        private readonly SessionRepository $sessions,
        private readonly UserRepository $users,
        private readonly Config $config,
        private readonly Clock $clock,
    ) {
    }

    /** @return array{token: string, session: Session} */
    public function start(User $user, ?int $activeCompanyId, Request $request): array
    {
        $token = bin2hex(random_bytes(32));
        $csrf = bin2hex(random_bytes(32));
        $now = $this->clock->now();
        $expires = $now->modify('+' . $this->config->sessionAbsoluteHours . ' hours');

        $id = $this->sessions->create(self::hash($token), $user->id, $activeCompanyId, $csrf, $request->clientIp(), $request->userAgent(), $now, $expires);

        return ['token' => $token, 'session' => new Session($id, $user->id, $activeCompanyId, $csrf, Clock::toDb($now), Clock::toDb($expires))];
    }

    /** Resolves the request's cookie to a live session and active user, or null. */
    public function resolve(Request $request): ?AuthContext
    {
        $token = $request->cookie($this->config->sessionCookie);
        if ($token === null || ! preg_match('/^[a-f0-9]{64}$/', $token)) {
            return null;
        }

        $session = $this->sessions->findActiveByHash(self::hash($token));
        if ($session === null) {
            return null;
        }

        $now = $this->clock->now();
        $idleLimit = Clock::fromDb($session->lastSeenAt)->modify('+' . $this->config->sessionIdleMinutes . ' minutes');
        if ($now >= Clock::fromDb($session->expiresAt) || $now >= $idleLimit) {
            $this->sessions->revoke($session->id, $now);

            return null;
        }

        $user = $this->users->findById($session->userId);
        if ($user === null || ! $user->isActive()) {
            $this->sessions->revoke($session->id, $now);

            return null;
        }

        if ($now->getTimestamp() - Clock::fromDb($session->lastSeenAt)->getTimestamp() >= self::TOUCH_INTERVAL) {
            $this->sessions->touch($session->id, $now);
        }

        return new AuthContext($user, $session);
    }

    public function end(Session $session): void
    {
        $this->sessions->revoke($session->id, $this->clock->now());
    }

    public function endAllForUser(int $userId): int
    {
        return $this->sessions->revokeAllForUser($userId, $this->clock->now());
    }

    public function withSessionCookie(JsonResponse $response, string $token): JsonResponse
    {
        // Browser cookie lives as long as the absolute session limit; the server enforces idle expiry.
        $expires = $this->clock->now()->modify('+' . $this->config->sessionAbsoluteHours . ' hours')->getTimestamp();

        return $response->withCookie($this->config->sessionCookie, $token, $expires, $this->config->sessionSecureCookie);
    }

    public function withClearedCookie(JsonResponse $response): JsonResponse
    {
        return $response->withCookie($this->config->sessionCookie, '', 1, $this->config->sessionSecureCookie);
    }

    public static function hash(string $token): string
    {
        return hash('sha256', $token);
    }
}
