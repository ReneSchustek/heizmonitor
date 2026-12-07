<?php

declare(strict_types=1);

namespace App\Service;

use App\Entity\BillingPeriod;
use App\Entity\Cost;
use App\Entity\Unit;
use App\Enum\ConsumptionColumn;
use App\Repository\BillingPeriodRepository;
use App\Repository\CostRepository;
use App\ValueObject\ConsumptionSort;
use App\ValueObject\CostBreakdown;
use App\ValueObject\CostShare;
use App\ValueObject\CostTrend;
use App\ValueObject\CostTrendEntry;
use App\ValueObject\Money;
use App\ValueObject\Quantity;

/**
 * Die Kostenseite einer Abrechnung: Aufteilung nach Kostenart und Verlauf über die Perioden.
 *
 * Der Preis je Verbrauchseinheit ist die Zahl, die den Verlauf lesbar macht. Eine
 * gestiegene Gesamtsumme kann am eigenen Verhalten liegen; ein gestiegener Preis je Einheit
 * liegt es nicht. Ohne diese Trennung sucht man die Ursache am falschen Ende.
 *
 * Die Verbrauchszahlen kommen aus `ConsumptionComparison` — derselben Summenbildung wie
 * überall sonst. Eine zweite Rechnung hier ergäbe irgendwann eine zweite Zahl, und niemand
 * könnte sagen, welche gilt.
 */
final readonly class CostAnalysis
{
    public function __construct(
        private CostRepository $costs,
        private BillingPeriodRepository $periods,
        private PaymentSchedule $payments,
        private BillingOverview $overview,
        private ConsumptionComparison $comparison,
    ) {
    }

    /**
     * Die Kostenarten einer Periode mit ihrem Anteil an der Summe.
     */
    public function breakdownFor(BillingPeriod $period): CostBreakdown
    {
        $costs = $this->costs->findForPeriod($period);
        $balance = $this->overview->of($period);

        return new CostBreakdown($period, $this->sharesOf($costs, $balance->costs), $balance);
    }

    /**
     * Kosten, Abschläge, Saldo und Preis je Einheit über alle Perioden dieser Einheit.
     */
    public function trendFor(Unit $unit): CostTrend
    {
        $table = $this->comparison->forUnit($unit, ConsumptionSort::byColumn(ConsumptionColumn::Room));
        $measured = [];

        foreach ($table->total->cells as $cell) {
            $measured[(int) $cell->period->getId()] = $cell->total;
        }

        return new CostTrend($unit, $this->entriesOf($unit, $measured));
    }

    /**
     * @param array<int, ?Quantity> $measured
     *
     * @return list<CostTrendEntry>
     */
    private function entriesOf(Unit $unit, array $measured): array
    {
        $periods = $this->periods->findForUnit($unit);
        usort($periods, static fn (BillingPeriod $left, BillingPeriod $right): int => $left->getStartsOn() <=> $right->getStartsOn());

        return array_map(
            fn (BillingPeriod $period): CostTrendEntry => new CostTrendEntry(
                $period,
                $this->overview->costsOf($period),
                $this->payments->forPeriod($period),
                $measured[(int) $period->getId()] ?? null,
                $this->breakdownFor($period)->consumptionCosts(),
            ),
            $periods,
        );
    }

    /**
     * Die Posten, nach Kostenart gebündelt und nach Betrag absteigend.
     *
     * Gebündelt wird nach der benannten Kostenart und nicht nach Grund- und Verbrauchskosten:
     * „Wartung" und „Gerätemiete" sind beides Grundkosten und trotzdem zwei Positionen, über
     * die getrennt zu reden sich lohnt.
     *
     * @param list<Cost> $costs
     *
     * @return list<CostShare>
     */
    private function sharesOf(array $costs, Money $total): array
    {
        /** @var array<string, CostShare> $shares */
        $shares = [];

        foreach ($costs as $cost) {
            $key = $cost->getCategory()->getName();
            $carried = $shares[$key] ?? null;
            $amount = null === $carried ? $cost->getAmount() : $carried->amount->plus($cost->getAmount());

            $shares[$key] = new CostShare($key, $cost->getKind(), $amount, $this->permilleOf($amount, $total));
        }

        $ordered = array_values($shares);
        usort($ordered, static fn (CostShare $left, CostShare $right): int => $right->amount->compareTo($left->amount));

        return $ordered;
    }

    /**
     * Der Anteil eines Betrags an der Summe, in Tausendsteln.
     */
    private function permilleOf(Money $amount, Money $total): int
    {
        return $total->isZero() ? 0 : (int) bcdiv(bcmul($amount->amount, '1000', Money::SCALE), $total->amount, 0);
    }
}
