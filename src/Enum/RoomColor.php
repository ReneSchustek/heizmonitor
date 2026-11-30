<?php

declare(strict_types=1);

namespace App\Enum;

/**
 * Die Farben, die ein Raum tragen kann.
 *
 * Eine feste Auswahl und keine freie: Eine frei gewählte Farbe trifft die Gestaltungslinie
 * nicht, hält im dunklen Erscheinungsbild den Kontrast nicht und lässt eine Übersicht aus
 * zwölf Räumen zerfallen. Die Namen zeigen auf Farbrollen der Gestaltungsdatei, nicht auf
 * Farbwerte — im hellen und im dunklen Erscheinungsbild steht hinter demselben Namen ein
 * anderer Wert.
 *
 * Die Farbe trägt nie die Aussage allein. Sie steht neben dem Namen des Raums, nicht
 * an seiner Stelle.
 */
enum RoomColor: string
{
    case Slate = 'slate';
    case Teal = 'teal';
    case Amber = 'amber';
    case Rose = 'rose';
    case Violet = 'violet';
    case Moss = 'moss';

    /** Der Name der Farbrolle in der Gestaltungsdatei. */
    public function token(): string
    {
        return '--room-'.$this->value;
    }
}
