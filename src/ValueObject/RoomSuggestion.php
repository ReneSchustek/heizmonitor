<?php

declare(strict_types=1);

namespace App\ValueObject;

use App\Entity\Room;

/**
 * Ein Vorschlag, welchem Raum ein Erfassungsgerät gehören könnte.
 *
 * Ein Vorschlag und nichts weiter. „Bad" und „Badezimmer" sind wahrscheinlich dasselbe,
 * „Bad" und „Bad oben" wahrscheinlich nicht — und wahrscheinlich ist keine Grundlage für
 * eine Zahl, die später eine Abrechnung stützen soll. Die Entscheidung trifft der Benutzer,
 * und die Oberfläche zeigt den Vorschlag als das, was er ist.
 *
 * Die Güte ist ein Anhalt für die Reihenfolge, keine Wahrscheinlichkeit. Sie steht
 * absichtlich nicht als Prozentzahl in der Oberfläche: Eine Prozentzahl klänge nach Messung.
 */
final readonly class RoomSuggestion
{
    public function __construct(
        public Room $room,
        /** Je höher, desto ähnlicher die Namen — von 0 bis 100. */
        public int $score,
        /** Ob die Namen nach dem Zusammenziehen gleich sind. */
        public bool $exact,
    ) {
    }
}
