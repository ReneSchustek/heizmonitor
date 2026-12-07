<?php

declare(strict_types=1);

namespace App\Service\Anomaly;

use App\Entity\Room;
use App\Enum\AnomalyKind;
use App\ValueObject\AnomalyInput;
use App\ValueObject\AnomalyObservation;

/**
 * Eine starke Veränderung des abgerechneten Verbrauchs gegenüber der Vorperiode.
 *
 * Das Leitbeispiel: 313 Einheiten im einen, 643 im nächsten Abrechnungsjahr.
 * Der Hinweis stellt den Sprung fest — er sagt nicht, woran er liegt. Ein milder Winter, ein
 * Schätzwert, ein Gerätewechsel und ein geändertes Heizverhalten sehen in dieser Zahl gleich
 * aus.
 */
final readonly class ConsumptionJumpDetector implements AnomalyDetector
{
    public function kind(): AnomalyKind
    {
        return AnomalyKind::ConsumptionJump;
    }

    public function detect(AnomalyInput $input): array
    {
        $found = [];

        foreach ($input->billings as $billing) {
            foreach ($billing->consumptionChange as $roomId => $percent) {
                $room = $input->roomOf($roomId);
                $threshold = $input->policy->thresholdFor($this->kind(), $room);

                if (null === $percent || !$room instanceof Room || abs($percent) < $threshold) {
                    continue;
                }

                if (!$input->policy->allows($this->kind(), $room)) {
                    continue;
                }

                $found[] = new AnomalyObservation(
                    $this->kind(),
                    $billing->period->getStartsOn(),
                    [
                        '%room%' => $room->getName(),
                        '%percent%' => (string) (int) round($percent),
                        '%threshold%' => (string) (int) round($threshold),
                        '%period%' => $billing->period->getName(),
                    ],
                    $room,
                );
            }
        }

        return $found;
    }
}
