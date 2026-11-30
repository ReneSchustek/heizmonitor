<?php

declare(strict_types=1);

namespace App\Tests\Unit\Service;

use App\Port\Dto\ConnectionCheck;
use App\Service\ConnectionRetry;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\MockClock;

/**
 * Die Wiederholung eines gescheiterten Zugriffs.
 *
 * Zwei Aussagen tragen: Ein abgelehntes Kennwort wird nicht wiederholt, und eine
 * Zeitüberschreitung wird mit wachsendem Abstand wiederholt. Ohne die erste sperrt sich
 * die Anwendung selbst aus, ohne die zweite bedrängt sie eine überlastete Anlage.
 */
final class ConnectionRetryTest extends TestCase
{
    public function testASuccessfulAccessIsNotRepeated(): void
    {
        $attempts = 0;

        $check = (new ConnectionRetry(new MockClock()))->run(
            function () use (&$attempts): ConnectionCheck {
                ++$attempts;

                return $this->check(true, false);
            },
            2,
            2,
        );

        self::assertTrue($check->successful);
        self::assertSame(1, $attempts);
    }

    public function testAnAccessThatCannotSucceedIsNotRepeated(): void
    {
        $attempts = 0;

        (new ConnectionRetry(new MockClock()))->run(
            function () use (&$attempts): ConnectionCheck {
                ++$attempts;

                return $this->check(false, false);
            },
            2,
            2,
        );

        self::assertSame(1, $attempts, 'Ein abgelehntes Kennwort wird beim zweiten Mal nicht richtig.');
    }

    public function testARepeatableFailureIsRepeatedUpToTheGivenLimit(): void
    {
        $attempts = 0;

        (new ConnectionRetry(new MockClock()))->run(
            function () use (&$attempts): ConnectionCheck {
                ++$attempts;

                return $this->check(false, true);
            },
            2,
            2,
        );

        self::assertSame(3, $attempts, 'Ein Versuch und zwei Wiederholungen.');
    }

    public function testEachRepetitionWaitsTwiceAsLong(): void
    {
        $clock = new MockClock('2026-01-01 00:00:00');
        $started = $clock->now();

        (new ConnectionRetry($clock))->run(fn (): ConnectionCheck => $this->check(false, true), 2, 2);

        // Zwei und vier Sekunden: Wer sofort nachlegt, verlängert genau den Zustand, der
        // stört.
        self::assertSame(6, $clock->now()->getTimestamp() - $started->getTimestamp());
    }

    public function testTheSecondAttemptCanSucceed(): void
    {
        $attempts = 0;

        $check = (new ConnectionRetry(new MockClock()))->run(
            function () use (&$attempts): ConnectionCheck {
                ++$attempts;

                return $this->check($attempts > 1, true);
            },
            2,
            2,
        );

        self::assertTrue($check->successful);
        self::assertSame(2, $attempts);
    }

    public function testWithoutAllowedRepetitionsItStaysWithOneAttempt(): void
    {
        $attempts = 0;

        (new ConnectionRetry(new MockClock()))->run(
            function () use (&$attempts): ConnectionCheck {
                ++$attempts;

                return $this->check(false, true);
            },
            0,
            2,
        );

        self::assertSame(1, $attempts);
    }

    private function check(bool $successful, bool $retryable): ConnectionCheck
    {
        return new ConnectionCheck($successful, 'connection.test.timeout', new \DateTimeImmutable('2026-03-10 08:00:00'), [], $retryable);
    }
}
