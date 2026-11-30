<?php

declare(strict_types=1);

namespace App\Service\Anomaly;

use App\Entity\HeatingInterval;
use App\Enum\AnomalyKind;
use App\ValueObject\AnomalyInput;
use App\ValueObject\AnomalyObservation;
use App\ValueObject\RoomTile;

/**
 * Ein Heizintervall, das weit über dem eigenen Mittel dieses Raums liegt.
 *
 * Verglichen wird der Raum mit sich selbst. Ein Bad heizt anders als ein Schlafzimmer;
 * eine gemeinsame Schwelle für beide erzeugte im einen Raum täglich Hinweise und im anderen
 * nie einen.
 *
 * Ohne eigenes Mittel kein Vergleich. In den ersten Tagen einer Messreihe gibt es keines,
 * und eines aus drei Intervallen wäre keine Erfahrung, sondern Zufall.
 */
final readonly class UnusuallyLongIntervalsDetector implements AnomalyDetector
{
    /**
     * Unter so vielen Intervallen ist das Mittel keine Erfahrung.
     *
     * Gewählter Richtwert, nicht gemessen.
     */
    private const int MINIMUM_HISTORY = 10;

    public function kind(): AnomalyKind
    {
        return AnomalyKind::UnusuallyLongIntervals;
    }

    public function detect(AnomalyInput $input): array
    {
        $found = [];

        foreach ($input->tiles as $tile) {
            $observation = $this->check($input, $tile);

            if ($observation instanceof AnomalyObservation) {
                $found[] = $observation;
            }
        }

        return $found;
    }

    private function check(AnomalyInput $input, RoomTile $tile): ?AnomalyObservation
    {
        $roomId = (int) $tile->room->getId();
        $mean = $input->meanMinutes[$roomId] ?? null;
        $intervals = $input->intervalsOf($roomId);

        if (null === $mean || $mean <= 0.0 || \count($intervals) < self::MINIMUM_HISTORY) {
            return null;
        }

        if (!$input->policy->allows($this->kind(), $tile->room)) {
            return null;
        }

        $longest = $this->longestFinished($intervals);
        $threshold = $input->policy->thresholdFor($this->kind(), $tile->room);

        if (!$longest instanceof HeatingInterval) {
            return null;
        }

        $minutes = (int) $longest->getSeconds() / 60;
        $share = $minutes / $mean * 100;

        if ($share < $threshold) {
            return null;
        }

        return new AnomalyObservation(
            $this->kind(),
            $longest->getStartedAt(),
            [
                '%room%' => $tile->room->getName(),
                '%minutes%' => (string) (int) round($minutes),
                '%mean%' => (string) (int) round($mean),
                '%share%' => (string) (int) round($share),
                '%threshold%' => (string) (int) round($threshold),
            ],
            $tile->room,
        );
    }

    /**
     * @param list<HeatingInterval> $intervals
     */
    private function longestFinished(array $intervals): ?HeatingInterval
    {
        $found = null;

        foreach ($intervals as $interval) {
            if ($interval->isRunning() || null === $interval->getSeconds()) {
                continue;
            }

            if (!$found instanceof HeatingInterval || $interval->getSeconds() > (int) $found->getSeconds()) {
                $found = $interval;
            }
        }

        return $found;
    }
}
