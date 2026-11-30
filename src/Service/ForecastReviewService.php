<?php

declare(strict_types=1);

namespace App\Service;

use App\Entity\ForecastRecord;
use App\Entity\Room;
use App\Entity\Unit;
use App\Enum\ConsumptionColumn;
use App\Enum\ForecastCheckpoint;
use App\Repository\ForecastRecordRepository;
use App\ValueObject\ConsumptionRow;
use App\ValueObject\ConsumptionSort;
use App\ValueObject\ForecastReview;
use App\ValueObject\MethodScore;
use App\ValueObject\Quantity;

/**
 * Welches Hochrechnungsverfahren in dieser Wohnung bisher am nächsten lag.
 *
 * Verglichen wird gegen den eingetretenen Wert, also gegen die abgerechnete Menge der
 * abgeschlossenen Periode — aus derselben Summenbildung wie überall sonst.
 *
 * Bewertet wird nur, was das Tagebuch festgehalten hat. Eine Periode, die abgeschlossen
 * wurde, bevor die Anwendung mitschrieb, fehlt hier. Rückwirkend nachzurechnen, was ein
 * Verfahren damals gesagt hätte, hieße den Zwischenstand von damals zu erfinden.
 */
final readonly class ForecastReviewService
{
    public function __construct(
        private ForecastRecordRepository $records,
        private ConsumptionComparison $comparison,
    ) {
    }

    public function forUnit(Unit $unit): ForecastReview
    {
        $records = $this->records->findClosedForUnit($unit);

        if ([] === $records) {
            return new ForecastReview([], 0);
        }

        $actual = $this->actualByScope($unit);
        $deviations = [];
        $periods = [];

        foreach ($records as $record) {
            $deviation = $this->deviationOf($record, $actual);

            if (null === $deviation) {
                continue;
            }

            $deviations[$record->getMethod().'|'.$record->getCheckpoint()->value][] = $deviation;
            $periods[(int) $record->getPeriod()->getId()] = true;
        }

        return new ForecastReview($this->ranked($deviations), \count($periods));
    }

    /**
     * Der Abstand einer festgehaltenen Prognose zum eingetretenen Wert, in Prozent.
     *
     * Als Betrag. Ein Verfahren, das einmal zu hoch und einmal ebenso weit zu tief lag,
     * hätte mit Vorzeichen eine Abweichung von null und stünde damit vorn.
     *
     * @param array<string, Quantity> $actual
     */
    private function deviationOf(ForecastRecord $record, array $actual): ?float
    {
        $measured = $actual[$this->scopeKeyOf($record)] ?? null;

        if (!$measured instanceof Quantity || $measured->isZero()) {
            return null;
        }

        $reached = $measured->asNumber();

        return abs($record->getValue()->asNumber() - $reached) / $reached * 100;
    }

    /**
     * Die Mittelwerte je Verfahren und Prüfpunkt, das genaueste zuerst.
     *
     * @param array<string, non-empty-list<float>> $deviations
     *
     * @return list<MethodScore>
     */
    private function ranked(array $deviations): array
    {
        $scores = [];

        foreach ($deviations as $key => $values) {
            [$method, $checkpoint] = explode('|', $key, 2);

            $scores[] = new MethodScore(
                $method,
                ForecastCheckpoint::from($checkpoint),
                \count($values),
                array_sum($values) / \count($values),
            );
        }

        usort($scores, static fn (MethodScore $left, MethodScore $right): int => $left->averageDeviation <=> $right->averageDeviation);

        return $scores;
    }

    /**
     * Der eingetretene Verbrauch je Bereich — Räume und die Einheit als Ganzes.
     *
     * @return array<string, Quantity>
     */
    private function actualByScope(Unit $unit): array
    {
        $table = $this->comparison->forUnit($unit, ConsumptionSort::byColumn(ConsumptionColumn::Room));
        $actual = [];

        foreach ($table->rows as $row) {
            // Der Sammelposten ohne Raumzuordnung bekommt keinen Eintrag: Er ist kein Raum,
            // und im Tagebuch stünde er neben der Einheit unter demselben leeren Raum.
            if ($row->room instanceof Room) {
                $this->collectRow($row, (string) $row->room->getId(), $actual);
            }
        }

        $this->collectRow($table->total, 'unit', $actual);

        return $actual;
    }

    /**
     * @param array<string, Quantity> $actual
     */
    private function collectRow(ConsumptionRow $row, string $scope, array &$actual): void
    {
        foreach ($row->cells as $cell) {
            if ($cell->total instanceof Quantity) {
                $actual[$this->scopeKey((int) $cell->period->getId(), $scope)] = $cell->total;
            }
        }
    }

    private function scopeKeyOf(ForecastRecord $record): string
    {
        return $this->scopeKey(
            (int) $record->getPeriod()->getId(),
            null === $record->getRoom() ? 'unit' : (string) $record->getRoom()->getId(),
        );
    }

    private function scopeKey(int $period, string $room): string
    {
        return $period.'#'.$room;
    }
}
