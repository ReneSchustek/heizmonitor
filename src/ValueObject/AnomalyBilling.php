<?php

declare(strict_types=1);

namespace App\ValueObject;

use App\Entity\BillingPeriod;

/**
 * Was die Abrechnung zur Auffälligkeitsprüfung beisteuert.
 *
 * Alles je Raum und alles aus derselben Summenbildung wie überall. Eine zweite Rechnung
 * an dieser Stelle ergäbe irgendwann eine zweite Zahl, und niemand könnte sagen, welche gilt.
 *
 * Heizaktivität und Verbrauch bleiben getrennt. Der Abstand steht in Prozentpunkten
 * zwischen zwei Veränderungsraten und trägt weder Stunden noch Verbrauchseinheiten.
 */
final readonly class AnomalyBilling
{
    /**
     * @param array<int, ?float> $consumptionChange Veränderung je Raum in Prozent
     * @param array<int, bool>   $estimated         Räume mit Schätzwert in dieser Periode
     * @param array<int, bool>   $deviceChange      Räume mit Gerätewechsel in dieser Periode
     * @param array<int, ?float> $divergence        Abstand der Veränderungsraten in Prozentpunkten
     * @param list<string>       $unknownDevices    Gerätenummern der Abrechnung ohne erfasstes Gerät
     */
    public function __construct(
        public BillingPeriod $period,
        public array $consumptionChange,
        public array $estimated,
        public array $deviceChange,
        public array $divergence,
        public array $unknownDevices,
    ) {
    }
}
