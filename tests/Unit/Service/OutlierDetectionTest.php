<?php

declare(strict_types=1);

namespace App\Tests\Unit\Service;

use App\Entity\Property;
use App\Entity\Room;
use App\Entity\Unit;
use App\Enum\MetricSource;
use App\Enum\OutlierKind;
use App\Enum\PeriodPreset;
use App\Service\OutlierDetection;
use App\ValueObject\AnalysisPeriod;
use App\ValueObject\Outlier;
use App\ValueObject\RoomComparison;
use App\ValueObject\RoomMetrics;
use PHPUnit\Framework\TestCase;

/**
 * Welcher Raum aus der Reihe fällt.
 *
 * Die Rechnung entscheidet, was auf der Startseite hervorgehoben wird. Sie muss sich von
 * Hand nachvollziehen lassen — und sie darf keinen Raum melden, der bloß schlecht gemessen
 * wurde.
 */
final class OutlierDetectionTest extends TestCase
{
    /** Ein Messwert alle fünf Minuten über einen Tag; entscheidend ist nur, dass er über null liegt. */
    private const int SAMPLES = 288;

    public function testFindsTheRoomThatHeatsFarLongerThanTheOthers(): void
    {
        // Fünf Räume bei zwei Stunden, einer bei zwanzig. Median 2, Median der absoluten
        // Abweichungen 0, also gilt ersatzweise ihr Mittel: (0+0+0+0+0+18)/6 = 3. Abstand 18/3 = 6.
        $outliers = $this->detect([
            'Wohnzimmer' => 2.0,
            'Küche' => 2.0,
            'Bad' => 20.0,
            'Schlafzimmer' => 2.0,
            'Flur' => 2.0,
            'Büro' => 2.0,
        ]);

        self::assertCount(1, $outliers);
        self::assertSame('Bad', $outliers[0]->room->getName());
        self::assertSame(OutlierKind::HeatingActivity, $outliers[0]->kind);
        self::assertSame(6.0, $outliers[0]->distance);
        self::assertSame(20.0, $outliers[0]->value);
        self::assertSame(2.0, $outliers[0]->median);
        self::assertTrue($outliers[0]->isAbove());
    }

    public function testNamesTheMultipleOfTheMedian(): void
    {
        $outliers = $this->detect([
            'Wohnzimmer' => 2.0,
            'Küche' => 2.0,
            'Bad' => 20.0,
            'Schlafzimmer' => 2.0,
            'Flur' => 2.0,
            'Büro' => 2.0,
        ]);

        self::assertSame(10.0, $outliers[0]->multiple());
    }

    public function testLeavesRoomsThatOnlyDifferSlightlyAlone(): void
    {
        // Streuung ohne Ausreißer: Der weiteste Abstand liegt unter dem Dreifachen der
        // Vergleichsabweichung.
        self::assertSame([], $this->detect([
            'Wohnzimmer' => 4.0,
            'Küche' => 3.0,
            'Bad' => 5.0,
            'Schlafzimmer' => 2.0,
            'Flur' => 3.5,
            'Büro' => 4.5,
        ]));
    }

    public function testDoesNotCompareFewerThanFourRooms(): void
    {
        // Ein Median aus drei Zahlen findet keinen Ausreißer, er erklärt einen zum Ausreißer.
        self::assertSame([], $this->detect([
            'Wohnzimmer' => 2.0,
            'Küche' => 2.0,
            'Bad' => 20.0,
        ]));
    }

    public function testIgnoresRoomsWithAHalfEmptyPeriod(): void
    {
        // Der auffällige Raum hat nur die halbe Woche gemeldet: Das ist eine Datenlücke und
        // kein Verhalten. Damit bleiben fünf vergleichbare Räume — und kein Ausreißer.
        $comparisons = [
            $this->comparison('Wohnzimmer', 2.0),
            $this->comparison('Küche', 2.0),
            $this->comparison('Bad', 20.0, days: 3),
            $this->comparison('Schlafzimmer', 2.0),
            $this->comparison('Flur', 2.0),
            $this->comparison('Büro', 2.0),
        ];

        self::assertSame([], (new OutlierDetection())->in($comparisons));
    }

    public function testIgnoresRoomsWithoutAnyMeasurement(): void
    {
        $comparisons = [
            $this->comparison('Wohnzimmer', 2.0),
            $this->comparison('Küche', 2.0),
            $this->comparison('Bad', 20.0, samples: 0),
            $this->comparison('Schlafzimmer', 2.0),
            $this->comparison('Flur', 2.0),
            $this->comparison('Büro', 2.0),
        ];

        self::assertSame([], (new OutlierDetection())->in($comparisons));
    }

