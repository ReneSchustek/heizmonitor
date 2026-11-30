<?php

declare(strict_types=1);

namespace App\Service\Review;

use App\Entity\BillingDocumentValue;
use App\Enum\BillingField;
use App\Enum\FindingSeverity;
use App\ValueObject\Money;
use App\ValueObject\ReviewFinding;
use App\ValueObject\ReviewInput;

/**
 * Kosten minus Vorauszahlungen gegen die ausgewiesene Nachzahlung oder Erstattung.
 *
 * Die Zahl, um die es am Ende geht. Sie steht groß auf der Abrechnung, und sie ist die
 * einzige, die der Empfänger überweist. Ob sie zu den beiden Zahlen darüber passt, ist
 * eine Subtraktion und damit prüfbar.
 *
 * Nachzahlung und Guthaben sind dasselbe mit umgekehrtem Vorzeichen. Welches von beiden
 * die Abrechnung ausweist, entscheidet, wogegen gerechnet wird.
 */
final readonly class BalanceCheck implements BillingCheck
{
    public function key(): string
    {
        return 'balance';
    }

    public function check(ReviewInput $input): array
    {
        $total = $input->moneyOf(BillingField::TotalCosts);
        $advance = $input->moneyOf(BillingField::AdvancePayments);
        $stated = $this->statedBalance($input);

        if (!$total instanceof Money || !$advance instanceof Money || !$stated instanceof Money) {
            return [new ReviewFinding($this->key(), FindingSeverity::Notice)];
        }

        // Positiv heißt Nachzahlung: Es bleibt etwas offen.
        $computed = $total->minus($advance);
        $rounding = $input->thresholds->isRounding($computed->minus($stated));

        return [new ReviewFinding(
            $this->key(),
            $rounding ? FindingSeverity::Normal : FindingSeverity::Critical,
            $stated,
            $computed,
            source: $rounding ? null : $this->statedSource($input),
        )];
    }

    /**
     * Der ausgewiesene Saldo, als Nachzahlung gelesen — ein Guthaben mit umgekehrtem
     * Vorzeichen.
     */
    private function statedBalance(ReviewInput $input): ?Money
    {
        $additional = $input->moneyOf(BillingField::AdditionalPayment);

        if ($additional instanceof Money) {
            return $additional;
        }

        $credit = $input->moneyOf(BillingField::Credit);

        return $credit instanceof Money ? Money::zero($input->currency())->minus($credit) : null;
    }

    private function statedSource(ReviewInput $input): ?BillingDocumentValue
    {
        return $input->firstOf(BillingField::AdditionalPayment) ?? $input->firstOf(BillingField::Credit);
    }
}
