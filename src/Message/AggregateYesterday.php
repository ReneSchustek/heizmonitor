<?php

declare(strict_types=1);

namespace App\Message;

/**
 * Der nächtliche Auftrag, den Vortag zu verdichten.
 *
 * Er trägt kein Datum: Welcher Tag der Vortag ist, entscheidet sich beim Ausführen. Stünde
 * das Datum in der Nachricht, verdichtete ein Auftrag, der einen Tag liegen bleibt, den
 * falschen Tag.
 */
final readonly class AggregateYesterday
{
}
