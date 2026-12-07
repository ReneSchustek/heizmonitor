<?php

declare(strict_types=1);

namespace App\Tests\Unit\Service;

use App\Enum\DetectionStage;
use App\Enum\MeasurementMetric;
use App\Service\HeatingDetector;
use App\ValueObject\DetectedInterval;
use App\ValueObject\DetectionOptions;
use App\ValueObject\MeasurementPoint;
use PHPUnit\Framework\TestCase;

/**
 * Die Erkennung der Heizintervalle.
 *
 * Die kritischste Stelle der ganzen Analyse. Ein systematischer Fehler hier verfälscht
 * jede spätere Auswertung — die Heizaktivität, den Vergleich mit der Abrechnung, die
 * Hochrechnung — und fällt dabei nicht auf, weil das Ergebnis plausibel aussieht.
 *
 * Geprüft wird deshalb gegen von Hand aufgeschriebene Reihen: Jede Stufe im Normalfall,
 * mit zu kurzem Ausschlag, mit kleiner und mit großer Lücke.
 */
final class HeatingDetectorTest extends TestCase
{
    private const string DAY = '2026-03-10';

    /** Fünf Minuten Takt, zehn Minuten Mindestdauer, halbe Stunde Lückengrenze. */
    private const int STEP = 5;

    // Stufe 1: gemeldeter Heizzustand.

    public function testAReportedHeatingStateOpensAndClosesTheInterval(): void
    {
        $intervals = $this->detect($this->series('08:00', [
            ['heating' => 0.0],
            ['heating' => 1.0],
            ['heating' => 1.0],
            ['heating' => 1.0],
            ['heating' => 0.0],
        ]));

        self::assertCount(1, $intervals);
        self::assertSame(DetectionStage::Reported, $intervals[0]->stage);
        self::assertSame('08:05', $this->time($intervals[0]->startedAt));
        self::assertSame('08:20', $this->time($intervals[0]->endedAt));
        self::assertSame(900, $intervals[0]->seconds());
    }

    public function testAReportedStateShorterThanTheMinimumIsNoInterval(): void
    {
        $intervals = $this->detect($this->series('08:00', [
            ['heating' => 0.0],
            ['heating' => 1.0],
            ['heating' => 0.0],
            ['heating' => 0.0],
        ]));

        // Fünf Minuten bei zehn Minuten Mindestdauer: ein Ausschlag, kein Heizvorgang.
        self::assertSame([], $intervals);
    }

    public function testASmallGapDoesNotSplitAReportedInterval(): void
    {
        $intervals = $this->detect([
            $this->point('08:00', ['heating' => 1.0]),
            $this->point('08:05', ['heating' => 1.0]),
            // Zwanzig Minuten Lücke — unter der Grenze von dreißig.
            $this->point('08:25', ['heating' => 1.0]),
            $this->point('08:30', ['heating' => 0.0]),
        ]);

        self::assertCount(1, $intervals);
        self::assertSame(1800, $intervals[0]->seconds());
        self::assertFalse($intervals[0]->interrupted);
    }

    public function testALargeGapEndsTheIntervalWithTheNote(): void
    {
        $intervals = $this->detect([
            $this->point('08:00', ['heating' => 1.0]),
            $this->point('08:15', ['heating' => 1.0]),
            // Zwei Stunden ohne Werte: Ein durchgehendes Intervall wäre eine Behauptung.
            $this->point('10:15', ['heating' => 1.0]),
            $this->point('10:30', ['heating' => 0.0]),
        ]);

        self::assertCount(2, $intervals);
        self::assertSame('08:15', $this->time($intervals[0]->endedAt));
        self::assertTrue($intervals[0]->interrupted);
        self::assertSame('10:15', $this->time($intervals[1]->startedAt));
        self::assertFalse($intervals[1]->interrupted);
    }

    // Stufe 2: Ventilstellung.

    public function testAnOpenValveOpensTheInterval(): void
    {
        $intervals = $this->detect($this->series('08:00', [
            ['valve' => 0.0],
            ['valve' => 40.0],
            ['valve' => 60.0],
            ['valve' => 30.0],
            ['valve' => 0.0],
        ]));

        self::assertCount(1, $intervals);
        self::assertSame(DetectionStage::Valve, $intervals[0]->stage);
        self::assertSame('08:05', $this->time($intervals[0]->startedAt));
        self::assertSame('08:20', $this->time($intervals[0]->endedAt));
        self::assertEqualsWithDelta(60.0, $intervals[0]->valveMaximum, 0.001);
        // Mittel über 40, 60 und 30 — nur über das, was während des Heizens gemessen wurde.
        self::assertEqualsWithDelta(43.333, $intervals[0]->valveAverage, 0.001);
    }

