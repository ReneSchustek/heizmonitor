<?php

declare(strict_types=1);

namespace App\Tests\Unit\Enum;

use App\Entity\Building;
use App\Entity\Property;
use App\Entity\Room;
use App\Entity\Unit;
use App\Enum\AnalysisColumn;
use App\Enum\MetricSource;
use App\Enum\PeriodPreset;
use App\ValueObject\AnalysisPeriod;
use App\ValueObject\RoomComparison;
use App\ValueObject\RoomMetrics;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * Die Ordnung der Auswertungstabelle.
 *
 * Absteigend bei allem, was eine Menge ist. Wer nach Heizdauer sortiert, sucht den Raum
 * mit der längsten; nach Namen dagegen aufsteigend. Eine einheitliche Richtung wäre für die
 * Hälfte der Spalten die falsche.
 *
 * Ein fehlender Messwert ist keine kalte Wohnung. Er gehört ans Ende und nicht an den
 * Anfang einer nach Temperatur geordneten Liste.
 */
#[CoversClass(AnalysisColumn::class)]
final class AnalysisColumnTest extends TestCase
{
    public function testTheRoomOrdersByItsChosenPosition(): void
    {
        $first = $this->comparison('Wohnzimmer', position: 1);
        $second = $this->comparison('Küche', position: 2);

        self::assertLessThan(0, AnalysisColumn::Room->compare($first, $second));
        self::assertSame('ascending', AnalysisColumn::Room->direction());
    }

    public function testTheWarmestRoomComesFirst(): void
    {
        $warm = $this->comparison('Bad', temperature: 23.0);
        $cool = $this->comparison('Flur', temperature: 18.0);

        self::assertLessThan(0, AnalysisColumn::Measured->compare($warm, $cool));
        self::assertSame('descending', AnalysisColumn::Measured->direction());
    }

    public function testARoomWithoutAValueGoesLast(): void
    {
        $known = $this->comparison('Bad', temperature: 18.0);
        $unknown = $this->comparison('Speicher');

        self::assertLessThan(0, AnalysisColumn::Measured->compare($known, $unknown));
        self::assertLessThan(0, AnalysisColumn::Target->compare($this->comparison('Bad', target: 21.0), $unknown));
    }

    public function testTheLargestDeviationComesFirst(): void
    {
        // Die Abweichung ist Ist minus Soll: Der kälteste Raum gegenüber seinem Sollwert
        // steht oben, denn dort ist etwas zu tun.
        $cold = $this->comparison('Bad', temperature: 18.0, target: 22.0);
        $warm = $this->comparison('Flur', temperature: 21.5, target: 22.0);

        self::assertLessThan(0, AnalysisColumn::Deviation->compare($cold, $warm));
    }

    public function testADeviationReadsAscendingLikeItsOrder(): void
    {
        self::assertSame('ascending', AnalysisColumn::Deviation->direction());
    }

    public function testTheLongestHeatingComesFirst(): void
    {
        $long = $this->comparison('Bad', heatingSeconds: 7200);
        $short = $this->comparison('Flur', heatingSeconds: 600);

        self::assertLessThan(0, AnalysisColumn::Heating->compare($long, $short));
    }

    public function testTheBestCoveredRoomComesFirst(): void
    {
        // Die Abdeckung zählt Tage mit Werten, nicht Messpunkte: Ein Tag mit zwölf
        // Punkten ist belegt, ein Tag ohne einen einzigen nicht.
        $dense = $this->comparison('Bad', samples: 288, days: 1);
        $thin = $this->comparison('Flur', samples: 12, days: 0);

        self::assertLessThan(0, AnalysisColumn::Coverage->compare($dense, $thin));
    }

    public function testEveryColumnCarriesItsOwnTranslationKey(): void
    {
        foreach (AnalysisColumn::cases() as $column) {
            self::assertSame('analysis.column.'.$column->value, $column->label());
        }
    }

    private function comparison(
        string $name,
        int $position = 1,
        ?float $temperature = null,
        ?float $target = null,
        int $heatingSeconds = 0,
        int $samples = 0,
        int $days = 0,
    ): RoomComparison {
        $property = new Property('Haus', 'Europe/Berlin', 'EUR', new \DateTimeImmutable('2026-01-01'));
        $room = new Room(new Unit($property, 'Wohnung', new Building($property, 'Haus')), $name, $position);

        $from = new \DateTimeImmutable('2026-03-02 00:00:00', new \DateTimeZone('Europe/Berlin'));
        $period = new AnalysisPeriod(PeriodPreset::Today, $from, $from->modify('+1 day'));

        return new RoomComparison(new RoomMetrics(
            $room,
            $period,
            MetricSource::Raw,
            $samples,
            $days,
            $temperature,
            null,
            null,
            null,
            $target,
            0,
            0,
            $heatingSeconds,
        ));
    }
}
