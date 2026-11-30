<?php

declare(strict_types=1);

namespace App\Port\Dto;

use App\Enum\Capability;

/**
 * Ein Steuerbefehl an ein Gerät.
 *
 * Der Anlass steht dabei. Er landet im Änderungsprotokoll — „von Hand", „laut Zeitplan",
 * „Fenster offen" — und beantwortet später die Frage, warum die Heizung um drei Uhr nachts
 * auf 12 Grad ging.
 *
 * Ein Urlaubszeitraum ist kein Einzelwert: Er trägt Beginn, Ende und Temperatur zusammen.
 */
final readonly class ControlAction
{
    public function __construct(
        public string $externalId,
        public Capability $capability,
        public float|int|bool|string|VacationChange $value,
        public string $reason,
    ) {
    }
}
