<?php

declare(strict_types=1);

namespace App\Service\Review;

use App\Enum\BillingField;
use App\Enum\FindingSeverity;
use App\ValueObject\Money;
use App\ValueObject\ReviewFinding;
use App\ValueObject\ReviewInput;

/**
 * Die ausgewiesenen Vorauszahlungen gegen die eigene Abschlagshistorie.
 *
 * Hier stehen die eigenen Zahlungen gegen das Dokument. Die Prüfung findet den Fall, in dem
 * eine Erhöhung des Abschlags beim Abrechner nicht angekommen ist, oder umgekehrt.
 *
 * Eine unvollständige Abschlagsreihe wird nicht gegengerechnet. Fehlt ein Monat, ist die
 * eigene Summe zu klein, und die Prüfung meldete einen Fehlbetrag, den es nicht gibt. Sie
 * sagt dann, dass sie nicht prüfen kann.
 */
final readonly class AdvancePaymentsCheck implements BillingCheck
{
    public function key(): string
    {
        return 'advance_payments';
    }

    public function check(ReviewInput $input): array
    {
        $stated = $input->moneyOf(BillingField::AdvancePayments);

        if (!$stated instanceof Money) {
            return [new ReviewFinding($this->key(), FindingSeverity::Notice)];
        }

        if (!$input->payments->isComplete()) {
            return [new ReviewFinding($this->key(), FindingSeverity::Notice)];
        }

        $own = $input->payments->total;
        $rounding = $input->thresholds->isRounding($own->minus($stated));

        return [new ReviewFinding(
            $this->key(),
            $rounding ? FindingSeverity::Normal : FindingSeverity::Remarkable,
            $stated,
            $own,
            params: ['%months%' => (string) $input->payments->months],
            source: $rounding ? null : $input->firstOf(BillingField::AdvancePayments),
        )];
    }
}