    public function testFindsNothingWhenEveryRoomBehavesTheSame(): void
    {
        // Ohne Streuung gibt es keinen Maßstab, an dem sich ein Abstand messen ließe.
        self::assertSame([], $this->detect([
            'Wohnzimmer' => 3.0,
            'Küche' => 3.0,
            'Bad' => 3.0,
            'Schlafzimmer' => 3.0,
            'Flur' => 3.0,
        ]));
    }

    public function testFindsTheColdRoomAmongWarmOnes(): void
    {
        $comparisons = [
            $this->comparison('Wohnzimmer', 2.0, temperature: 21.0),
            $this->comparison('Küche', 2.0, temperature: 21.2),
            $this->comparison('Bad', 2.0, temperature: 21.1),
            $this->comparison('Schlafzimmer', 2.0, temperature: 20.9),
            $this->comparison('Flur', 2.0, temperature: 12.0),
        ];

        $outliers = array_values(array_filter(
            (new OutlierDetection())->in($comparisons),
            static fn (Outlier $outlier): bool => OutlierKind::Temperature === $outlier->kind,
        ));

        self::assertCount(1, $outliers);
        self::assertSame('Flur', $outliers[0]->room->getName());
        self::assertFalse($outliers[0]->isAbove());
        // Bei Temperaturen ist ein Vielfaches keine Aussage: Der Nullpunkt der Skala ist
        // willkürlich gesetzt.
        self::assertNull($outliers[0]->multiple());
    }

    public function testSortsTheMostConspicuousFirst(): void
    {
        $comparisons = [
            $this->comparison('Wohnzimmer', 2.0, temperature: 21.0),
            $this->comparison('Küche', 2.0, temperature: 21.2),
            $this->comparison('Bad', 20.0, temperature: 21.1),
            $this->comparison('Schlafzimmer', 2.0, temperature: 20.9),
            $this->comparison('Flur', 2.0, temperature: 15.0),
            $this->comparison('Büro', 2.0, temperature: 21.0),
        ];

        $outliers = (new OutlierDetection())->in($comparisons);

        self::assertGreaterThan(1, \count($outliers));
        self::assertGreaterThanOrEqual($outliers[1]->distance, $outliers[0]->distance);
    }

    public function testCarriesTheOwnComparisonWithTheObservation(): void
    {
        $comparisons = [
            $this->comparison('Wohnzimmer', 2.0),
            $this->comparison('Küche', 2.0),
            $this->comparison('Bad', 20.0, before: 8.0),
            $this->comparison('Schlafzimmer', 2.0),
            $this->comparison('Flur', 2.0),
            $this->comparison('Büro', 2.0),
        ];

        $outliers = (new OutlierDetection())->in($comparisons);

        self::assertSame(12.0, $outliers[0]->change->absolute());
    }

    /**
     * @param array<string, float> $hours Raum → Heizstunden
     *
     * @return list<Outlier>
     */
    private function detect(array $hours): array
    {
        $comparisons = [];

        foreach ($hours as $name => $value) {
            $comparisons[] = $this->comparison((string) $name, $value);
        }

        return (new OutlierDetection())->in($comparisons);
    }

    private function comparison(
        string $name,
        float $hours,
        ?float $temperature = 21.0,
        int $samples = self::SAMPLES,
        int $days = 7,
        ?float $before = null,
    ): RoomComparison {
        $period = $this->period();

        return new RoomComparison(
            new RoomMetrics(
                $this->room($name),
                $period,
                MetricSource::Aggregate,
                $samples,
                $days,
                $temperature,
                targetAverage: 21.0,
                heatingSeconds: (int) round($hours * 3600),
            ),
            null === $before ? null : new RoomMetrics(
                $this->room($name),
                $period,
                MetricSource::Aggregate,
                $samples,
                $days,
                $temperature,
                targetAverage: 21.0,
                heatingSeconds: (int) round($before * 3600),
            ),
        );
    }

    private function period(): AnalysisPeriod
    {
        $from = new \DateTimeImmutable('2026-01-01 00:00:00', new \DateTimeZone('Europe/Berlin'));

        return new AnalysisPeriod(PeriodPreset::Last7Days, $from, $from->modify('+7 days'));
    }

    private function room(string $name): Room
    {
        $property = new Property('Haus', 'Europe/Berlin', 'EUR', new \DateTimeImmutable('2026-01-01'));

        return new Room(new Unit($property, 'Wohnung'), $name);
    }
}
