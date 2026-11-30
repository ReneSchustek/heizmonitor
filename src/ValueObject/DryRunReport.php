<?php

declare(strict_types=1);

namespace App\ValueObject;

/**
 * Wie oft eine Automation in der Vergangenheit ausgelöst hätte.
 *
 * Eine Automation, die letzte Woche vierzigmal geschaltet hätte, ist falsch gebaut. Das
 * sieht man erst, wenn man sie gegen die Vergangenheit laufen lässt — vorher ist sie eine
 * Vermutung.
 *
 * Die Zahl ist eine Schätzung und sagt das. Gerechnet wird gegen den heutigen Zustand
 * der Räume und Geräte; die Messreihe von damals steht dafür nicht in derselben Form zur
 * Verfügung. Für zeitgebundene Auslöser stimmt sie genau.
 */
final readonly class DryRunReport
{
    public function __construct(
        public \DateTimeImmutable $from,
        public \DateTimeImmutable $until,
        public int $days,
        public int $steps,
        public int $hits,
    ) {
    }

    /**
     * Wie oft je Tag — die Zahl, an der eine falsch gebaute Automation auffällt.
     */
    public function perDay(): float
    {
        return $this->days > 0 ? $this->hits / $this->days : 0.0;
    }
}
