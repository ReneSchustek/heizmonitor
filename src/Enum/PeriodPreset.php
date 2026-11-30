<?php

declare(strict_types=1);

namespace App\Enum;

/**
 * Die vorgegebenen Zeiträume jeder Auswertung.
 *
 * Einmal gebaut, überall verwendet. Ohne diese Liste entstünde die Auswahl in der
 * Temperaturanalyse, in der Verbrauchsauswertung und in der Hochrechnung je einmal — und
 * dreimal ein wenig anders.
 *
 * Die Abrechnungsjahre werden ausgeblendet, solange keine Abrechnungsperiode angelegt ist:
 * Ein Menüpunkt, der auf eine leere Auswertung führt, verspricht etwas, das die Anwendung
 * nicht hält.
 */
enum PeriodPreset: string
{
    case Today = 'heute';
    case Yesterday = 'gestern';
    case Last24Hours = '24h';
    case Last7Days = '7t';
    case Last30Days = '30t';
    case CurrentMonth = 'monat';
    case LastMonth = 'vormonat';
    case CurrentYear = 'jahr';
    case BillingYear = 'abrechnungsjahr';
    case PreviousBillingYear = 'vorjahr-abrechnung';
    case Custom = 'frei';

    public function label(): string
    {
        return 'period.preset.'.$this->value;
    }

    /**
     * Ob dieser Zeitraum eine Abrechnungsperiode voraussetzt.
     */
    public function needsBillingPeriod(): bool
    {
        return self::BillingYear === $this || self::PreviousBillingYear === $this;
    }

    /**
     * Was zur Auswahl steht. Ohne Abrechnungsperioden fallen die beiden Abrechnungsjahre
     * heraus, und die freie Wahl steht als eigenes Feld daneben statt in der Liste.
     *
     * @return list<self>
     */
    public static function selectable(bool $hasBillingPeriods): array
    {
        return array_values(array_filter(
            self::cases(),
            static fn (self $preset): bool => self::Custom !== $preset
                && ($hasBillingPeriods || !$preset->needsBillingPeriod()),
        ));
    }
}
