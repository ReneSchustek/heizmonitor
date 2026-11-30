<?php

declare(strict_types=1);

namespace App\ValueObject;

use App\Enum\MeasurementMetric;
use App\Enum\TemperatureSource;

/**
 * Der jüngste gespeicherte Wert eines Geräts für eine Metrik.
 *
 * Er kommt aus der Messreihe und nicht von der Anlage: Die Startseite zeigt, was
 * aufgezeichnet wurde, und befragt kein Gerät.
 */
final readonly class LatestReading
{
    public function __construct(
        public string $device,
        public MeasurementMetric $metric,
        public float $value,
        public \DateTimeImmutable $measuredAt,
        /** Der Takt der Verbindung — er sagt, ab wann ein Wert zu alt ist. */
        public \DateInterval $interval,
        /** Wie das Gerät für die Raumtemperatur zählt. */
        public TemperatureSource $source = TemperatureSource::Other,
    ) {
    }

    public function is(MeasurementMetric $metric): bool
    {
        return $this->metric === $metric;
    }
}
