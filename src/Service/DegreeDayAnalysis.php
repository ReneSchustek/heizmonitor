<?php

declare(strict_types=1);

namespace App\Service;

use App\Entity\Unit;
use App\Enum\ConsumptionColumn;
use App\ValueObject\ConsumptionRow;
use App\ValueObject\ConsumptionSort;
use App\ValueObject\ConsumptionTable;
use App\ValueObject\DegreeDayCell;
use App\ValueObject\DegreeDayRow;
use App\ValueObject\DegreeDayTable;
use App\ValueObject\WeatherSummary;

/**
 * Verbrauch gegen Heizgradtage, je Raum und Periode.
 *
 * Die Kennzahl, die einen kalten von einem verschwenderischen Winter unterscheidet. Ein
 * höherer Verbrauch in einem kälteren Jahr ist keine Auffälligkeit; wer das nicht trennt,
 * sucht die Ursache am falschen Ende.
 *
 * Die Verbrauchszahlen kommen aus `ConsumptionComparison` — derselben Summenbildung wie
 * überall sonst. Eine zweite Rechnung hier ergäbe irgendwann eine zweite Zahl.
 *
 * Ohne Wetterdaten bleibt die Spalte leer. Kein Ersatzwert und keine Herleitung aus
 * Innentemperaturen: Was die Anwendung selbst misst, ist die Wirkung des Heizens und nicht
 * das Wetter draußen.
 */
final readonly class DegreeDayAnalysis
{
    public function __construct(
        private ConsumptionComparison $comparison,
        private WeatherService $weather,
        private DegreeDays $degreeDays,
    ) {
    }

    public function forUnit(Unit $unit): DegreeDayTable
    {
        $table = $this->comparison->forUnit($unit, ConsumptionSort::byColumn(ConsumptionColumn::Room));
        $summaries = $this->summariesFor($table);

        return new DegreeDayTable(
            $unit,
            $table->periods,
            array_map(fn (ConsumptionRow $row): DegreeDayRow => $this->rowOf($row, $summaries), $table->rows),
            $this->rowOf($table->total, $summaries),
            $this->degreeDays->heatingLimit(),
            $this->degreeDays->reference(),
        );
    }

    /**
     * Das Wetter je Periode — einmal geholt und an jede Zeile gereicht.
     *
     * Eine Abfrage je Raum und Periode ergäbe bei zwölf Räumen und fünf Abrechnungsjahren
     * sechzig Abfragen für eine Seite.
     *
     * @return array<int, WeatherSummary>
     */
    private function summariesFor(ConsumptionTable $table): array
    {
        $summaries = [];

        foreach ($table->periods as $period) {
            $summaries[(int) $period->getId()] = $this->weather->forPeriod($period);
        }

        return $summaries;
    }

    /**
     * @param array<int, WeatherSummary> $summaries
     */
    private function rowOf(ConsumptionRow $row, array $summaries): DegreeDayRow
    {
        $cells = [];

        foreach ($row->cells as $cell) {
            $key = (int) $cell->period->getId();
            $cells[] = new DegreeDayCell($cell->period, $summaries[$key], $cell->total);
        }

        return new DegreeDayRow($row->room, $cells);
    }
}
