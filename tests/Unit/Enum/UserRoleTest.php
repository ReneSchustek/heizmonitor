<?php

declare(strict_types=1);

namespace App\Tests\Unit\Enum;

use App\Enum\UserRole;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * Die Rollen eines Kontos und ihre Kurznamen.
 *
 * Die Kurznamen dienen der Konsole, die Symfony-Rolle der Zugriffsprüfung.
 */
#[CoversClass(UserRole::class)]
final class UserRoleTest extends TestCase
{
    public function testTranslatesTheShortNameIntoTheRoleSymfonyExpects(): void
    {
        self::assertSame('ROLE_ADMIN', UserRole::Admin->role());
        self::assertSame('ROLE_VIEWER', UserRole::Viewer->role());
    }

    public function testOffersItsShortNamesForTheConsole(): void
    {
        self::assertSame(['admin', 'viewer'], UserRole::names());
    }
}
