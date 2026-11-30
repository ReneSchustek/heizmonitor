<?php

declare(strict_types=1);

namespace App\Tests\Unit\Security;

use App\Entity\User;
use App\Security\UserChecker;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Security\Core\Exception\CustomUserMessageAccountStatusException;

/**
 * Die Sperre eines Kontos greift erst nach der Kennwortprüfung.
 *
 * Wird sie früher ausgewertet, verrät die Antwortzeit, ob es zu einer Adresse ein Konto gibt.
 */
#[CoversClass(UserChecker::class)]
final class UserCheckerTest extends TestCase
{
    public function testSaysNothingBeforeThePasswordWasChecked(): void
    {
        // Vor der Kennwortprüfung wird nichts abgelehnt. Sonst
        // antwortete die Anwendung für ein gesperrtes Konto messbar früher, und wer die
        // Zeiten misst, fände heraus, welche Adressen es gibt.
        $this->expectNotToPerformAssertions();

        (new UserChecker())->checkPreAuth($this->user(active: false));
    }

    public function testRefusesADisabledAccountAfterThePasswordWasChecked(): void
    {
        $this->expectException(CustomUserMessageAccountStatusException::class);

        (new UserChecker())->checkPostAuth($this->user(active: false));
    }

    public function testLetsAnActiveAccountPass(): void
    {
        $this->expectNotToPerformAssertions();

        (new UserChecker())->checkPostAuth($this->user(active: true));
    }

    private function user(bool $active): User
    {
        $user = new User(
            'a@example.org',
            'Konto',
            'de',
            'Europe/Berlin',
            new \DateTimeImmutable('2026-08-29 12:00:00', new \DateTimeZone('UTC')),
        );
        $user->setActive($active);

        return $user;
    }
}
