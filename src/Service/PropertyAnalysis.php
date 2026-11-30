<?php

declare(strict_types=1);

namespace App\Service;

use App\Entity\PropertyBilling;
use App\Entity\Unit;
use App\Enum\ConsumptionColumn;
use App\Repository\PropertyBillingRepository;
use App\ValueObject\ConsumptionSort;
use App\ValueObject\PropertyShare;
use App\ValueObject\Quantity;

/**
 * Die eigene Wohnung im Verhältnis zur Liegenschaft, über die Abrechnungsperioden.
 *
 * Ausschließlich Summen. Aus einer Hausabrechnung werden keine Namen, keine
 * Wohnungskennungen und keine Einzelverbräuche fremder Parteien übernommen, denn das sind
 * Daten Dritter. Bekannt sind nur die eingetragenen Gesamtwerte und die eigenen Zahlen.
 *
 * Der eigene Anteil in Prozent ist die Auskunft. Steigt er, während der Gesamtverbrauch
 * gleich bleibt, hat sich etwas verschoben — an der eigenen Wohnung oder an der Verteilung.
 * Welches von beidem, sagt die Zahl nicht.
 */
final readonly class PropertyAnalysis
{
    public function __construct(
        private PropertyBillingRepository $totals,
        private BillingOverview $overview,
        private ConsumptionComparison $comparison,
    ) {
    }

    /**
     * @return list<PropertyShare> chronologisch
     */
    public function forUnit(Unit $unit): array
    {
        $measured = $this->measuredByPeriod($unit);

        return array_map(
            fn (PropertyBilling $totals): PropertyShare => new PropertyShare(
                $totals->getPeriod(),
                $totals->getHeatingCosts(),
                $totals->getWaterCosts(),
                $totals->getTotalUnits(),
                $this->overview->costsOf($totals->getPeriod()),
                $measured[(int) $totals->getPeriod()->getId()] ?? null,
            ),
            $this->totals->findForUnit($unit),
        );
    }

    /**
     * Der eigene abgerechnete Verbrauch je Periode — aus derselben Summenbildung wie überall.
     *
     * @return array<int, ?Quantity>
     */
    private function measuredByPeriod(Unit $unit): array
    {
        $cells = $this->comparison
            ->forUnit($unit, ConsumptionSort::byColumn(ConsumptionColumn::Room))
            ->total->cells;

        $measured = [];

        foreach ($cells as $cell) {
            $measured[(int) $cell->period->getId()] = $cell->total;
        }

        return $measured;
    }
}
