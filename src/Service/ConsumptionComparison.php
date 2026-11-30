<?php

declare(strict_types=1);

namespace App\Service;

use App\Entity\BillingPeriod;
use App\Entity\MeterReading;
use App\Entity\Room;
use App\Entity\Unit;
use App\Enum\ConsumptionColumn;
use App\Enum\MeterKind;
use App\Repository\BillingPeriodRepository;
use App\Repository\DeviceHistoryRepository;
use App\Repository\MeterReadingRepository;
use App\Repository\RoomRepository;
use App\ValueObject\ConsumptionCell;
use App\ValueObject\ConsumptionRow;
use App\ValueObject\ConsumptionSort;
use App\ValueObject\ConsumptionTable;
use App\ValueObject\Quantity;
use App\ValueObject\RoomConsumption;

/**
 * Die Entwicklung des Verbrauchs über die Abrechnungsperioden.
 *
 * Gerechnet wird nicht zum zweiten Mal. Die Summe je Raum und Periode kommt aus
 * `ConsumptionTotals` — derselben Stelle, aus der sie auch die Ablesungsliste und das
 * Raumdetail beziehen. Eine eigene Rechnung hier hieße, dass zwei Ansichten irgendwann
 * verschiedene Zahlen zeigen und niemand sagen kann, welche gilt.
 *
 * Vier Abfragen für die ganze Tabelle, nicht eine je Zelle: Ablesungen, Perioden, Räume,
 * Tauschprotokolle. Bei zwölf Räumen und fünf Abrechnungsjahren wären es sonst sechzig.
 *
 * Nur Heizkostenverteiler. Kubikmeter und Verbrauchseinheiten in einer Zeile wären zwei
 * Größen unter einer Überschrift; Wasser bekommt seine eigene Gegenüberstellung.
 */
