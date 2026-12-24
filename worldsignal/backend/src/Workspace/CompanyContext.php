<?php

declare(strict_types=1);

namespace WorldSignal\Workspace;

/**
 * The company a request acts in, and the caller's role there.
 *
 * Built ONLY by CompanyScopeMiddleware from the server-side session and a fresh
 * membership check, never from request input. Every repository method that reads
 * or writes company data takes this object and filters by its companyId.
 */
final class CompanyContext
{
    public const ATTRIBUTE = 'company';

    public function __construct(
        public readonly int $companyId,
        public readonly int $userId,
        public readonly Role $role,
    ) {
    }
}
