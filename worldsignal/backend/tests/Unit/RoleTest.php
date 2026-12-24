<?php

declare(strict_types=1);

namespace WorldSignal\Tests\Unit;

use WorldSignal\Tests\TestCase;
use WorldSignal\Workspace\Role;

final class RoleTest extends TestCase
{
    public function testHierarchy(): void
    {
        self::assertTrue(Role::Owner->atLeast(Role::Admin));
        self::assertTrue(Role::Admin->atLeast(Role::Admin));
        self::assertFalse(Role::Member->atLeast(Role::Admin));
        self::assertFalse(Role::Viewer->atLeast(Role::Member));
        self::assertSame(['owner', 'admin', 'member', 'viewer'], Role::values());
    }
}
