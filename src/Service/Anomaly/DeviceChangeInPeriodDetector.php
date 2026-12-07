<?php

declare(strict_types=1);

namespace App\Service\Anomaly;

use App\Entity\Room;
use App\Enum\AnomalyKind;
use App\ValueObject\AnomalyInput;
use App\ValueObject\AnomalyObservation;

/**
 * Ein Gerätewechsel innerhalb der Abrechnungsperiode.
 *
 * Er erklärt einen Sprung, ohne einer zu sein. Zwei Geräte in einem Raum ergeben zwei
 * Ablesungen; wer nur die des neuen liest, sieht die halbe Wahrheit und schließt daraus auf
 * einen Rückgang, den es nicht gab.
 *
 * Deshalb eine Angabe und kein Alarm. Der Wechsel ist ein normaler Vorgang — er gehört
 * nur neben die Zahlen.
 */
final readonly class DeviceChangeInPeriodDetector implements AnomalyDetector
{
    public function kind(): AnomalyKind
    {
        return AnomalyKind::DeviceChangeInPeriod;
    }

    public function detect(AnomalyInput $input): array
    {
        $found = [];

        foreach ($input->billings as $billing) {
            foreach ($billing->deviceChange as $roomId => $changed) {
                $room = $input->roomOf($roomId);

                if (!$changed || !$room instanceof Room || !$input->policy->allows($this->kind(), $room)) {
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
