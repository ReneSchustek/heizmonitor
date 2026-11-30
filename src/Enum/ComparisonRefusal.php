<?php

declare(strict_types=1);

namespace App\Enum;

/**
 * Warum für einen Raum kein Vergleich angeboten wird.
 *
 * Kein Vergleich ist besser als ein haltloser. Eine Prozentzahl aus 40 % Abdeckung
 * sieht genauso überzeugend aus wie eine aus 97 % — und wer damit zum Abrechner geht,
 * verliert das Gespräch an der ersten Rückfrage.
 *
 * Die Anwendung sagt, warum. Eine leere Fläche sähe aus wie ein Fehler; der Grund sagt
 * zugleich, was zu tun ist.
 */
enum ComparisonRefusal: string
{
    /** Die eigene Messung deckt zu wenig der Periode ab. */
    case LowCoverage = 'low_coverage';

    /** Ohne Vorperiode gibt es keine Veränderungsrate. */
    case NoPreviousPeriod = 'no_previous_period';

    /** Für diesen Raum liegt keine Ablesung vor. */
    case NoConsumption = 'no_consumption';

    /** In diesem Raum wurde nicht gemessen. */
    case NoActivity = 'no_activity';

    public function label(): string
    {
        return 'divergence.refused.'.$this->value;
    }
}
