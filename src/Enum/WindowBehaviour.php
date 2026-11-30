<?php

declare(strict_types=1);

namespace App\Enum;

/**
 * Was bei offenem Fenster geschehen soll.
 *
 * Nur für Geräte, die ein offenes Fenster überhaupt melden. An einem Gerät ohne diese
 * Fähigkeit ist die Einstellung nicht anwählbar: Eine Regel, die sich auf einen Wert
 * stützt, den es nicht gibt, wäre eine Regel, die nie greift — und niemand wüsste, warum.
 */
enum WindowBehaviour: string
{
    /** Nichts tun. Das Gerät regelt selbst, wie es das für richtig hält. */
    case Ignore = 'ignore';

    /** Auf den Sparwert absenken, solange das Fenster offen ist. */
    case Lower = 'lower';

    /** Den Zeitplan aussetzen, solange das Fenster offen ist. */
    case Pause = 'pause';

    public function label(): string
    {
        return 'profile.window.'.$this->value;
    }
}
