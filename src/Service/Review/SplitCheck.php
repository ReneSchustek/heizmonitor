<?php

declare(strict_types=1);

namespace App\Service\Review;

use App\Enum\BillingField;
use App\Enum\FindingSeverity;
use App\ValueObject\Money;
use App\ValueObject\ReviewFinding;
use App\ValueObject\ReviewInput;

/**
 * Grundkosten plus Verbrauchskosten gegen die Gesamtkosten — beides aus dem Dokument.
 *
 * Eine Prüfung innerhalb des Dokuments. Sie kommt ohne eigene Daten aus und findet
 * genau den Fall, in dem eine Position vergessen wurde oder eine Zahl beim Übertragen
 * verrutscht ist.
 */
final readonly class SplitCheck implements BillingCheck
{
    public function key(): string
    {
        return 'split';
    }

    public function check(ReviewInput $input): array
    {
        $base = $input->moneyOf(BillingField::BaseCosts);
        $consumption = $input->moneyOf(BillingField::ConsumptionCosts);
        $total = $input->moneyOf(BillingField::TotalCosts);

        if (!$base instanceof Money || !$consumption instanceof Money || !$total instanceof Money) {
            return [new ReviewFinding($this->key(), FindingSeverity::Notice)];
        }

        $sum = $base->plus($consumption);
        $rounding = $input->thresholds->isRounding($sum->minus($total));

        return [new ReviewFinding(
            $this->key(),
            $rounding ? FindingSeverity::Normal : FindingSeverity::Critical,
            $total,
            $sum,
            source: $rounding ? null : $input->firstOf(BillingField::TotalCosts),
        )];
    }
}
