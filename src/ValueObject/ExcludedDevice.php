<?php

declare(strict_types=1);

namespace App\ValueObject;

use App\Entity\SmartHomeDevice;

/**
 * Ein Gerät, das bei dieser Aktion außen vor bleibt — und warum.
 *
 * Ausgeschlossen wird nicht stillschweigend. Wer fünf Räume auswählt und vier bekommt,
 * ohne dass jemand den fünften nennt, hält das Ergebnis für vollständig.
 */
final readonly class ExcludedDevice
{
    public function __construct(
        public SmartHomeDevice $device,
        /** Übersetzungsschlüssel des Grundes. */
        public string $reason,
    ) {
    }

    /**
     * Ein Gerät ohne Solltemperatur, etwa die Steckdose im gewählten Raum. Es ist nicht
     * gescheitert: Einen Wert nimmt es nie an.
     */
    public function neverTakesAValue(): bool
    {
        return \in_array($this->reason, ['control.refused.capability', 'control.refused.no_target'], true);
    }
}
