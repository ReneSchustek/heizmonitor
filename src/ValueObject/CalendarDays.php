<?php

declare(strict_types=1);

namespace App\ValueObject;

/**
 * Die Tage zwischen zwei Zeitpunkten — in Kalendertagen.
 *
 * Nicht in Sekunden geteilt. Am Ende der Sommerzeit ist ein Tag fünfundzwanzig Stunden
 * lang; aus zehn Kalendertagen werden dann 864 000 + 3 600 Sekunden und nach dem Aufrunden
 * elf Tage. Die Zahl ist der Maßstab der Abdeckung und der Faktor der Heizgradtage — ein
 * Tag zu viel verschiebt beides.
 *
 * Ein angefangener Tag zählt voll. Wer von Mitternacht bis Mittag auswertet, hat einen
 * Tag ausgewertet und keinen halben; die Abdeckung soll das nicht schönrechnen.
 */
final readonly class CalendarDays
{
    public static function between(\DateTimeImmutable $from, \DateTimeImmutable $until): int
    {
        // Ein Ende vor dem Beginn ist kein Zeitraum. `diff()` rechnet vorzeichenlos und
        // gäbe sonst für einen verdrehten Zeitraum eine Tageszahl aus, die niemand meint.
        if ($until <= $from) {
            return 1;
        }

        $full = (int) $from->diff($until)->days;

        // Der angefangene Tag. Verglichen wird über den Kalender und nicht über eine
        // Restsekundenzahl: Die hielte die zusätzliche Stunde am Tag der Zeitumstellung für
        // einen angefangenen Tag.
        $rest = $from->modify(\sprintf('+%d days', $full)) < $until ? 1 : 0;

        return max(1, $full + $rest);
    }
}
