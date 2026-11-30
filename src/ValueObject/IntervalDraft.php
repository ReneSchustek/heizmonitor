<?php

declare(strict_types=1);

namespace App\ValueObject;

use App\Enum\DetectionStage;
use App\Enum\MeasurementMetric;

/**
 * Ein Heizintervall im Entstehen.
 *
 * Es sammelt, was während des Heizens gemessen wurde, und wird am Ende zu einem
 * `DetectedInterval`. Als einziges Wertobjekt der Anwendung ist es veränderlich — es ist
 * genau dafür da, über eine Messreihe hinweg mitzuwachsen.
 *
 * Gemittelt wird nur über das, was gemeldet wurde. Ein Gerät ohne Ventilrückmeldung
 * bekommt keinen Mittelwert von null, sondern gar keinen.
 */
final class IntervalDraft
{
    private ?float $temperatureStart = null;
    private ?float $temperatureEnd = null;
    private float $targetSum = 0.0;
    private int $targetCount = 0;
    private float $valveSum = 0.0;
    private int $valveCount = 0;
    private ?float $valveMaximum = null;

    public function __construct(
        private readonly \DateTimeImmutable $startedAt,
        private readonly DetectionStage $stage,
    ) {
    }

    public function add(MeasurementPoint $point): void
    {
        $temperature = $point->value(MeasurementMetric::Temperature);

        if (null !== $temperature) {
            $this->temperatureStart ??= $temperature;
            $this->temperatureEnd = $temperature;
        }

        $target = $point->value(MeasurementMetric::Target);

        if (null !== $target) {
            $this->targetSum += $target;
            ++$this->targetCount;
        }

        $valve = $point->value(MeasurementMetric::Valve);

        if (null !== $valve) {
            $this->valveSum += $valve;
            ++$this->valveCount;
            $this->valveMaximum = max($this->valveMaximum ?? $valve, $valve);
        }
    }

    public function finished(\DateTimeImmutable $endedAt, bool $interrupted): DetectedInterval
    {
        return $this->interval($endedAt, $interrupted);
    }

    /**
     * Das Intervall, das noch läuft: ohne Ende, weil es nicht vorbei ist.
     */
    public function running(): DetectedInterval
    {
        return $this->interval(null, false);
    }

    private function interval(?\DateTimeImmutable $endedAt, bool $interrupted): DetectedInterval
    {
        return new DetectedInterval(
            $this->startedAt,
            $endedAt,
            $this->stage,
            0 === $this->targetCount ? null : $this->targetSum / $this->targetCount,
            $this->temperatureStart,
            $this->temperatureEnd,
            0 === $this->valveCount ? null : $this->valveSum / $this->valveCount,
            $this->valveMaximum,
            $interrupted,
        );
    }
}