final readonly class ConsumptionComparison
{
    /** Die Bezugsdauer der normierten Spalte: „Einheiten je 30 Tage". */
    public const int REFERENCE_DAYS = 30;

    /** Ab dieser Abweichung der Periodenlängen ist der Vergleich nicht mehr roh zu lesen. */
    private const string TOLERANCE = 'billing.period_length_tolerance';

    public function __construct(
        private MeterReadingRepository $readings,
        private BillingPeriodRepository $periods,
        private RoomRepository $rooms,
        private DeviceHistoryRepository $changes,
        private ConsumptionTotals $totals,
        private SettingService $settings,
    ) {
    }

    public function forUnit(Unit $unit, ConsumptionSort $sort, MeterKind $kind = MeterKind::HeatCostAllocator): ConsumptionTable
    {
        $periods = $this->chronological($this->periods->findForUnit($unit));
        $byPeriod = $this->readingsByPeriod($unit, $kind);
        $changeDays = $this->changeDaysByRoom($unit);

        $rows = [];

        foreach ($this->roomsOf($unit, $byPeriod) as $key => $room) {
            $rows[] = new ConsumptionRow($room, $this->cellsOf($key, $room, $periods, $byPeriod, $changeDays));
        }

        usort($rows, $sort->compare(...));

        return new ConsumptionTable(
            $periods,
            $rows,
            $this->sumRow($periods, $rows),
            $sort,
            $this->lengthsDiffer($periods),
            self::REFERENCE_DAYS,
        );
    }

    /**
     * Die Perioden in Zeitrichtung.
     *
     * Die Tabelle liest sich von links nach rechts wie die Jahre vergehen; das Repository
     * liefert sie für die Übersicht mit der jüngsten zuerst. Hier wird ausdrücklich
     * geordnet und nicht auf die Reihenfolge von dort vertraut — sie gilt für eine andere
     * Ansicht und darf sich dort ändern.
     *
     * @param list<BillingPeriod> $periods
     *
     * @return list<BillingPeriod>
     */
    private function chronological(array $periods): array
    {
        usort($periods, static fn (BillingPeriod $left, BillingPeriod $right): int => $left->getStartsOn() <=> $right->getStartsOn());

        return $periods;
    }

    /**
     * Die Entwicklung eines einzelnen Raums — dieselbe Zeile wie in der Tabelle.
     *
     * Sie wird nicht zweitgerechnet: Das Raumdetail zeigt genau die Zahlen, die auch der
     * Vergleich zeigt. Zwei Wege dorthin ergäben irgendwann zwei Zahlen.
     */
    public function forRoom(Room $room, MeterKind $kind = MeterKind::HeatCostAllocator): ConsumptionRow
    {
        $table = $this->forUnit($room->getUnit(), ConsumptionSort::byColumn(ConsumptionColumn::Room), $kind);

        foreach ($table->rows as $row) {
            if ($row->room?->getId() === $room->getId()) {
                return $row;
            }
        }

        // Ein Raum ohne Erfassungsgerät hat trotzdem Perioden — sie stehen leer da, und das
        // ist die Auskunft, auf die es ankommt.
        return new ConsumptionRow($room, array_map(ConsumptionCell::unmeasured(...), $table->periods));
    }

    /**
     * Die Zellen eines Raums über alle Perioden.
     *
     * @param list<BillingPeriod>                      $periods
     * @param array<int, list<RoomConsumption>>        $byPeriod
     * @param array<int, list<\DateTimeImmutable>>     $changeDays
     *
     * @return list<ConsumptionCell>
     */
    private function cellsOf(int $key, ?Room $room, array $periods, array $byPeriod, array $changeDays): array
    {
        $cells = [];

        foreach ($periods as $period) {
            $total = $this->totalOf($byPeriod[(int) $period->getId()] ?? [], $key);

            // Ohne Erfassungsgerät gibt es keinen Wert — und keine Null. Null hieße „nicht
            // geheizt", und das steht hier nicht fest.
            $cells[] = null === $total
                ? ConsumptionCell::unmeasured($period)
                : new ConsumptionCell(
                    $period,
                    $total->total,
                    $total->total->scaledTo(max($period->days(), 1), self::REFERENCE_DAYS),
                    $total->readings,
                    $total->isEstimated(),
                    $this->changedIn($period, $changeDays[$key] ?? []),
                );
        }

        return $cells;
    }

    /**
     * Die Summenzeile über alle Räume — je Periode die Summe der gemessenen Zellen.
     *
     * Eine Periode, in der kein einziger Raum gemessen wurde, bleibt auch in der Summe
     * leer. Eine Null dort behauptete, das Haus habe nicht geheizt.
     *
     * @param list<BillingPeriod>  $periods
     * @param list<ConsumptionRow> $rows
     */
    private function sumRow(array $periods, array $rows): ConsumptionRow
    {
        $cells = [];

        foreach ($periods as $index => $period) {
            $sum = null;
            $readings = [];
            $estimated = false;
            $changed = false;

            foreach ($rows as $row) {
                $cell = $row->cells[$index] ?? null;

                if (!$cell instanceof ConsumptionCell || !$cell->total instanceof Quantity) {
                    continue;
                }

                $sum = null === $sum ? $cell->total : $sum->plus($cell->total);
                $readings = array_merge($readings, $cell->readings);
                $estimated = $estimated || $cell->estimated;
                $changed = $changed || $cell->deviceChange;
            }

            $cells[] = null === $sum
                ? ConsumptionCell::unmeasured($period)
                : new ConsumptionCell(
                    $period,
                    $sum,
                    $sum->scaledTo(max($period->days(), 1), self::REFERENCE_DAYS),
                    $readings,
                    $estimated,
                    $changed,
                );
        }

        return new ConsumptionRow(null, $cells);
    }

    /**
     * Die Summe dieses Raums in dieser Periode — oder nichts, wenn er dort keine hatte.
     *
     * @param list<RoomConsumption> $totals
     */
    private function totalOf(array $totals, int $key): ?RoomConsumption
    {
        foreach ($totals as $total) {
            if ((int) $total->room?->getId() === $key) {
                return $total;
            }
        }

        return null;
    }

    /**
     * Die Räume der Tabelle: die der Einheit, dazu der Sammelposten ohne Raumzuordnung,
     * sofern es dort Ablesungen gibt.
     *
     * @param array<int, list<RoomConsumption>> $byPeriod
     *
     * @return array<int, ?Room>
     */
    private function roomsOf(Unit $unit, array $byPeriod): array
    {
        $rooms = [];

        foreach ($this->rooms->findForUnit($unit) as $room) {
            $rooms[(int) $room->getId()] = $room;
        }

        foreach ($byPeriod as $totals) {
            foreach ($totals as $total) {
                if ($total->isUnassigned() && !\array_key_exists(0, $rooms)) {
                    // Sie fehlen in der Gegenüberstellung mit der eigenen Messung, nicht in
                    // der Abrechnung — hier gehören sie hin, gesammelt und benannt.
                    $rooms[0] = null;
                }
            }
        }

        return $rooms;
    }

    /**
     * Die Summen je Periode, aus der einen Abfrage über alle Ablesungen der Einheit.
     *
     * @return array<int, list<RoomConsumption>>
     */
    private function readingsByPeriod(Unit $unit, MeterKind $kind): array
    {
        /** @var array<int, list<MeterReading>> $grouped */
        $grouped = [];

        foreach ($this->readings->findForUnit($unit) as $reading) {
            if ($reading->getDevice()->getKind() === $kind) {
                $grouped[(int) $reading->getPeriod()->getId()][] = $reading;
            }
        }

        return array_map($this->totals->perRoom(...), $grouped);
    }

    /**
     * Die Wechseltage je Raum — für das Zeichen an der Zelle.
     *
     * @return array<int, list<\DateTimeImmutable>>
     */
    private function changeDaysByRoom(Unit $unit): array
    {
        $days = [];

        foreach ($this->changes->findForUnit($unit) as $change) {
            $days[(int) $change->getRoom()?->getId()][] = $change->getChangedOn();
        }

        return $days;
    }

    /**
     * @param list<\DateTimeImmutable> $days
     */
    private function changedIn(BillingPeriod $period, array $days): bool
    {
        foreach ($days as $day) {
            if ($period->covers($day)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Ob die Perioden so verschieden lang sind, dass der Rohwertvergleich hinkt.
     *
     * @param list<BillingPeriod> $periods
     */
    private function lengthsDiffer(array $periods): bool
    {
        if (\count($periods) < 2) {
            return false;
        }

        $lengths = array_map(static fn (BillingPeriod $period): int => $period->days(), $periods);
        $longest = max($lengths);

        if ($longest <= 0) {
            return false;
        }

        return ($longest - min($lengths)) / $longest * 100 > $this->settings->getInt(self::TOLERANCE);
    }
}
