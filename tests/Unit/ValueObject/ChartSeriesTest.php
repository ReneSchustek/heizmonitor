<?php

declare(strict_types=1);

namespace App\Tests\Unit\ValueObject;

use App\ValueObject\ChartPoint;
use App\ValueObject\ChartSeries;
use PHPUnit\Framework\TestCase;

/**
 * Eine Linie des Verlaufs — und was von ihr zu sehen ist.
 *
 * Eine Prüfung, die nur nach dem Element fragt, sieht das hier nicht. Ein `polyline`
 * mit einem einzigen Punkt steht im Baum und zeichnet nichts; eine Gerade zwischen zwei
 * Sollwerten steht ebenso da und behauptet ein langsames Drehen am Regler.
 */
final class ChartSeriesTest extends TestCase
{
    public function testAMeasuredLineRunsFromPointToPoint(): void
    {
        $series = new ChartSeries('Thermostat', 'temperature', 1, [[
            $this->point(0.0, 80.0),
            $this->point(500.0, 40.0),
        ]]);

        self::assertSame(['0.00,80.00 500.00,40.00'], $series->paths());
    }

    public function testAHeldValueIsDrawnAsAStaircase(): void
    {
        // Zwischen zwei Sollwerten wurde nichts verstellt. Die Schräge dazwischen wäre eine
        // Behauptung über eine Bewegung, die niemand gemacht hat.
        $series = new ChartSeries('Thermostat', 'target', 1, [[
            $this->point(0.0, 80.0),
            $this->point(400.0, 40.0),
        ]], held: true, holdWidth: 100.0);

        self::assertSame(['0.00,80.00 400.00,80.00 400.00,40.00 500.00,40.00'], $series->paths());
    }

    public function testAHeldValueStopsWhereItsOwnTactEnds(): void
    {
        // Der letzte Sollwert gilt noch so lange, wie die Reihe ihren Takt hat — und nicht
        // bis zum Rand des Bildes. Eine Waagerechte über einen Monat behauptete eine Anlage,
        // die noch meldet.
        $series = new ChartSeries('Thermostat', 'target', 1, [[$this->point(100.0, 50.0)]], held: true, holdWidth: 60.0);

        self::assertSame(['100.00,50.00 160.00,50.00'], $series->paths());
    }

    public function testAHeldValueNeverRunsPastTheEdgeOfTheDrawing(): void
    {
        $series = new ChartSeries('Thermostat', 'target', 1, [[$this->point(980.0, 50.0)]], held: true, holdWidth: 200.0);

        self::assertSame(['980.00,50.00 1000.00,50.00'], $series->paths());
    }

    public function testASingleMeasuredPointIsDrawnAsAPoint(): void
    {
        // Ein Abschnitt aus einem Punkt ergibt als Linie nichts Sichtbares. Ohne den
        // doppelten Punkt stünde eine Reihe, die im Zeitraum einmal gemeldet hat, in der
        // Legende und nicht im Bild.
        $series = new ChartSeries('Wetterdienst', 'outside', 1, [[$this->point(250.0, 70.0)]]);

        self::assertSame(['250.00,70.00 250.00,70.00'], $series->paths());
    }

    public function testEverySegmentIsDrawnForItself(): void
    {
        // Die Lücke bleibt eine Lücke: Zwischen zwei Abschnitten wird nicht gezeichnet.
        $series = new ChartSeries('Thermostat', 'temperature', 1, [
            [$this->point(0.0, 80.0), $this->point(100.0, 70.0)],
            [$this->point(600.0, 60.0), $this->point(700.0, 50.0)],
        ]);

        self::assertCount(2, $series->paths());
        self::assertSame('600.00,60.00 700.00,50.00', $series->paths()[1]);
    }

    private function point(float $x, float $y): ChartPoint
    {
        return new ChartPoint(new \DateTimeImmutable('2026-01-15 12:00:00'), 21.0, $x, $y);
    }
}
