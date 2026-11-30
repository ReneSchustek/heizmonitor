<?php

declare(strict_types=1);

namespace App\Port\Dto;

/**
 * Das Wetter eines Tages an einem Ort.
 *
 * Die Herkunft steht dabei: Ein Verbrauch, der gegen eine Außentemperatur gestellt wird,
 * ist nur so belastbar wie die Angabe, woher diese Temperatur kommt.
 */
final readonly class WeatherDay
{
    public function __construct(
        public \DateTimeImmutable $date,
        public float $minimum,
        public float $maximum,
        public float $mean,
        public string $source,
    ) {
    }
}
