<?php

declare(strict_types=1);

namespace App\Service;

use App\Entity\BillingPeriod;
use App\Entity\Cost;
use App\Entity\Room;
use App\Enum\CostKind;
use App\Enum\MeterKind;
use App\Repository\CostRepository;
use App\Repository\MeterReadingRepository;
use App\Repository\RoomRepository;
use App\ValueObject\CostSplit;
use App\ValueObject\Money;
use App\ValueObject\Quantity;
use App\ValueObject\RoomConsumption;
use App\ValueObject\RoomCostShare;

/**
 * Die Aufteilung der Kosten einer Periode auf die Räume.
 *
 * Aus Verbrauchseinheiten allein folgt kein Betrag. Fehlen die erforderlichen Daten, wird
 * nicht gerechnet; die Prüfung geschieht vorab und liefert im Zweifel den Grund zurück. Die
 * Vorlage entscheidet nichts davon.
 *
 * Zwei Bezugsgrößen, weil es zwei Kostenarten gibt. Verbrauchskosten folgen den
 * abgelesenen Einheiten, Grundkosten der Wohnfläche. Grundkosten nach Verbrauch zu verteilen
 * hieße, sie zu Verbrauchskosten zu erklären — dann bräuchte es den Verteilerschlüssel gar
 * nicht.
 *
 * Es ist die Aufteilung der eigenen Wohnung, nicht die des Hauses. Was der Abrechner
 * zwischen den Parteien verteilt hat, steht auf seiner Abrechnung und wird hier nicht
 * nachgebaut. Verteilt wird ausschließlich der Betrag, der auf diese Einheit entfällt.
 */
