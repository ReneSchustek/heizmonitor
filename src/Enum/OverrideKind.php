<?php

declare(strict_types=1);

namespace App\Enum;

/**
 * Wofür eine Auszeit gedacht ist.
 *
 * Urlaub und Handgriff sind dasselbe Muster mit verschiedenen Zeiträumen: Zustand merken,
 * abweichenden Wert setzen, nach Ablauf zurücksetzen. Sie stehen trotzdem als zwei Fälle
 * da, weil nur einer der beiden Zeitpläne aussetzt: Ein Urlaub, den ein Wochenplan mitten
 * in der Woche wieder auf 21 Grad stellt, ist kein Urlaub.
 */
enum OverrideKind: string
{
    /** Lange Abwesenheit. Setzt Zeitpläne für ihre Dauer aus. */
    case Vacation = 'vacation';

    /** Der Handgriff zwischendurch. Lässt Zeitpläne laufen. */
    case Temporary = 'temporary';

    public function label(): string
    {
        return 'override.kind.'.$this->value;
    }

    /**
     * Ob Zeitpläne für die Dauer ausgesetzt werden.
     */
    public function suspendsSchedules(): bool
    {
        return self::Vacation === $this;
    }
}
