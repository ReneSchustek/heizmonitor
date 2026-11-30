<?php

declare(strict_types=1);

namespace App\Message;

/**
 * Der tägliche Auftrag, die Hochrechnung der laufenden Perioden festzuhalten.
 *
 * Er trägt kein Datum: Welcher Stand erreicht ist, entscheidet sich beim Ausführen. Stünde
 * das Datum in der Nachricht, schriebe ein Auftrag, der einen Tag liegen bleibt, den
 * falschen Stand mit.
 */
final readonly class RecordForecasts
{
}
