<?php

declare(strict_types=1);

namespace App\Enum;

/**
 * Der Zeitraum, über den simuliert wird.
 *
 * Drei Angebote statt einer freien Eingabe allein: „Was bringt ein Grad" fragt in der Regel,
 * wer gerade auf die nächste Abrechnung schaut — und nicht, wer ein Datum im Kopf hat.
 */
enum SimulationHorizon: string
{
    case Next30Days = '30t';
    case UntilPeriodEnd = 'periodenende';
    case Custom = 'frei';

    public function label(): string
    {
        return 'simulation.horizon.'.$this->value;
    }

    /**
     * Ob dieser Zeitraum eine laufende Abrechnungsperiode voraussetzt.
     */
    public function needsBillingPeriod(): bool
    {
        return self::UntilPeriodEnd === $this;
    }

    /**
     * Was zur Auswahl steht. Ohne laufende Periode fällt das Periodenende heraus: Ein
     * Eintrag ohne Zeitraum dahinter verspricht etwas, das die Anwendung nicht hält.
     *
     * @return list<self>
     */
    public static function selectable(bool $hasBillingPeriod): array
    {
        return array_values(array_filter(
            self::cases(),
            static fn (self $horizon): bool => $hasBillingPeriod || !$horizon->needsBillingPeriod(),
        ));
    }
}
