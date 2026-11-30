<?php

declare(strict_types=1);

namespace App\Service\Review;

use App\Entity\Cost;
use App\Enum\BillingField;
use App\Enum\FindingSeverity;
use App\ValueObject\Money;
use App\ValueObject\ReviewFinding;
use App\ValueObject\ReviewInput;

/**
 * Die Summe der erfassten Einzelpositionen gegen den ausgewiesenen Gesamtbetrag.
 *
 * Die erste und wichtigste Rechnung einer Abrechnungsprüfung. Wenn die Posten in der
 * Summe etwas anderes ergeben als der Betrag unter dem Strich, passt eine der beiden Zahlen
 * nicht zur anderen — welche von beiden richtig ist, sagt die Prüfung nicht.
 *
 * Unter der Rundungsschwelle ist es kein Befund. Ein Bericht mit vierzig
 * Ein-Cent-Befunden wird nicht gelesen.
 */
final readonly class TotalsCheck implements BillingCheck
{
    public function key(): string
    {
        return 'totals';
    }

    public function check(ReviewInput $input): array
    {
        $stated = $input->moneyOf(BillingField::TotalCosts);

        if (!$stated instanceof Money || [] === $input->costs) {
            return [new ReviewFinding($this->key(), FindingSeverity::Notice)];
        }

        $sum = $this->sumOf($input->costs, $input->currency());
        $difference = $sum->minus($stated);
        $rounding = $input->thresholds->isRounding($difference);

        return [new ReviewFinding(
            $this->key(),
            $rounding ? FindingSeverity::Normal : FindingSeverity::Critical,
            $stated,
            $sum,
            source: $rounding ? null : $input->firstOf(BillingField::TotalCosts),
        )];
    }

    /**
     * @param list<Cost> $costs
     */
    private function sumOf(array $costs, string $currency): Money
    {
        $sum = Money::zero($currency);

        foreach ($costs as $cost) {
            $sum = $sum->plus($cost->getAmount());
        }

        return $sum;
    }
}