    public function testAValveBelowTheThresholdIsNoHeating(): void
    {
        $intervals = $this->detect($this->series('08:00', [
            ['valve' => 5.0],
            ['valve' => 8.0],
            ['valve' => 10.0],
            ['valve' => 2.0],
        ]));

        // Genau auf der Schwelle ist noch kein Überschreiten.
        self::assertSame([], $intervals);
    }

    public function testAShortValveOpeningIsNoInterval(): void
    {
        $intervals = $this->detect($this->series('08:00', [
            ['valve' => 0.0],
            ['valve' => 80.0],
            ['valve' => 0.0],
        ]));

        self::assertSame([], $intervals);
    }

    public function testALargeGapAlsoEndsAValveInterval(): void
    {
        $intervals = $this->detect([
            $this->point('08:00', ['valve' => 50.0]),
            $this->point('08:20', ['valve' => 50.0]),
            $this->point('12:00', ['valve' => 50.0]),
            $this->point('12:20', ['valve' => 0.0]),
        ]);

        self::assertCount(2, $intervals);
        self::assertTrue($intervals[0]->interrupted);
        self::assertFalse($intervals[1]->interrupted);
    }

    // Stufe 3: Vergleich von Ist und Soll.

    public function testATemperatureBelowTheTargetCountsAsHeating(): void
    {
        $intervals = $this->detect($this->series('08:00', [
            ['temperature' => 21.0, 'target' => 21.0],
            ['temperature' => 20.0, 'target' => 21.0],
            ['temperature' => 20.0, 'target' => 21.0],
            ['temperature' => 20.5, 'target' => 21.0],
            ['temperature' => 21.0, 'target' => 21.0],
        ]));

        // So meldet ein Regler in halben Grad: Beim Aufheizen bleibt der Wert stehen, und
        // das Heizen läuft trotzdem durch.
        self::assertCount(1, $intervals);
        self::assertSame(DetectionStage::Comparison, $intervals[0]->stage);
        self::assertSame('08:05', $this->time($intervals[0]->startedAt));
        self::assertSame('08:20', $this->time($intervals[0]->endedAt));
    }

    public function testPreheatingBeforeASwitchPointCountsAsHeating(): void
    {
        $intervals = $this->detect($this->series('06:00', [
            ['temperature' => 18.0, 'target' => 16.0, 'preheat' => 0.0],
            ['temperature' => 18.0, 'target' => 16.0, 'preheat' => 1.0],
            ['temperature' => 18.5, 'target' => 16.0, 'preheat' => 1.0],
            ['temperature' => 19.0, 'target' => 16.0, 'preheat' => 1.0],
            ['temperature' => 21.0, 'target' => 21.0, 'preheat' => 0.0],
        ]));

        // Bis zum Schaltpunkt steht der alte Sollwert da, und Ist liegt darüber. Geheizt wird
        // trotzdem, und so meldet es der Regler.
        self::assertCount(1, $intervals);
        self::assertSame(DetectionStage::Comparison, $intervals[0]->stage);
        self::assertSame('06:05', $this->time($intervals[0]->startedAt));
        self::assertSame('06:20', $this->time($intervals[0]->endedAt));
    }

    public function testARegulatorBelowItsTargetHeatsEvenWhileTheRoomCools(): void
    {
        $intervals = $this->detect($this->series('08:00', [
            ['temperature' => 16.0, 'target' => 21.0],
            ['temperature' => 15.9, 'target' => 21.0],
            ['temperature' => 15.8, 'target' => 21.0],
            ['temperature' => 15.7, 'target' => 21.0],
        ]));

        // Der Regler misst selbst und öffnet unter seinem Sollwert. Fällt die Temperatur
        // trotzdem, reicht die Wärme nicht; geheizt wird dennoch.
        self::assertCount(1, $intervals);
        self::assertNull($intervals[0]->endedAt);
    }

    public function testAtTheTargetNothingIsAssumed(): void
    {
        $intervals = $this->detect($this->series('08:00', [
            ['temperature' => 20.9, 'target' => 21.0],
            ['temperature' => 21.0, 'target' => 21.0],
            ['temperature' => 21.1, 'target' => 21.0],
            ['temperature' => 21.2, 'target' => 21.0],
        ]));

        // Ein Zehntel unter dem Sollwert liegt innerhalb der Hysterese von drei Zehnteln.
        self::assertSame([], $intervals);
    }

