<?php

declare(strict_types=1);

namespace App\ValueObject;

/**
 * Die Schwellen und Schalter der Abrechnungsprüfung.
 *
 * Rundungsdifferenzen unter der Schwelle sind kein Befund. Ein Bericht mit vierzig
 * Ein-Cent-Befunden wird nicht gelesen, und die drei Zahlen, auf die es ankommt, gehen darin
 * unter.
 *
 * Jede Prüfung ist einzeln abschaltbar. Wer eine Regel nicht braucht — weil sein
 * Abrechner sie strukturell nicht bedient —, schaltet sie ab, statt ihre Befunde zu
 * überlesen. Überlesene Befunde sind der Anfang davon, alle zu überlesen.
 */
final readonly class ReviewThresholds
{
    /**
     * @param Money        $rounding        bis zu diesem Betrag gilt eine Abweichung als Rundung
     * @param int          $estimateShare   Anteil geschätzter Ablesungen in Prozent, ab dem es
     *                                      ein Hinweis ist
     * @param int          $consumptionJump Veränderung gegenüber der Vorperiode in Prozent, ab
     *                                      der es ein Hinweis ist
     * @param list<string> $disabledRules   die Schlüssel abgeschalteter Prüfungen
     */
    public function __construct(
        public Money $rounding,
        public int $estimateShare,
        public int $consumptionJump,
        public array $disabledRules = [],
    ) {
    }

    public function allows(string $rule): bool
    {
        return !\in_array($rule, $this->disabledRules, true);
    }

    /**
     * Ob eine Abweichung noch als Rundung durchgeht.
     */
    public function isRounding(Money $difference): bool
    {
        return abs($difference->asNumber()) <= $this->rounding->asNumber();
    }
}
