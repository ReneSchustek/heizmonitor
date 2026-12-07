<?php

declare(strict_types=1);

namespace App\Service\Anomaly;

use App\Entity\Room;
use App\Enum\AnomalyKind;
use App\ValueObject\AnomalyInput;
use App\ValueObject\AnomalyObservation;

/**
 * Eine deutliche Abweichung zwischen der eigenen Heizaktivität und dem abgerechneten
 * Verbrauch.
 *
 * Verglichen werden Veränderungsraten, nicht Größen. Heizaktivität und
 * Verbrauchseinheiten sind zwei verschiedene Dinge; der Abstand steht in Prozentpunkten und
 * trägt weder Stunden noch Einheiten.
 *
 * Der Befund behauptet keinen Fehler des Abrechners. Ein Schätzwert, ein Gerätewechsel,
 * ein geänderter Verteilerschlüssel, eine andere Periodenlänge oder eine unvollständige
 * eigene Messung erklären ihn genauso.
 */
final readonly class ActivityVersusConsumptionDetector implements AnomalyDetector
{
    public function kind(): AnomalyKind
    {
        return AnomalyKind::ActivityVersusConsumption;
    }

    public function detect(AnomalyInput $input): array
    {
        $found = [];

        foreach ($input->billings as $billing) {
            foreach ($billing->divergence as $roomId => $distance) {
                $room = $input->roomOf($roomId);
                $threshold = $input->policy->thresholdFor($this->kind(), $room);

                if (null === $distance || !$room instanceof Room || $distance < $threshold) {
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
                        '%points%' => (string) (int) round($distance),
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
