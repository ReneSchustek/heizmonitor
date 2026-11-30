<?php

declare(strict_types=1);

namespace App\Message;

/**
 * Der nächtliche Auftrag, den Vortag beim Wetterdienst zu holen.
 *
 * Er trägt kein Datum: Welcher Tag der Vortag ist, entscheidet sich beim Ausführen. Stünde
 * das Datum in der Nachricht, holte ein Auftrag, der einen Tag liegen bleibt, den falschen
 * Tag.
 */
final readonly class FetchWeather
{
}
