<?php

declare(strict_types=1);

namespace App\Service;

use App\Entity\BillingPeriod;
use App\Entity\Cost;
use App\Repository\CostRepository;
use App\ValueObject\BillingBalance;
use App\ValueObject\Money;

/**
 * Kosten, Abschläge und Saldo einer Abrechnungsperiode.
 *
 * Der Saldo ist eine Zwischenzahl, keine Abrechnung. Er stellt gegenüber, was bisher an
 * Kosten erfasst ist und was an Abschlägen fällig war. Solange Positionen fehlen oder eine
 * Lücke in der Abschlagsreihe steht, sagt die Anzeige das dazu — eine Zahl, die aussieht wie
 * ein Ergebnis, aber keines ist, wäre schlimmer als keine.
 *
 * Gerechnet wird nichts über die Summe hinaus. Was der Verteilerschlüssel bedeutet und
 * ob die Abrechnung stimmt, ist Sache der Abrechnungsprüfung — und auch dort wird
 * geprüft, nicht nachgebaut.
 */
final readonly class BillingOverview
{
    public function __construct(
        private CostRepository $costs,
        private PaymentSchedule $payments,
    ) {
    }

    public function of(BillingPeriod $period): BillingBalance
    {
        return new BillingBalance($period, $this->costsOf($period), $this->payments->forPeriod($period));
    }

    /**
     * Die Summe der erfassten Kostenposten.
     *
     * Ein Posten in fremder Währung wird nicht umgerechnet, sondern abgewiesen: Es gibt
     * keinen Kurs in dieser Anwendung, und einen zu erfinden wäre schlimmer, als die
     * Rechnung nicht zu liefern.
     */
    public function costsOf(BillingPeriod $period): Money
    {
        $total = Money::zero($period->getProperty()->getCurrency());

        foreach ($this->costs->findForPeriod($period) as $cost) {
            $total = $total->plus($cost->getAmount());
        }

        return $total;
    }

    /**
     * Die Kostenposten, nach Art gebündelt — Grundkosten, Verbrauchskosten, sonstige.
     *
     * @return array<string, list<Cost>>
     */
    public function byKind(BillingPeriod $period): array
    {
        $grouped = [];

        foreach ($this->costs->findForPeriod($period) as $cost) {
            $grouped[$cost->getKind()->value][] = $cost;
        }

        return $grouped;
    }
}
