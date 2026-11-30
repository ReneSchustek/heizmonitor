<?php

declare(strict_types=1);

namespace App\Enum;

/**
 * Was an einer Gerätekette nicht stimmt.
 *
 * Beides wird gemeldet und nichts geglättet. Eine Lücke stillschweigend zu schließen
 * oder eine Überlappung stillschweigend zu kürzen erzeugte eine lückenlose Geschichte, die
 * es nie gab — und genau darauf beriefe sich später eine Verbrauchssumme.
 */
enum ChainDefectKind: string
{
    /** Zwischen dem Ausbau des einen und dem Einbau des nächsten liegen Tage ohne Gerät. */
    case Gap = 'gap';

    /** Zwei Geräte desselben Raums sind gleichzeitig eingebaut. */
    case Overlap = 'overlap';

    public function label(): string
    {
        return 'meter.chain.'.$this->value;
    }
}
