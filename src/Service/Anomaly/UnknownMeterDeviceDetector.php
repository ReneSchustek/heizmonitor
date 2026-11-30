<?php

declare(strict_types=1);

namespace App\Service\Anomaly;

use App\Enum\AnomalyKind;
use App\ValueObject\AnomalyInput;
use App\ValueObject\AnomalyObservation;

/**
 * Eine Gerätenummer auf der Abrechnung, zu der kein erfasstes Gerät gehört.
 *
 * Zwei Möglichkeiten, beide erwähnenswert: Der Anwendung fehlt ein Gerätewechsel, oder
 * die Abrechnung rechnet ein fremdes Gerät mit. Welche von beiden es ist, weiß nur der
 * Mensch mit der Abrechnung vor sich.
 *
 * Ein Befund für das Objekt, nicht für einen Raum. Zu welchem Raum eine unbekannte
 * Nummer gehörte, ist gerade die offene Frage.
 */
final readonly class UnknownMeterDeviceDetector implements AnomalyDetector
{
    public function kind(): AnomalyKind
    {
        return AnomalyKind::UnknownMeterDevice;
    }

    public function detect(AnomalyInput $input): array
    {
        $billing = $input->billing;

        if (null === $billing || [] === $billing->unknownDevices || !$input->policy->allows($this->kind())) {
            return [];
        }

        return [new AnomalyObservation(
            $this->kind(),
            $billing->period->getStartsOn(),
            [
                '%count%' => (string) \count($billing->unknownDevices),
                '%devices%' => implode(', ', $billing->unknownDevices),
                '%period%' => $billing->period->getName(),
            ],
        )];
    }
}
