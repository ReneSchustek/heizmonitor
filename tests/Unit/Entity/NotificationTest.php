<?php

declare(strict_types=1);

namespace App\Tests\Unit\Entity;

use App\Entity\Notification;
use App\Entity\NotificationChannel;
use App\Entity\Property;
use App\Enum\NotificationChannelKind;
use App\Enum\NotificationState;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * Eine Nachricht auf ihrem Weg nach draußen.
 *
 * Zurückgestellt heißt nicht verworfen. Eine Nachricht mit späterem frühesten Versand
 * ist offen und geht danach hinaus; eine verlorene Nachricht ist schlimmer als eine späte.
 *
 * Gescheitert ist ein Zustand, kein Ende. Sie bleibt sichtbar und lässt sich erneut in
 * die Schlange stellen.
 */
#[CoversClass(Notification::class)]
#[CoversClass(NotificationChannel::class)]
#[CoversClass(NotificationState::class)]
final class NotificationTest extends TestCase
{
    public function testAFreshNotificationIsDueAtOnce(): void
    {
        $notification = $this->notification();

        self::assertSame(NotificationState::Pending, $notification->getState());
        self::assertTrue($notification->isDue($this->moment()));
        self::assertSame(1, $notification->getFindings());
        self::assertEquals($this->moment(), $notification->getCreatedAt());
        self::assertNotSame('', $notification->getFingerprint());
        // Von Hand ausgelöst: Ohne Regel ist sie trotzdem eine vollständige Nachricht.
        self::assertNull($notification->getRule());
        self::assertNull($notification->getId());
    }

    public function testADeferredNotificationIsNotDueYetButStaysOpen(): void
    {
        $notification = $this->notification();
        $notification->deferTo($this->moment('+2 hours'));

        self::assertFalse($notification->isDue($this->moment()));
        self::assertTrue($notification->isDue($this->moment('+3 hours')));
        self::assertTrue($notification->getState()->isOpen());
    }

    public function testASentNotificationIsNoLongerDue(): void
    {
        $notification = $this->notification();
        $notification->sending();
        $notification->sent($this->moment());

        self::assertSame(NotificationState::Sent, $notification->getState());
        self::assertFalse($notification->isDue($this->moment('+1 day')));
        self::assertNotNull($notification->getSentAt());
        self::assertSame(1, $notification->getAttempts());
    }

    public function testAFailureThatWillBeRetriedStaysOpen(): void
    {
        $notification = $this->notification();
        $notification->sending();
        $notification->failed('Der Server antwortet nicht.', true, $this->moment('+5 minutes'));

        self::assertSame(NotificationState::Pending, $notification->getState());
        self::assertFalse($notification->isDue($this->moment()));
        self::assertTrue($notification->isDue($this->moment('+6 minutes')));
        self::assertSame('Der Server antwortet nicht.', $notification->getLastError());
    }

    public function testAFinalFailureStaysVisibleAndCanBeSentAgain(): void
    {
        $notification = $this->notification();
        $notification->sending();
        $notification->failed('Der Schlüssel wurde abgelehnt.', false);

        self::assertSame(NotificationState::Failed, $notification->getState());
        self::assertFalse($notification->getState()->isOpen());

        $notification->retry($this->moment('+1 hour'));

        self::assertSame(NotificationState::Pending, $notification->getState());
        self::assertNull($notification->getLastError());
        self::assertTrue($notification->isDue($this->moment('+2 hours')));
    }

    public function testSeveralFindingsGoIntoOneNotification(): void
    {
        $notification = $this->notification();
        $notification->absorb('Zwei Hinweise', "Erster\nZweiter", 'zweiter');

        self::assertSame(2, $notification->getFindings());
        self::assertSame('Zwei Hinweise', $notification->getSubject());
        self::assertStringContainsString('Zweiter', $notification->getBody());
    }

    public function testAChannelKnowsWhetherItLastCarried(): void
    {
        $channel = $this->channel();

        self::assertFalse($channel->isTroubled());
        self::assertFalse($channel->hasSecret());

        $channel->failed($this->moment(), 'Nicht erreichbar.');

        self::assertTrue($channel->isTroubled());
        self::assertSame('Nicht erreichbar.', $channel->getLastError());

        $channel->succeeded($this->moment('+1 minute'));

        self::assertFalse($channel->isTroubled());
        self::assertNull($channel->getLastError());

        $channel->setName('Anderes Postfach');
        $channel->setEndpoint('https://kein.postfach.example');

        self::assertSame('Anderes Postfach', $channel->getName());
        self::assertSame('https://kein.postfach.example', $channel->getEndpoint());
    }

    public function testAnEmptySecretIsNoSecret(): void
    {
        $channel = $this->channel();
        $channel->setSecret('   ');

        self::assertNull($channel->getSecret());

        $channel->setSecret('geheim');

        self::assertSame('geheim', $channel->getSecret());
    }

    private function notification(): Notification
    {
        return new Notification(
            $this->property(),
            $this->channel(),
            'Heizmonitor: Bad — Gerät nicht erreichbar',
            'Thermostat Bad meldet sich seit 120 Minuten nicht.',
            str_repeat('a', 64),
            $this->moment(),
        );
    }

    private function channel(): NotificationChannel
    {
        return new NotificationChannel($this->property(), 'Postfach', NotificationChannelKind::Mail);
    }

    private function property(): Property
    {
        return new Property('Haus', 'Europe/Berlin', 'EUR', new \DateTimeImmutable('2026-01-01 00:00:00'));
    }

    private function moment(string $modify = ''): \DateTimeImmutable
    {
        $moment = new \DateTimeImmutable('2026-02-10 14:00:00');

        return '' === $modify ? $moment : $moment->modify($modify);
    }
}
