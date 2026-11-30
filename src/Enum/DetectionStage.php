<?php

declare(strict_types=1);

namespace App\Enum;

/**
 * Worauf sich die Erkennung eines Heizintervalls gestützt hat.
 *
 * Nicht jedes Gerät meldet dasselbe. Manche sagen selbst, ob sie heizen; manche melden
 * nur die Ventilstellung; manche nur Ist und Soll. Das Verfahren arbeitet deshalb gestuft
 * — und schreibt an jedes Intervall, welche Stufe es getragen hat.
 *
 * Die Stufe gehört zum Ergebnis. Ein Intervall aus dem Vergleich von Ist und Soll ist
 * eine begründete Annahme, keines aus einer Zustandsmeldung. Wer beide gleich behandelt,
 * vergleicht später Gemessenes mit Geschlossenem, ohne es zu merken.
 */
enum DetectionStage: string
{
    /** Das Gerät meldet selbst, dass es heizt. Stärkster Beleg. */
    case Reported = 'reported';

    /** Die Ventilstellung überschreitet die eingestellte Schwelle. */
    case Valve = 'valve';

    /** Ist liegt spürbar unter Soll. Schwächster Beleg — eine begründete Annahme. */
    case Comparison = 'comparison';

    public function label(): string
    {
        return 'heating.stage.'.$this->value;
    }

    /**
     * Wie stark der Beleg ist: 1 ist der stärkste. Die Zahl steht in der Anzeige neben der
     * Stufe, damit sich zwei Intervalle ohne Nachschlagen einordnen lassen.
     */
    public function strength(): int
    {
        return match ($this) {
            self::Reported => 1,
            self::Valve => 2,
            self::Comparison => 3,
        };
    }
}
