<?php

declare(strict_types=1);

namespace App\Tests\Unit\Service;

use App\Service\DegreeDays;
use PHPUnit\Framework\TestCase;

/**
 * Heizgradtage nach VDI 2067.
 *
 * Sie tragen jede wetterbereinigte Aussage der Anwendung. Die Rechnung muss sich von
 * Hand nachvollziehen lassen — mit den Grenzwerten, die danebenstehen.
 *
 * Ein Tag über der Heizgrenze zählt nicht. An einem milden Tag wird nicht geheizt, und
 * ein Grad Unterschied zur Raumtemperatur ist dann kein Heizbedarf.
 */
final class DegreeDaysTest extends TestCase
{
    public function testAColdDayCountsTheDifferenceToTheReference(): void
    {
        // Fünf Grad draußen, zwanzig drinnen: fünfzehn Kelvintage.
        self::assertSame(15.0, DegreeDays::of(5.0, 15.0, 20.0));
    }

    public function testADayAboveTheHeatingLimitCountsNothing(): void
    {
        // Sechzehn Grad liegt über der Heizgrenze — auch wenn es unter zwanzig ist.
        self::assertSame(0.0, DegreeDays::of(16.0, 15.0, 20.0));
    }

    public function testTheHeatingLimitItselfCountsNothing(): void
    {
        // „Unter der Heizgrenze" heißt unter, nicht bis einschließlich.
        self::assertSame(0.0, DegreeDays::of(15.0, 15.0, 20.0));
    }

    public function testJustBelowTheLimitCountsTheFullDifference(): void
    {
        self::assertSame(5.1, DegreeDays::of(14.9, 15.0, 20.0));
    }

    public function testADayWarmerThanTheReferenceIsNeverNegative(): void
    {
        // Eine negative Zahl hieße gekühlt, und das tut hier niemand. Der Fall entsteht
        // erst, wenn jemand die Heizgrenze über die Raumtemperatur setzt.
        self::assertSame(0.0, DegreeDays::of(22.0, 25.0, 20.0));
    }

    public function testAFrostyDayCountsMore(): void
    {
        self::assertSame(28.5, DegreeDays::of(-8.5, 15.0, 20.0));
    }

    public function testOtherLimitsGiveOtherNumbers(): void
    {
        // Genau deshalb stehen die Grenzwerte an jeder Auswertung: Zwei Zahlen aus
        // verschiedenen Einstellungen sind nicht vergleichbar.
        self::assertSame(13.0, DegreeDays::of(5.0, 12.0, 18.0));
        self::assertSame(0.0, DegreeDays::of(13.0, 12.0, 18.0));
    }

    public function testAHandCountedSeriesAddsUp(): void
    {
        // Sieben Tage einer Woche: fünf kalte, zwei milde.
        $means = [-2.0, 0.5, 3.0, 6.5, 9.0, 15.5, 18.0];
        $sum = array_sum(array_map(static fn (float $mean): float => DegreeDays::of($mean, 15.0, 20.0), $means));

        // 22,0 + 19,5 + 17,0 + 13,5 + 11,0 + 0 + 0 = 83,0
        self::assertSame(83.0, $sum);
    }
}
