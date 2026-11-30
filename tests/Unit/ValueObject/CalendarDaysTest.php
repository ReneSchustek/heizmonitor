<?php

declare(strict_types=1);

namespace App\Tests\Unit\ValueObject;

use App\ValueObject\CalendarDays;
use PHPUnit\Framework\TestCase;

/**
 * Die Zählung der Kalendertage.
 *
 * Feste Daten, kein „heute". Der Fehler, den diese Prüfung festhält, zeigt sich nur, wenn
 * der ausgewertete Zeitraum zufällig über eine Zeitumstellung reicht. Ein Test, der ab
 * „heute" rechnet, legt so etwas erst frei, wenn der Kalender es will.
 */
final class CalendarDaysTest extends TestCase
{
    public function testTenDaysAcrossTheEndOfSummerTimeAreTenAndNotEleven(): void
    {
        // Am 25.10.2026 endet die Sommerzeit; dieser Tag hat fünfundzwanzig Stunden. Eine
        // Division durch 86 400 machte daraus einen elften Tag.
        self::assertSame(10, CalendarDays::between(
            $this->berlin('2026-10-16 00:00:00'),
            $this->berlin('2026-10-26 00:00:00'),
        ));
    }

    public function testTenDaysAcrossTheStartOfSummerTimeAreTenAndNotNine(): void
    {
        // Am 29.03.2026 beginnt die Sommerzeit; dieser Tag hat dreiundzwanzig Stunden.
        self::assertSame(10, CalendarDays::between(
            $this->berlin('2026-03-25 00:00:00'),
            $this->berlin('2026-04-04 00:00:00'),
        ));
    }

    public function testAStartedDayCountsAsAWholeOne(): void
    {
        // Wer von Mitternacht bis Mittag auswertet, hat einen Tag ausgewertet. Die
        // Abdeckung soll das nicht schönrechnen.
        self::assertSame(1, CalendarDays::between(
            $this->berlin('2026-02-03 00:00:00'),
            $this->berlin('2026-02-03 12:00:00'),
        ));

        self::assertSame(11, CalendarDays::between(
            $this->berlin('2026-02-03 00:00:00'),
            $this->berlin('2026-02-13 12:00:00'),
        ));
    }

    public function testAPeriodIsNeverShorterThanADay(): void
    {
        $moment = $this->berlin('2026-02-03 08:00:00');

        self::assertSame(1, CalendarDays::between($moment, $moment));
        // Ein Ende vor dem Beginn ist kein Zeitraum, sondern ein Eingabefehler.
        self::assertSame(1, CalendarDays::between($moment, $moment->modify('-3 days')));
    }

    public function testAWholeYearIsCountedOverBothChanges(): void
    {
        self::assertSame(365, CalendarDays::between(
            $this->berlin('2025-12-01 00:00:00'),
            $this->berlin('2026-12-01 00:00:00'),
        ));
    }

    private function berlin(string $moment): \DateTimeImmutable
    {
        return new \DateTimeImmutable($moment, new \DateTimeZone('Europe/Berlin'));
    }
}
