<?php

declare(strict_types=1);

namespace App\ValueObject;

use App\Entity\SmartHomeDevice;
use App\Enum\MeasurementMetric;

/**
 * Was ein Gerät zuletzt gemeldet hat.
 *
 * Je Gerät nur, was es meldet. Ein Thermostat ohne Fensterkontakt hat hier keinen
 * Eintrag dafür — und keinen Strich, der so aussieht, als sei das Fenster zu.
 */
final readonly class DeviceState
{
    /**
     * @param array<string, float> $values je Metrik der jüngste Wert
     */
    public function __construct(
        public SmartHomeDevice $device,
        public array $values = [],
        public ?\DateTimeImmutable $measuredAt = null,
    ) {
    }

    public function has(MeasurementMetric $metric): bool
    {
        return \array_key_exists($metric->value, $this->values);
    }

    public function value(MeasurementMetric $metric): ?float
    {
        return $this->values[$metric->value] ?? null;
    }

    public function temperature(): ?float
    {
        return $this->value(MeasurementMetric::Temperature);
    }

    public function target(): ?float
    {
        return $this->value(MeasurementMetric::Target);
    }

    public function valve(): ?float
    {
        return $this->value(MeasurementMetric::Valve);
    }

    /**
     * Ob das Fenster offen ist. `null` heißt: Das Gerät sagt nichts dazu.
     */
    public function isWindowOpen(): ?bool
    {
        $window = $this->value(MeasurementMetric::Window);

        // Die Messreihe führt das Fenster als 0 oder 1; 0,5 trennt beide.
        return null === $window ? null : $window > 0.5;
    }

    public function hasReading(): bool
    {
        return null !== $this->measuredAt;
    }
}
