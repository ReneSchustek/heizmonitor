<?php

declare(strict_types=1);

namespace App\ValueObject;

use App\Entity\BillingPeriod;
use App\Enum\CostKind;

/**
 * Was eine Abrechnungsperiode gekostet hat, aufgeteilt nach Kostenart.
 *
 * Der Saldo bekommt ein Wort und nicht nur ein Vorzeichen. „−184,25 €" liest sich je
 * nach Vorzeichenkonvention als Nachzahlung oder als Guthaben; wer sich vertut, plant mit
 * dem falschen Betrag.
 *
 * Balken statt Kreis. Anteile nebeneinander lassen sich vergleichen, Kreissegmente
 * nicht — und ein Kreis lügt bei kleinen Anteilen über die Fläche.
 */
final readonly class CostBreakdown
{
    /**
     * @param list<CostShare> $shares nach Betrag absteigend
     */
    public function __construct(
        public BillingPeriod $period,
        public array $shares,
        public BillingBalance $balance,
    ) {
    }

    public function isEmpty(): bool
    {
        return [] === $this->shares;
    }

    public function baseCosts(): Money
    {
        return $this->sumOf(CostKind::Base);
    }

    public function consumptionCosts(): Money
    {
        return $this->sumOf(CostKind::Consumption);
    }

    public function otherCosts(): Money
    {
        return $this->sumOf(CostKind::Other);
    }

    /**
     * Die Summe einer Kostenart über alle Posten.
     */
    private function sumOf(CostKind $kind): Money
    {
        $sum = Money::zero($this->balance->costs->currency);

        foreach ($this->shares as $share) {
            if ($share->kind === $kind) {
                $sum = $sum->plus($share->amount);
            }
        }

        return $sum;
    }

    /**
     * Ob die Abschläge die bekannten Kosten übersteigen.
     */
    public function isRefund(): bool
    {
        return !$this->balance->balance()->isNegative() && !$this->balance->balance()->isZero();
    }

    /**
     * Der Übersetzungsschlüssel des Worts neben dem Saldo.
     */
    public function balanceLabel(): string
    {
        if ($this->balance->balance()->isZero()) {
            return 'cost.balance.even';
        }

        return $this->isRefund() ? 'cost.balance.refund' : 'cost.balance.due';
    }
}
