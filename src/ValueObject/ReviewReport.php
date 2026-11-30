<?php

declare(strict_types=1);

namespace App\ValueObject;

use App\Entity\BillingDocument;
use App\Entity\BillingPeriod;
use App\Enum\FindingSeverity;

/**
 * Das Ergebnis der Abrechnungsprüfung einer Periode.
 *
 * Die Prüfung ist Rechenarbeit, keine Bewertung. Sie stellt fest, ob die Zahlen einer
 * Abrechnung zueinander passen — nicht, ob die Abrechnung rechtmäßig ist.
 *
 * Bestandene Prüfungen werden gezählt, nicht aufgeführt. Ein Bericht, der jede von ihnen
 * einzeln nennt, versteckt die drei, auf die es ankommt.
 */
final readonly class ReviewReport
{
    /**
     * @param list<ReviewFinding> $results alle Ergebnisse, auch die unauffälligen
     */
    public function __construct(
        public BillingPeriod $period,
        public ?BillingDocument $document,
        public array $results,
        public \DateTimeImmutable $checkedAt,
    ) {
    }

    /**
     * Die Befunde, nach Schwere geordnet — das Wichtigste zuerst.
     *
     * @return list<ReviewFinding>
     */
    public function findings(): array
    {
        $findings = array_values(array_filter($this->results, static fn (ReviewFinding $f): bool => $f->isFinding()));

        usort($findings, static fn (ReviewFinding $left, ReviewFinding $right): int => self::weightOf($right) <=> self::weightOf($left));

        return $findings;
    }

    /**
     * Die Schweregrade in der Reihenfolge der Zusammenfassung.
     *
     * @return list<FindingSeverity>
     */
    public function severities(): array
    {
        return FindingSeverity::byWeight();
    }

    public function countOf(FindingSeverity $severity): int
    {
        return \count(array_filter($this->results, static fn (ReviewFinding $f): bool => $f->severity === $severity));
    }

    public function checksRun(): int
    {
        return \count($this->results);
    }

    public function isClean(): bool
    {
        return [] === $this->findings();
    }

    /**
     * Der schwerste vorgekommene Grad — die Überschrift der Zusammenfassung.
     */
    public function heaviest(): FindingSeverity
    {
        foreach (FindingSeverity::byWeight() as $severity) {
            if ($this->countOf($severity) > 0) {
                return $severity;
            }
        }

        return FindingSeverity::Normal;
    }

    private static function weightOf(ReviewFinding $finding): int
    {
        return \count(FindingSeverity::byWeight()) - (int) array_search($finding->severity, FindingSeverity::byWeight(), true);
    }
}
