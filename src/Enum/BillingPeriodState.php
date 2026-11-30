<?php

declare(strict_types=1);

namespace App\Enum;

/**
 * Ob eine Abrechnungsperiode noch offen ist.
 *
 * Eine abgeschlossene Periode ist gegen Änderungen gesperrt. Wer sie wieder öffnet, tut
 * das absichtlich — und der Vorgang steht im Änderungsprotokoll. Eine Abrechnung, an der
 * sich nach dem Abschluss unbemerkt etwas ändern lässt, belegt nichts.
 */
enum BillingPeriodState: string
{
    case Running = 'running';
    case Closed = 'closed';

    public function label(): string
    {
        return 'billing.state.'.$this->value;
    }

    public function isClosed(): bool
    {
        return self::Closed === $this;
    }
}
