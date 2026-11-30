<?php

declare(strict_types=1);

namespace App\Tests\Unit\Service\Demo;

use App\Service\Demo\DemoAiring;
use App\Service\Demo\DemoClimate;
use App\ValueObject\DemoRequest;
use App\ValueObject\DemoRoomProfile;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * Das Wetter und die Unregelmäßigkeiten des Demo-Bestands.
 *
 * Ein Verlauf, kein Rauschen. Januar ist kälter als Juli, nachts ist es kühler als
 * nachmittags. Aus Zufallszahlen käme beides nicht heraus — und an einem Bestand ohne
 * diesen Zusammenhang ließe sich weder eine Gradtagzahl noch eine Auswertung erproben.
 *
 * Dieselbe Frage, dieselbe Antwort. Die Abweichung eines Tages hängt an Startwert und
 * Datum, nicht an einer laufenden Zufallsquelle: Sonst käme es darauf an, in welcher
 * Reihenfolge gefragt wird, und zwei Läufe ergäben zwei Bestände.
 */
#[CoversClass(DemoClimate::class)]
#[CoversClass(DemoAiring::class)]
#[CoversClass(DemoRequest::class)]
#[CoversClass(DemoRoomProfile::class)]
final class DemoClimateTest extends TestCase
{
    /** Ein beliebiger fester Startwert; wichtig ist nur, dass er in allen Fällen derselbe bleibt. */
    private const int SEED = 42;

    public function testWinterIsColderThanSummer(): void
    {
        $climate = new DemoClimate();

        $january = $climate->meanOf(new \DateTimeImmutable('2026-01-20 00:00'), self::SEED);
        $july = $climate->meanOf(new \DateTimeImmutable('2026-07-20 00:00'), self::SEED);

        self::assertLessThan(6.0, $january);
        self::assertGreaterThan(15.0, $july);
    }

    public function testTheNightIsCoolerThanTheAfternoon(): void
    {
        $climate = new DemoClimate();

        $night = $climate->at(new \DateTimeImmutable('2026-03-10 03:00'), self::SEED);
        $afternoon = $climate->at(new \DateTimeImmutable('2026-03-10 15:00'), self::SEED);

        self::assertGreaterThan($night + 5.0, $afternoon);
    }

    public function testTheSameDayAlwaysGivesTheSameWeather(): void
    {
        $climate = new DemoClimate();
        $day = new \DateTimeImmutable('2026-02-14 00:00');

        self::assertSame($climate->meanOf($day, self::SEED), $climate->meanOf($day, self::SEED));
        // Ein anderer Startwert, ein anderes Wetter — sonst wäre der Startwert ohne Wirkung.
        self::assertNotSame($climate->meanOf($day, self::SEED), $climate->meanOf($day, self::SEED + 1));
    }

    public function testTheDayNamesLowestMeanAndHighest(): void
    {
        $values = (new DemoClimate())->dayOf(new \DateTimeImmutable('2026-11-05 00:00'), self::SEED);

        self::assertLessThan($values['mean'], $values['minimum']);
        self::assertGreaterThan($values['mean'], $values['maximum']);
    }

    public function testTheWindowStandsOpenInTheMorningAndNotAllDay(): void
    {
        $airing = new DemoAiring();
        $day = $this->airingDay($airing);

        self::assertTrue($airing->isOpen($day->setTime(7, 15), self::SEED));
        self::assertFalse($airing->isOpen($day->setTime(9, 0), self::SEED));
        self::assertFalse($airing->isOpen($day->setTime(2, 0), self::SEED));
    }

    public function testTheGapCoversThreeDaysOfEveryMonth(): void
    {
        $airing = new DemoAiring();

        self::assertFalse($airing->isMissing(new \DateTimeImmutable('2026-05-11 12:00')));
        self::assertTrue($airing->isMissing(new \DateTimeImmutable('2026-05-12 12:00')));
        self::assertTrue($airing->isMissing(new \DateTimeImmutable('2026-05-14 12:00')));
        self::assertFalse($airing->isMissing(new \DateTimeImmutable('2026-05-15 12:00')));
    }

    public function testTheRequestStartsAtMidnightAndEndsOnTheStep(): void
    {
        $request = DemoRequest::forDays(self::SEED, 5, new \DateTimeImmutable('2026-03-10 14:07:33'));

        self::assertSame('00:00:00', $request->from->format('H:i:s'));
        self::assertSame('2026-03-05', $request->from->format('Y-m-d'));
        // Auf den Takt abgerundet: Ein angebrochener Schritt wäre keiner.
        self::assertSame('14:00:00', $request->until->format('H:i:s'));
        self::assertSame(5, $request->days());
    }

    public function testAYearIsAYear(): void
    {
        $request = DemoRequest::forYears(self::SEED, 1, new \DateTimeImmutable('2026-03-10 00:15:00'));

        self::assertSame('2025-03-10', $request->from->format('Y-m-d'));
        self::assertSame(365, $request->days());
    }

    public function testAtLeastOneYearAndOneDay(): void
    {
        $now = new \DateTimeImmutable('2026-03-10 12:00:00');

        self::assertSame(365, DemoRequest::forYears(self::SEED, 0, $now)->days());
        self::assertSame(1, DemoRequest::forDays(self::SEED, 0, $now)->days());
    }

    public function testATimeSpanThatEndsBeforeItStartsIsRefused(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        new DemoRequest(self::SEED, new \DateTimeImmutable('2026-03-10'), new \DateTimeImmutable('2026-03-09'));
    }

    public function testTheRoomIsWarmByDayAndCoolerAtNight(): void
    {
        $profile = new DemoRoomProfile('Wohnzimmer', 21.5, 18.0, 0.115, 4.6);

        self::assertSame(21.5, $profile->targetAt(12));
        self::assertSame(18.0, $profile->targetAt(3));
        self::assertSame(18.0, $profile->targetAt(23));
    }

    /**
     * Ein Tag, an dem gelüftet wird — welcher, entscheidet das Datum.
     */
    private function airingDay(DemoAiring $airing): \DateTimeImmutable
    {
        $day = new \DateTimeImmutable('2026-03-01 07:15');

        for ($step = 0; $step < 10; ++$step) {
            if ($airing->isOpen($day, self::SEED)) {
                return $day->setTime(0, 0);
            }

            $day = $day->modify('+1 day');
        }

        self::fail('In zehn Tagen wurde nie gelüftet.');
    }
}
