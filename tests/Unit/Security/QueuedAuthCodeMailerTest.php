<?php

declare(strict_types=1);

namespace App\Tests\Unit\Security;

use App\Entity\User;
use App\Message\SendTwoFactorAuthCode;
use App\Security\TwoFactor\QueuedAuthCodeMailer;
use App\Tests\Support\RecordingBus;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Scheb\TwoFactorBundle\Model\Email\TwoFactorInterface;

/**
 * Der Versand des Anmeldecodes gibt einen Auftrag ab, statt selbst zu verschicken.
 */
#[CoversClass(QueuedAuthCodeMailer::class)]
final class QueuedAuthCodeMailerTest extends TestCase
{
    public function testGivesTheAccountNumberToTheQueue(): void
    {
        $bus = new RecordingBus();

        (new QueuedAuthCodeMailer($bus))->sendAuthCode($this->user(42));

        // Nur die Kennung, nie der Code: Die Warteschlange liegt in derselben Datenbank,
        // aus der das Geheimnis herausgehalten werden soll.
        self::assertEquals([new SendTwoFactorAuthCode(42)], $bus->dispatched());
    }

    public function testAnUnsavedAccountGivesNoOrder(): void
    {
        $bus = new RecordingBus();
        $user = new User('neu@example.org', 'Neu', 'de', 'Europe/Berlin', $this->moment());

        (new QueuedAuthCodeMailer($bus))->sendAuthCode($user);

        // Ohne Kennung ließe sich der Auftrag später niemandem zuordnen.
        self::assertSame([], $bus->dispatched());
    }

    public function testAForeignAccountModelGivesNoOrder(): void
    {
        $bus = new RecordingBus();

        (new QueuedAuthCodeMailer($bus))->sendAuthCode($this->foreignAccount());

        self::assertSame([], $bus->dispatched());
    }

    private function user(int $id): User
    {
        $user = new User('post@example.org', 'Konto', 'de', 'Europe/Berlin', $this->moment());

        $identifier = new \ReflectionProperty(User::class, 'id');
        $identifier->setValue($user, $id);

        return $user;
    }

    private function foreignAccount(): TwoFactorInterface
    {
        return new class implements TwoFactorInterface {
            public function isEmailAuthEnabled(): bool
            {
                return true;
            }

            public function getEmailAuthRecipient(): string
            {
                return 'fremd@example.org';
            }

            public function getEmailAuthCode(): string
            {
                return '123456';
            }

            public function setEmailAuthCode(string $authCode): void
            {
            }
        };
    }

    private function moment(): \DateTimeImmutable
    {
        return new \DateTimeImmutable('2026-08-30T09:00:00+00:00');
    }
}
