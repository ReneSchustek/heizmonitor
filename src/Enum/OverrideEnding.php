<?php

declare(strict_types=1);

namespace App\Enum;

/**
 * Wie das Ende einer kurzen Auszeit angegeben wird.
 *
 * Drei Wege, weil Menschen ihn verschieden im Kopf haben: „für zwei Stunden", „bis 18 Uhr",
 * „bis morgen früh". Eine einzige Eingabeart zwänge die anderen zum Rechnen.
 */
enum OverrideEnding: string
{
    /** Eine Dauer in Minuten ab jetzt. */
    case Duration = 'duration';

    /** Ein fester Zeitpunkt. */
    case Moment = 'moment';

    /** Der nächste Morgen in der Zeitzone des Objekts. */
    case TomorrowMorning = 'tomorrow_morning';

    public function label(): string
    {
        return 'override.ending.'.$this->value;
    }
}
