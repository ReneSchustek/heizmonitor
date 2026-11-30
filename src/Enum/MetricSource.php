<?php

declare(strict_types=1);

namespace App\Enum;

/**
 * Woraus eine Auswertung gerechnet wurde.
 *
 * Keine Auswertung ohne Angabe der Grundlage. Aus Tageskennzahlen gerechnet ist etwas
 * anderes als aus Rohdaten: Die Tageswerte sind verdichtet, unveränderlich und schnell;
 * die Rohdaten sind genauer, aber nur so lange da, wie die Aufbewahrungsfrist läuft.
 */
enum MetricSource: string
{
    /** Aus den verdichteten Tageskennzahlen — der schnelle Weg für ganze Tage. */
    case Aggregate = 'aggregate';

    /** Aus den Rohdaten — nötig, sobald ein Tag angebrochen ist. */
    case Raw = 'raw';

    public function label(): string
    {
        return 'analysis.source.'.$this->value;
    }
}
