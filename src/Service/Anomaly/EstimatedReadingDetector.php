<?php

declare(strict_types=1);

namespace App\Service\Anomaly;

use App\Entity\Room;
use App\Enum\AnomalyKind;
use App\ValueObject\AnomalyInput;
use App\ValueObject\AnomalyObservation;

/**
 * Ein Schätzwert in der Abrechnung.
 *
 * Kein Fehler, aber die häufigste Erklärung für einen Sprung. Wer den Schätzwert nicht
 * kennt, sucht die Ursache im eigenen Verhalten — und findet sie dort nicht.
 *
 * Deshalb nur eine Angabe. Sie steht in der Liste, damit man sie neben dem Sprung sieht,
 * und drängt sich nicht auf.
 */
final readonly class EstimatedReadingDetector implements AnomalyDetector
{
    public function kind(): AnomalyKind
    {
        return AnomalyKind::EstimatedReading;
    }

    public function detect(AnomalyInput $input): array
    {
        $found = [];

        foreach ($input->billings as $billing) {
            foreach ($billing->estimated as $roomId => $estimated) {
                $room = $input->roomOf($roomId);

                if (!$estimated || !$room instanceof Room || !$input->policy->allows($this->kind(), $room)) {
                    continue;
                }

                $found[] = new AnomalyObservation(
                    $this->kind(),
                    $billing->period->getStartsOn(),
                    ['%room%' => $room->getName(), '%period%' => $billing->period->getName()],
                    $room,
                );
            }
        }

        return $found;
    }
}