    public function testAShortDipBelowTheTargetIsNoInterval(): void
    {
        $intervals = $this->detect($this->series('08:00', [
            ['temperature' => 21.0, 'target' => 21.0],
            ['temperature' => 20.5, 'target' => 21.0],
            ['temperature' => 21.0, 'target' => 21.0],
            ['temperature' => 21.0, 'target' => 21.0],
        ]));

        // Fünf Minuten unter Soll erreichen die Mindestdauer von zehn nicht.
        self::assertSame([], $intervals);
    }

    public function testALargeGapAlsoEndsAComparisonInterval(): void
    {
        $intervals = $this->detect([
            $this->point('08:00', ['temperature' => 18.0, 'target' => 21.0]),
            $this->point('08:05', ['temperature' => 18.4, 'target' => 21.0]),
            $this->point('08:20', ['temperature' => 18.8, 'target' => 21.0]),
            $this->point('11:00', ['temperature' => 19.5, 'target' => 21.0]),
            $this->point('11:15', ['temperature' => 19.9, 'target' => 21.0]),
            $this->point('11:30', ['temperature' => 21.0, 'target' => 21.0]),
        ]);

        self::assertCount(2, $intervals);
        self::assertTrue($intervals[0]->interrupted);
        self::assertSame('08:20', $this->time($intervals[0]->endedAt));
        // Nach der Lücke beginnt ein neues Intervall; über die Lücke hinweg wird nichts behauptet.
        self::assertSame('11:00', $this->time($intervals[1]->startedAt));
        self::assertSame('11:30', $this->time($intervals[1]->endedAt));
    }

    // Stufenwahl, laufende Intervalle und Wiederholbarkeit.

    public function testTheStrongestAvailableStageWins(): void
    {
        $points = $this->series('08:00', [
            ['heating' => 0.0, 'valve' => 90.0, 'temperature' => 18.0, 'target' => 21.0],
            ['heating' => 0.0, 'valve' => 90.0, 'temperature' => 18.5, 'target' => 21.0],
            ['heating' => 0.0, 'valve' => 90.0, 'temperature' => 19.0, 'target' => 21.0],
        ]);

        // Das Gerät sagt selbst, dass es nicht heizt. Ventil und Temperatur sagen etwas
        // anderes — die Meldung des Geräts schlägt beide.
        self::assertSame([], $this->detect($points));
    }

    public function testWithoutAnythingToGoOnNoIntervalIsInvented(): void
    {
        $intervals = $this->detect($this->series('08:00', [
            ['battery' => 90.0],
            ['battery' => 89.0],
        ]));

        self::assertSame([], $intervals);
    }

    public function testAnIntervalStillRunningAtTheEndHasNoEnd(): void
    {
        $intervals = $this->detect($this->series('08:00', [
            ['valve' => 0.0],
            ['valve' => 50.0],
            ['valve' => 60.0],
            ['valve' => 55.0],
        ]));

        self::assertCount(1, $intervals);
        self::assertTrue($intervals[0]->isRunning());
        self::assertNull($intervals[0]->seconds());
    }

    public function testTheSameSeriesAlwaysYieldsTheSameIntervals(): void
    {
        $points = $this->series('08:00', [
            ['valve' => 0.0],
            ['valve' => 40.0],
            ['valve' => 60.0],
            ['valve' => 0.0],
            ['valve' => 70.0],
            ['valve' => 70.0],
            ['valve' => 70.0],
            ['valve' => 0.0],
        ]);

        self::assertEquals($this->detect($points), $this->detect($points));
    }

    public function testTheTemperatureAtStartAndEndAndTheTargetAreKept(): void
    {
        $intervals = $this->detect($this->series('08:00', [
            ['valve' => 0.0, 'temperature' => 18.0, 'target' => 21.0],
            ['valve' => 50.0, 'temperature' => 18.2, 'target' => 21.0],
            ['valve' => 50.0, 'temperature' => 19.0, 'target' => 22.0],
            ['valve' => 50.0, 'temperature' => 19.6, 'target' => 21.0],
            ['valve' => 0.0, 'temperature' => 19.8, 'target' => 21.0],
        ]));

        self::assertCount(1, $intervals);
        self::assertEqualsWithDelta(18.2, $intervals[0]->temperatureStart, 0.001);
        self::assertEqualsWithDelta(19.6, $intervals[0]->temperatureEnd, 0.001);
        // Mittel über die Sollwerte während des Heizens: 21, 22, 21.
        self::assertEqualsWithDelta(21.333, $intervals[0]->targetAverage, 0.001);
    }

