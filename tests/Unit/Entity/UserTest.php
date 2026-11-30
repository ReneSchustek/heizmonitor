<?php

declare(strict_types=1);

namespace App\Tests\Unit\Entity;

use App\Entity\User;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * Das Konto als Datensatz: Adresse, Rollen, Sprache und Zeitzone.
 *
 * Die Adresse wird vereinheitlicht abgelegt, weil sie die Anmeldekennung ist und der
 * eindeutige Index nur dann dasselbe Konto erkennt.
 */
#[CoversClass(User::class)]
final class UserTest extends TestCase
{
    public function testStoresTheEmailInLowerCase(): void
    {
        $user = $this->user('  Erika.Muster@Example.ORG  ');

        // Der eindeutige Index greift damit unabhängig von der Eingabe. Ohne diese
        // Vereinheitlichung gäbe es dasselbe Konto zweimal.
        self::assertSame('erika.muster@example.org', $user->getEmail());
        self::assertSame('erika.muster@example.org', $user->getUserIdentifier());
    }

    public function testRefusesAnAccountWithoutAnAddress(): void
    {
        // Ein solches Konto käme durch die Anmeldung nie hindurch und wäre nur ein
        // Datensatz, dem irgendwann jemand nachgeht.
        $this->expectException(\InvalidArgumentException::class);

        $this->user('   ');
    }

    public function testEveryAccountCarriesTheBaseRole(): void
    {
        self::assertSame(['ROLE_USER'], $this->user('a@example.org')->getRoles());
    }

    public function testDoesNotStoreTheBaseRoleTwice(): void
    {
        $user = $this->user('a@example.org');
        $user->setRoles(['ROLE_ADMIN', 'ROLE_USER']);

        self::assertSame(['ROLE_ADMIN', 'ROLE_USER'], $user->getRoles());
    }

    public function testAnAccountIsActiveUntilSomebodyDisablesIt(): void
    {
        $user = $this->user('a@example.org');

        self::assertTrue($user->isActive());

        $user->setActive(false);

        self::assertFalse($user->isActive());
    }

    public function testCarriesLanguageAndTimezoneOfItsOwner(): void
    {
        // Beide steuern die Anzeige: die Sprache den Katalog, die Zeitzone die Umrechnung
        // aus UTC. Ein Konto, das sie nicht behält, zeigt jedem dasselbe.
        $user = $this->user('a@example.org');

        self::assertSame('de', $user->getLocale());
        self::assertSame('Europe/Berlin', $user->getTimezone());

        $user->setLocale('en');
        $user->setTimezone('Europe/Vienna');

        self::assertSame('en', $user->getLocale());
        self::assertSame('Europe/Vienna', $user->getTimezone());
    }

    public function testHasNoLastLoginBeforeTheFirstOne(): void
    {
        self::assertNull($this->user('a@example.org')->getLastLoginAt());
    }

    private function user(string $email): User
    {
        return new User(
            $email,
            'Konto',
            'de',
            'Europe/Berlin',
            new \DateTimeImmutable('2026-08-29 12:00:00', new \DateTimeZone('UTC')),
        );
    }
}
