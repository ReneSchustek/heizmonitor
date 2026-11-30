<?php

declare(strict_types=1);

namespace App\Benchmarks;

use App\Enum\MeasurementMetric;
use App\Service\HeatingDetector;
use App\ValueObject\DetectionOptions;
use App\ValueObject\MeasurementPoint;
use PhpBench\Attributes\BeforeMethods;
use PhpBench\Attributes\Iterations;
use PhpBench\Attributes\Revs;

/**
 * Die Ableitung der Heizintervalle über ein Jahr eines Geräts.
 *
 * Sie läuft ohne Datenbank und bei jeder Neuberechnung über die ganze Reihe. Ein Jahr im
 * Fünf-Minuten-Takt sind 105.120 Punkte; der Wechsel alle zwei Stunden ergibt viele Intervalle.
 */
#[BeforeMethods('prepare')]
final class HeatingDetectorBench
{
    private const int POINTS = 105_120;

    /** @var list<MeasurementPoint> */
    private array $series = [];

    public function prepare(): void
    {
        $start = new \DateTimeImmutable('2025-01-01 00:00:00 UTC');

        for ($index = 0; $index < self::POINTS; ++$index) {
            $this->series[] = new MeasurementPoint($start->modify(\sprintf('+%d minutes', $index * 5)), [
                MeasurementMetric::Valve->value => 0 === (int) ($index / 24) % 2 ? 40.0 : 0.0,
            ]);
        }
    }

    #[Revs(1)]
    #[Iterations(5)]
    public function benchDetectOverAYear(): void
    {
        // Eine Messung, die nichts findet, wäre blitzschnell und sagte nichts.
        if ([] === (new HeatingDetector())->detect($this->series, new DetectionOptions())) {
            throw new \RuntimeException('Die Reihe hat kein Intervall ergeben.');
        }
    }
}