    public function testTwoIntervalsInADayStayApart(): void
    {
        $intervals = $this->detect($this->series('06:00', [
            ['valve' => 60.0],
            ['valve' => 60.0],
            ['valve' => 60.0],
            ['valve' => 0.0],
            ['valve' => 0.0],
            ['valve' => 0.0],
            ['valve' => 80.0],
            ['valve' => 80.0],
            ['valve' => 80.0],
            ['valve' => 0.0],
        ]));

        self::assertCount(2, $intervals);
        self::assertSame('06:00', $this->time($intervals[0]->startedAt));
        self::assertSame('06:15', $this->time($intervals[0]->endedAt));
        self::assertSame('06:30', $this->time($intervals[1]->startedAt));
        self::assertSame('06:45', $this->time($intervals[1]->endedAt));
    }

    public function testAnIntervalAcrossTheAutumnClockChangeCountsTheHourTwice(): void
    {
        // 01:30 bis 03:30 Uhr auf der Wanduhr, aber drei Stunden gelebte Zeit.
        self::assertSame(10800, $this->heatedSecondsBetween('2026-10-24T23:30:00Z', '2026-10-25T02:30:00Z'));
    }

    public function testAnIntervalAcrossTheSpringClockChangeLeavesOutTheMissingHour(): void
    {
        // 01:30 bis 03:30 Uhr auf der Wanduhr, aber nur eine Stunde gelebte Zeit.
        self::assertSame(3600, $this->heatedSecondsBetween('2026-03-29T00:30:00Z', '2026-03-29T01:30:00Z'));
    }

    private function heatedSecondsBetween(string $start, string $end): ?int
    {
        $berlin = new \DateTimeZone('Europe/Berlin');
        $moment = new \DateTimeImmutable($start);
        $last = new \DateTimeImmutable($end);
        $points = [];

        // Die Schritte in UTC: In Ortszeit überspringt PHP die wiederholte Stunde im Herbst.
        for (; $moment < $last; $moment = $moment->modify(\sprintf('+%d minutes', self::STEP))) {
            $points[] = new MeasurementPoint($moment->setTimezone($berlin), ['heating' => 1.0]);
        }

        $points[] = new MeasurementPoint($last->setTimezone($berlin), ['heating' => 0.0]);
        $intervals = $this->detect($points);
        self::assertCount(1, $intervals);

        return $intervals[0]->seconds();
    }

    /**
     * @param list<MeasurementPoint> $points
     *
     * @return list<DetectedInterval>
     */
    private function detect(array $points): array
    {
        return (new HeatingDetector())->detect($points, new DetectionOptions());
    }

    /**
     * Eine Reihe im festen Takt — so wie die Abfrage sie schreibt.
     *
     * @param list<array<string, float>> $values
     *
     * @return list<MeasurementPoint>
     */
    private function series(string $start, array $values): array
    {
        $moment = $this->moment($start);
        $points = [];

        foreach ($values as $index => $value) {
            $points[] = new MeasurementPoint($moment->modify(\sprintf('+%d minutes', $index * self::STEP)), $value);
        }

        return $points;
    }

    /**
     * @param array<string, float> $values
     */
    private function point(string $time, array $values): MeasurementPoint
    {
        return new MeasurementPoint($this->moment($time), $values);
    }

    private function moment(string $time): \DateTimeImmutable
    {
        return new \DateTimeImmutable(self::DAY.' '.$time.':00', new \DateTimeZone('Europe/Berlin'));
    }

    private function time(?\DateTimeImmutable $moment): ?string
    {
        return $moment?->setTimezone(new \DateTimeZone('Europe/Berlin'))->format('H:i');
    }

    public function testEveryMetricNameUsedHereExists(): void
    {
        // Die Reihen oben schreiben die Metriken als Zeichenkette. Läuft ein Name weg,
        // prüfte der ganze Test danach nichts mehr.
        foreach (['heating', 'valve', 'temperature', 'target', 'preheat', 'battery'] as $metric) {
            self::assertInstanceOf(MeasurementMetric::class, MeasurementMetric::from($metric));
        }
    }
}