final readonly class CostDistribution
{
    public function __construct(
        private CostRepository $costs,
        private RoomRepository $rooms,
        private MeterReadingRepository $readings,
        private ConsumptionTotals $totals,
    ) {
    }

    public function forPeriod(BillingPeriod $period): CostSplit
    {
        $costs = $this->costs->findForPeriod($period);
        $incomplete = $this->incompletenessOf($costs);

        if (null !== $incomplete) {
            return CostSplit::refused($incomplete);
        }

        $currency = $costs[0]->getAmount()->currency;
        $base = $this->sumOf($costs, CostKind::Base, $currency);
        $consumption = $this->sumOf($costs, CostKind::Consumption, $currency);

        $rooms = $this->rooms->findForUnit($period->getUnit());
        $totals = $this->heatingTotals($period);

        // Sonst trügen die übrigen Räume still die Kosten der nicht zugeordneten Geräte.
        if (!$consumption->isZero() && $this->hasUnassignedUse($totals)) {
            return CostSplit::refused('cost.split_refused.unassigned_readings');
        }

        $units = $this->unitsByRoom($totals);
        $totalUnits = $this->sumOfUnits($units);
        $totalArea = $this->sumOfAreas($rooms);

        $missing = $this->missingBasis($rooms, $base, $consumption, $totalUnits, $totalArea);

        if (null !== $missing) {
            return $missing;
        }

        return CostSplit::of(
            $this->sharesOf($rooms, $units, $totalUnits, $totalArea, $base, $consumption),
            $base,
            $consumption,
            $totalUnits,
            $totalArea,
        );
    }

    /**
     * Was an der Kostenstruktur fehlt — oder nichts, wenn sie vollständig ist.
     *
     * @param list<Cost> $costs
     */
    private function incompletenessOf(array $costs): ?string
    {
        if ([] === $costs) {
            return 'cost.split_refused.no_costs';
        }

        $currency = $costs[0]->getAmount()->currency;

        foreach ($costs as $cost) {
            if ($cost->getAmount()->currency !== $currency) {
                return 'cost.split_refused.mixed_currency';
            }

            // Eine Position ohne Zuordnung hat keine Bezugsgröße, nach der sie sich
            // verteilen ließe.
            if (CostKind::Other === $cost->getKind()) {
                return 'cost.split_refused.unclassified_costs';
            }

            if (null === $cost->getCategory()->getDistributionKey()) {
                return 'cost.split_refused.no_distribution_key';
            }
        }

        return null;
    }

    /**
     * Die fehlende Bezugsgröße — oder nichts, wenn beide Kostenarten verteilbar sind.
     *
     * @param list<Room>      $rooms
     * @param ?numeric-string $totalArea
     */
    private function missingBasis(array $rooms, Money $base, Money $consumption, ?Quantity $totalUnits, ?string $totalArea): ?CostSplit
    {
        if (!$consumption->isZero() && (!$totalUnits instanceof Quantity || $totalUnits->isZero())) {
            return CostSplit::refused('cost.split_refused.no_consumption');
        }

        if ($base->isZero()) {
            return null;
        }

        $withoutArea = array_values(array_map(
            static fn (Room $room): string => $room->getName(),
            array_filter($rooms, static fn (Room $room): bool => null === $room->getArea()),
        ));

        if ([] !== $withoutArea) {
            return CostSplit::refused('cost.split_refused.missing_area', $withoutArea);
        }

        return null === $totalArea || 0 === bccomp($totalArea, '0', 2)
            ? CostSplit::refused('cost.split_refused.no_area')
            : null;
    }

    /**
     * @param list<Room>           $rooms
     * @param array<int, Quantity> $units
     * @param ?numeric-string      $totalArea
     *
     * @return list<RoomCostShare>
     */
    private function sharesOf(array $rooms, array $units, ?Quantity $totalUnits, ?string $totalArea, Money $base, Money $consumption): array
    {
        $shares = [];

        foreach ($rooms as $room) {
            $roomUnits = $units[(int) $room->getId()] ?? null;
            $unitsPermille = $this->permilleOfQuantity($roomUnits, $totalUnits);
            $areaPermille = $this->permilleOfArea($room->getArea(), $totalArea);

            $shares[] = new RoomCostShare(
                $room,
                $roomUnits,
                $unitsPermille,
                $room->getArea(),
                $areaPermille,
                $this->partOf($consumption, $unitsPermille),
                $this->partOf($base, $areaPermille),
            );
        }

        return $shares;
    }

    /**
     * Der Teil eines Betrags, der auf einen Anteil in Tausendsteln entfällt.
     *
     * Ohne Anteil kein Betrag — und nicht ein Tausendstel, weil die Rechnung sonst durch
     * null teilte.
     */
    private function partOf(Money $total, int $permille): Money
    {
        return $permille > 0 ? $total->inRatio($permille, 1000) : Money::zero($total->currency);
    }

    /**
     * Der Anteil einer Menge an der Summe, in Tausendsteln.
     */
    private function permilleOfQuantity(?Quantity $part, ?Quantity $total): int
    {
        if (!$part instanceof Quantity || !$total instanceof Quantity || $total->isZero()) {
            return 0;
        }

        return (int) bcdiv(bcmul($part->amount, '1000', Quantity::SCALE), $total->amount, 0);
    }

    /**
     * @param ?numeric-string $part
     * @param ?numeric-string $total
     */
    private function permilleOfArea(?string $part, ?string $total): int
    {
        if (null === $part || null === $total || 0 === bccomp($total, '0', 2)) {
            return 0;
        }

        return (int) bcdiv(bcmul($part, '1000', 2), $total, 0);
    }

    /**
     * Die abgelesenen Verbrauchseinheiten je Raum — aus derselben Summenbildung wie überall.
     *
     * Nur Heizkostenverteiler. Wasser hat seine eigene Abrechnung und seinen eigenen
     * Preis; es in dieselbe Verteilung zu ziehen mischte zwei Größen.
     *
     * @return list<RoomConsumption>
     */
    private function heatingTotals(BillingPeriod $period): array
    {
        $readings = array_values(array_filter(
            $this->readings->findForPeriod($period),
            static fn ($reading): bool => MeterKind::HeatCostAllocator === $reading->getDevice()->getKind(),
        ));

        return $this->totals->perRoom($readings);
    }

    /**
     * @param list<RoomConsumption> $totals
     */
    private function hasUnassignedUse(array $totals): bool
    {
        foreach ($totals as $total) {
            if ($total->isUnassigned() && !$total->total->isZero()) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param list<RoomConsumption> $totals
     *
     * @return array<int, Quantity>
     */
    private function unitsByRoom(array $totals): array
    {
        $units = [];

        foreach ($totals as $total) {
            if ($total->room instanceof Room) {
                $units[(int) $total->room->getId()] = $total->total;
            }
        }

        return $units;
    }

    /**
     * @param array<int, Quantity> $units
     */
    private function sumOfUnits(array $units): ?Quantity
    {
        $sum = null;

        foreach ($units as $quantity) {
            $sum = $sum instanceof Quantity ? $sum->plus($quantity) : $quantity;
        }

        return $sum;
    }

    /**
     * @param list<Room> $rooms
     *
     * @return ?numeric-string
     */
    private function sumOfAreas(array $rooms): ?string
    {
        $sum = null;

        foreach ($rooms as $room) {
            $area = $room->getArea();

            if (null !== $area) {
                $sum = bcadd($sum ?? '0', $area, 2);
            }
        }

        return $sum;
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
}
