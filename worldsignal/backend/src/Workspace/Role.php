<?php

declare(strict_types=1);

namespace WorldSignal\Workspace;

/**
 * Roles inside one company workspace, strongest first.
 *  owner  – everything, including managing owners
 *  admin  – manage the workspace and members (not owners)
 *  member – use the workspace (business modules from Phase 3)
 *  viewer – read only
 */
enum Role: string
{
    case Owner = 'owner';
    case Admin = 'admin';
    case Member = 'member';
    case Viewer = 'viewer';

    public function rank(): int
    {
        return match ($this) {
            self::Owner => 40,
            self::Admin => 30,
            self::Member => 20,
            self::Viewer => 10,
        };
    }

    public function atLeast(self $other): bool
    {
        return $this->rank() >= $other->rank();
    }

    /** @return list<string> */
    public static function values(): array
    {
        return array_map(static fn (self $r): string => $r->value, self::cases());
    }
}
