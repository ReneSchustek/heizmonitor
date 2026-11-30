<?php

declare(strict_types=1);

namespace App\Service\Anomaly;

use App\Entity\HeatingInterval;
use App\Enum\AnomalyKind;
use App\ValueObject\AnomalyInput;
use App\ValueObject\AnomalyObservation;
use App\ValueObject\RoomTile;

/**
 * Heizaktivität in der Nacht über der Schwelle.
 *
 * Eine Beobachtung, keine Bewertung. Wer nachts heizt, hat dafür meist einen Grund — ein
 * Kind, eine Nachtschicht, ein kalter Januar. Der Hinweis sagt, dass es so war, und nicht,
 * dass es falsch war.
 *
 * Die Nacht ist ein fester Ausschnitt, von 23 bis 5 Uhr. Ihn je Raum einstellbar zu
 * machen wäre eine Schraube mehr für eine Frage, die niemand zweimal beantwortet.
 */
final readonly class NightHeatingDetector implements AnomalyDetector
{
    /** Beginn der Nacht. Gewählter Richtwert, nicht gemessen. */
    private const int NIGHT_FROM = 23;

    /** Ende der Nacht. Gewählter Richtwert, nicht gemessen. */
    private const int NIGHT_UNTIL = 5;

    public function kind(): AnomalyKind
    {
        return AnomalyKind::NightHeating;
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
        if (!$input->policy->allows($this->kind(), $tile->room)) {
            return null;
        }

        $intervals = $input->intervalsOf((int) $tile->room->getId());
        $minutes = 0.0;
        $earliest = null;

        foreach ($intervals as $interval) {
            $share = $this->nightMinutes($interval, $input->moment, new \DateTimeZone($tile->room->getProperty()->getTimezone()));

            if ($share > 0.0) {
                $minutes += $share;
                $earliest = null === $earliest ? $interval->getStartedAt() : min($earliest, $interval->getStartedAt());
            }
        }

        $threshold = $input->policy->thresholdFor($this->kind(), $tile->room);

        if ($minutes < $threshold || !$earliest instanceof \DateTimeImmutable) {
            return null;
        }

        return new AnomalyObservation(
            $this->kind(),
            $earliest,
            [
                '%room%' => $tile->room->getName(),
                '%minutes%' => (string) (int) round($minutes),
                '%threshold%' => (string) (int) round($threshold),
            ],
            $tile->room,
        );
    }

    /**
     * Wie viele Minuten dieses Intervalls in die Nacht fallen.
     *
     * Minutenweise und nicht über die Stunden der Ränder: Ein Intervall von 22:50 bis 23:10
     * zählt zehn Minuten und nicht zwanzig oder null. Gezählt wird in UTC, weil ein Schritt in
     * Ortszeit die Stunde der Herbstumstellung überspringt; die Nacht ist die des Objekts.
     */
    private function nightMinutes(HeatingInterval $interval, \DateTimeImmutable $moment, \DateTimeZone $zone): float
    {
        $start = $interval->getStartedAt()->setTimezone(new \DateTimeZone('UTC'));
        $end = $interval->getEndedAt() ?? $moment;
        $minutes = 0.0;

        for ($cursor = $start; $cursor < $end; $cursor = $cursor->modify('+1 minute')) {
            $hour = (int) $cursor->setTimezone($zone)->format('G');

            if ($hour >= self::NIGHT_FROM || $hour < self::NIGHT_UNTIL) {
                ++$minutes;
            }
        }

        return $minutes;
    }
}
