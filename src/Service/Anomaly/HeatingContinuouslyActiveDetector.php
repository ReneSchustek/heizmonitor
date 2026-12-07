<?php

declare(strict_types=1);

namespace App\Service\Anomaly;

use App\Entity\HeatingInterval;
use App\Enum\AnomalyKind;
use App\ValueObject\AnomalyInput;
use App\ValueObject\AnomalyObservation;
use App\ValueObject\RoomTile;

/**
 * Ein Raum, in dem seit Stunden ohne Unterbrechung geheizt wird.
 *
 * Der Hinweis lautet etwa „Bad wurde am 14.01. von 08:12 bis 12:40 durchgehend beheizt
 * (4 h 28 min, Schwelle 4 h)". Er nennt die Zeiten, die Dauer und die Schwelle und sagt kein
 * Wort darüber, warum.
 *
 * Gemeint ist das laufende Intervall. Ein beendetes ist Vergangenheit; für sie gibt es
 * die Regel über ungewöhnlich lange Intervalle.
 */
final readonly class HeatingContinuouslyActiveDetector implements AnomalyDetector
{
    public function kind(): AnomalyKind
    {
        return AnomalyKind::HeatingContinuouslyActive;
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
        $running = $this->longestRunning($input, (int) $tile->room->getId());

        if (!$running instanceof HeatingInterval || !$input->policy->allows($this->kind(), $tile->room)) {
            return null;
        }

        $threshold = $input->policy->thresholdFor($this->kind(), $tile->room);
        $minutes = ($input->moment->getTimestamp() - $running->getStartedAt()->getTimestamp()) / 60;

        if ($minutes < $threshold) {
            return null;
        }

        // Die Schwelle steht in Minuten, die Meldung nennt Stunden und Restminuten.
        return new AnomalyObservation(
            $this->kind(),
            $running->getStartedAt(),
            [
                '%room%' => $tile->room->getName(),
                '%from%' => $running->getStartedAt()->setTimezone(new \DateTimeZone($tile->room->getProperty()->getTimezone()))->format('H:i'),
                '%hours%' => (string) (int) ($minutes / 60),
                '%rest%' => (string) (int) round(fmod($minutes, 60)),
                '%threshold%' => (string) (int) round($threshold / 60),
            ],
            $tile->room,
        );
    }

    private function longestRunning(AnomalyInput $input, int $roomId): ?HeatingInterval
    {
        $found = null;

        foreach ($input->intervalsOf($roomId) as $interval) {
            if (!$interval->isRunning()) {
                continue;
            }

            if (!$found instanceof HeatingInterval || $interval->getStartedAt() < $found->getStartedAt()) {
                $found = $interval;
            }
        }

        return $found;
    }
}
