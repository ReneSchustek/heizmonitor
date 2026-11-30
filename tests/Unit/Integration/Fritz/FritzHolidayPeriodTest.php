<?php

declare(strict_types=1);

namespace App\Tests\Unit\Integration\Fritz;

use App\Integration\Fritz\FritzHolidayPeriod;
use PHPUnit\Framework\TestCase;

/**
 * Die Schreibweise der Box für einen Urlaubszeitraum.
 *
 * Minuten seit Jahresbeginn klingen harmlos. Drei Stellen sind es nicht: der 29. Februar,
 * den die Box immer mitzählt, der Jahreswechsel und das Runden auf volle Stunden.
 */
final class FritzHolidayPeriodTest extends TestCase
{
    public function testMinutesCountFromTheStartOfTheYear(): void
    {
        $period = FritzHolidayPeriod::between($this->at('2026-01-01 00:00'), $this->at('2026-01-02 02:00'));

        self::assertNotNull($period);
        self::assertSame(0, $period->startTime);
        self::assertSame(1440 + 120, $period->endTime);
    }

    public function testTheTwentyNinthOfFebruaryAlwaysCounts(): void
    {
        // 2026 ist kein Schaltjahr; die Box zählt trotzdem 60 Tage vor dem 1. März.
        $period = FritzHolidayPeriod::between($this->at('2026-03-02 09:00'), $this->at('2026-03-09 10:00'));

        self::assertNotNull($period);
        self::assertSame(61 * 1440 + 9 * 60, $period->startTime);
        self::assertSame(68 * 1440 + 10 * 60, $period->endTime);
    }

    public function testItRoundsInwardsToFullHours(): void
    {
        // Wer um 7:30 Uhr geht, hat bis 8 Uhr noch warm; wer um 18:30 Uhr kommt, findet die
        // Wohnung ab 18 Uhr wieder im eigenen Zeitplan der Box.
        $period = FritzHolidayPeriod::between($this->at('2026-01-05 07:30'), $this->at('2026-01-06 18:30'));

        self::assertNotNull($period);
        self::assertSame(4 * 1440 + 8 * 60, $period->startTime);
        self::assertSame(5 * 1440 + 18 * 60, $period->endTime);
    }

    public function testAPeriodOverTheTurnOfTheYearEndsBeforeItStarts(): void
    {
        $period = FritzHolidayPeriod::between($this->at('2026-12-27 10:00'), $this->at('2027-01-03 10:00'));

        self::assertNotNull($period);
        self::assertSame(361 * 1440 + 600, $period->startTime);
        self::assertSame(2 * 1440 + 600, $period->endTime);
        self::assertGreaterThan($period->endTime, $period->startTime);
    }

    public function testLessThanAFullHourLeavesNoPeriod(): void
    {
        self::assertNull(FritzHolidayPeriod::between($this->at('2026-01-05 10:15'), $this->at('2026-01-05 10:50')));
    }

    public function testAYearOrMoreIsNotUnambiguous(): void
    {
        // Ohne Jahreszahl fielen Beginn und Ende aufeinander.
        self::assertNull(FritzHolidayPeriod::between($this->at('2026-01-05 10:00'), $this->at('2027-01-05 10:00')));
        self::assertNotNull(FritzHolidayPeriod::between($this->at('2026-01-05 10:00'), $this->at('2027-01-05 09:00')));
    }

    public function testItRecognisesItselfInTheAnswerOfTheBox(): void
    {
        $ours = FritzHolidayPeriod::between($this->at('2026-03-02 09:00'), $this->at('2026-03-09 10:00'));
        $reported = FritzHolidayPeriod::fromBox(['startTime' => 88380, 'endTime' => 98520, 'deleteAfterEndActive' => false]);

        self::assertNotNull($ours);
        self::assertNotNull($reported);
        self::assertTrue($ours->equals($reported));
        self::assertNull(FritzHolidayPeriod::fromBox(['startTime' => '88380']));
    }

    private function at(string $local): \DateTimeImmutable
    {
        return new \DateTimeImmutable($local, new \DateTimeZone('Europe/Berlin'));
    }
}
