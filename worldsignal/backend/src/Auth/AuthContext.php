<?php

declare(strict_types=1);

namespace WorldSignal\Auth;

/** The signed-in user and their session, attached to the request by SessionMiddleware. */
final class AuthContext
{
    public const ATTRIBUTE = 'auth';

    public function __construct(
        public readonly User $user,
        public readonly Session $session,
    ) {
    }
}
