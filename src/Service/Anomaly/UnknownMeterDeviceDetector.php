<?php

declare(strict_types=1);

namespace App\Service\Anomaly;

use App\Enum\AnomalyKind;
use App\ValueObject\AnomalyBilling;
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
        // Eine Meldung je Objekt: Zwei nebeneinander wären für den Prüflauf dieselbe.
        $affected = array_values(array_filter(
            $input->billings,
            static fn (AnomalyBilling $billing): bool => [] !== $billing->unknownDevices,
        ));

        if ([] === $affected || !$input->policy->allows($this->kind())) {
            return [];
        }

        $devices = array_values(array_unique(array_merge(
            ...array_map(static fn (AnomalyBilling $billing): array => $billing->unknownDevices, $affected),
        )));
        $periods = array_unique(array_map(static fn (AnomalyBilling $billing): string => $billing->period->getName(), $affected));

        return [new AnomalyObservation(
            $this->kind(),
            $affected[0]->period->getStartsOn(),
            [
                '%count%' => (string) \count($devices),
                '%devices%' => implode(', ', $devices),
                '%period%' => implode(', ', $periods),
            ],
        )];
    }
}
