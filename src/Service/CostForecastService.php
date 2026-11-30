<?php

declare(strict_types=1);

namespace App\Service;

use App\Entity\BillingPeriod;
use App\Entity\Cost;
use App\Enum\CostKind;
use App\Repository\BillingPeriodRepository;
use App\Repository\CostRepository;
use App\ValueObject\ConsumptionTable;
use App\ValueObject\CostForecast;
use App\ValueObject\ForecastRange;
use App\ValueObject\Money;
use App\ValueObject\Quantity;

/**
 * Was die laufende Periode voraussichtlich kostet.
 *
 * Gerechnet wird nur bei vollständiger Kostenstruktur der Vorperiode. Fehlen die
 * Grundkosten, fehlt einer Kostenart ihr Verteilerschlüssel oder steht eine Position ohne
 * Zuordnung da, entfällt die Prognose mit Angabe des Grundes. Eine Kostenzahl auf halber
 * Grundlage ist das Erste, was in einem Gespräch mit dem Abrechner auseinanderfällt.
 *
 * Nur der verbrauchsabhängige Anteil wird skaliert. Grundkosten fallen an, ob geheizt
 * wird oder nicht; sie mit dem Verbrauch hochzurechnen wäre der häufigste Rechenfehler in
 * dieser Sache.
 *
 * Die Spannweite der Verbrauchsprognose trägt sich in die Kosten durch. Ein Einzelbetrag
 * täuschte eine Genauigkeit vor, die schon die Verbrauchsprognose nicht hat.
 */
final readonly class CostForecastService
{
    public function __construct(
        private BillingPeriodRepository $periods,
        private CostRepository $costs,
    ) {
    }

    /**
     * @param ConsumptionTable $table die schon gerechnete Entwicklung der Einheit — die
     *                                Vorperiode wird daraus gelesen und nicht neu abgefragt
     */
    public function forPeriod(BillingPeriod $period, ForecastRange $consumption, ConsumptionTable $table): CostForecast
    {
        if ($consumption->isEmpty()) {
            return CostForecast::refused('forecast.cost_refused.no_consumption_forecast');
        }

        $previous = $this->periods->findBefore($period);

        if (!$previous instanceof BillingPeriod) {
            return CostForecast::refused('forecast.cost_refused.no_previous_period');
        }

        $costs = $this->costs->findForPeriod($previous);
        $incomplete = $this->incompletenessOf($costs);

        if (null !== $incomplete) {
            return CostForecast::refused($incomplete);
        }

        $measured = $this->totalOf($table, $previous);

        if (!$measured instanceof Quantity || $measured->isZero()) {
            return CostForecast::refused('forecast.cost_refused.no_previous_consumption');
        }

        return $this->projected($costs, $measured, $consumption);
    }

    /**
     * Was an der Kostenstruktur fehlt — oder nichts, wenn sie vollständig ist.
     *
     * @param list<Cost> $costs
     */
    private function incompletenessOf(array $costs): ?string
    {
        if ([] === $costs) {
            return 'forecast.cost_refused.no_costs';
        }

        $currency = $costs[0]->getAmount()->currency;

        foreach ($costs as $cost) {
            if ($cost->getAmount()->currency !== $currency) {
                return 'forecast.cost_refused.mixed_currency';
            }

            // Eine Position ohne Zuordnung lässt sich weder festschreiben noch skalieren.
            if (CostKind::Other === $cost->getKind()) {
                return 'forecast.cost_refused.unclassified_costs';
            }

            if (null === $cost->getCategory()->getDistributionKey()) {
                return 'forecast.cost_refused.no_distribution_key';
            }
        }

        if (!$this->hasKind($costs, CostKind::Base)) {
            return 'forecast.cost_refused.no_base_costs';
        }

        return $this->hasKind($costs, CostKind::Consumption) ? null : 'forecast.cost_refused.no_consumption_costs';
    }

    /**
     * @param list<Cost> $costs
     */
    private function hasKind(array $costs, CostKind $kind): bool
    {
        foreach ($costs as $cost) {
            if ($cost->getKind() === $kind) {
                return true;
            }
        }

        return false;
    }

    /**
     * Grundkosten unverändert, Verbrauchskosten im Verhältnis der Prognose zum Vorjahr.
     *
     * @param list<Cost> $costs
     */
    private function projected(array $costs, Quantity $measured, ForecastRange $consumption): CostForecast
    {
        $currency = $costs[0]->getAmount()->currency;
        $base = $this->sumOf($costs, CostKind::Base, $currency);
        $variable = $this->sumOf($costs, CostKind::Consumption, $currency);

        $lowest = $consumption->lowest();
        $highest = $consumption->highest();
        \assert(null !== $lowest && null !== $highest);

        return CostForecast::between(
            $base->plus($variable->inRatio($this->permille($lowest->value, $measured), 1000)),
            $base->plus($variable->inRatio($this->permille($highest->value, $measured), 1000)),
            $base,
            $variable,
        );
    }

    /**
     * Das Verhältnis zweier Mengen in Tausendsteln.
     *
     * Ganzzahlig und nicht als Gleitkommazahl: Ein Faktor wie 1,07 ist schon gerundet,
     * bevor er den Betrag berührt.
     *
     * @return positive-int
     */
    private function permille(Quantity $forecast, Quantity $measured): int
    {
        return max((int) bcdiv(bcmul($forecast->amount, '1000', Quantity::SCALE), $measured->amount, 0), 1);
    }

    /**
     * @param list<Cost> $costs
     */
    private function sumOf(array $costs, CostKind $kind, string $currency): Money
    {
        $sum = Money::zero($currency);

        foreach ($costs as $cost) {
            if ($cost->getKind() === $kind) {
                $sum = $sum->plus($cost->getAmount());
            }
        }

        return $sum;
    }

    /**
     * Der abgerechnete Gesamtverbrauch einer Periode — aus derselben Summenbildung wie
     * überall sonst.
     */
    private function totalOf(ConsumptionTable $table, BillingPeriod $period): ?Quantity
    {
        foreach ($table->total->cells as $cell) {
            if ($cell->period->getId() === $period->getId()) {
                return $cell->total;
            }
        }

        return null;
    }
}
