<?php

declare(strict_types=1);

namespace App\Enum;

/**
 * Wie belastbar ein Verfahren seine eigene Hochrechnung einschätzt.
 *
 * Die Selbsteinschätzung gehört zur Zahl. Eine Hochrechnung aus zwei Wochen und eine
 * aus zehn Monaten sehen gleich aus; ohne diese Angabe unterscheidet sie niemand. Sie ist
 * keine Fehlerangabe — dafür bräuchte es eine Verteilung, die hier niemand kennt —, sondern
 * eine Auskunft über die Grundlage.
 */
enum ForecastConfidence: string
{
    case Weak = 'weak';
    case Fair = 'fair';
    case Solid = 'solid';

    public function label(): string
    {
        return 'forecast.confidence.'.$this->value;
    }
}
