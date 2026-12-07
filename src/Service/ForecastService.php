<?php

declare(strict_types=1);

namespace App\Service;

use App\Entity\BillingPeriod;
use App\Entity\MeterReading;
use App\Entity\Room;
use App\Enum\ConsumptionColumn;
use App\Enum\MeterKind;
use App\Repository\MeterReadingRepository;
use App\Service\Forecast\ForecastMethod;
use App\ValueObject\ConsumptionCell;
use App\ValueObject\ConsumptionSort;
use App\ValueObject\ForecastInput;
use App\ValueObject\ForecastOverview;
use App\ValueObject\ForecastRange;
use App\ValueObject\Quantity;
use Symfony\Component\DependencyInjection\Attribute\AutowireIterator;

/**
 * Die Hochrechnung auf das Ende der laufenden Abrechnungsperiode.
 *
 * Alle anwendbaren Verfahren nebeneinander, nicht eines. Wenn linear 1.140 und
 * wetterbereinigt 980 Einheiten ergibt, ist der Unterschied die eigentliche Information;
 * eine einzelne Zahl täuschte eine Genauigkeit vor, die es nicht gibt.
 *
 * Ein Verfahren ohne Voraussetzungen liefert keinen Ersatzwert, sondern steht mit
 * seinem Grund daneben. Die Oberfläche kann dann sagen, was fehlt — und wer es beschafft,
 * bekommt beim nächsten Aufruf eine Zahl mehr.
 *
 * Die Grundlage kommt aus derselben Stelle wie überall: die abgeschlossenen Perioden
 * aus `ConsumptionComparison`, der Zwischenstand aus den Ablesungen. Heizaktivität geht
 * nirgends ein.
 */
final readonly class ForecastService
{
    /**
     * @param iterable<ForecastMethod> $methods
     */
    public function __construct(
        #[AutowireIterator('app.forecast_method')]
        private iterable $methods,
        private ConsumptionComparison $comparison,
        private MeterReadingRepository $readings,
        private CostForecastService $costs,
        private WeatherService $weather,
    ) {
    }

    /**
     * Die Hochrechnung der Wohnung und ihrer Räume — aus einer Abfragerunde.
     *
     * Gradtaganteil und Witterungsverhältnis kommen aus den Wetterdaten, sofern es welche
     * gibt. Beide lassen sich für die Prüfstrecke ausdrücklich setzen; ohne Wetterquelle
     * werden die beiden witterungsabhängigen Verfahren nicht angeboten.
     */
    public function forPeriod(BillingPeriod $period, ?float $degreeDayShare = null, ?float $weatherRatio = null): ForecastOverview
    {
        $table = $this->comparison->forUnit($period->getUnit(), ConsumptionSort::byColumn(ConsumptionColumn::Room));
        $interim = $this->interimByRoom($period);
        $degreeDayShare ??= $this->shareFrom($period, $interim);
        $rooms = [];
        $ratios = [];

        foreach ($table->rows as $row) {
            $reading = $interim[(int) $row->room?->getId()] ?? null;

            $rooms[] = $this->collect(new ForecastInput(
                $period,
                $row->room,
                $reading?->getConsumption(),
                $reading?->getRecordedOn(),
                $this->closedPeriods($row->cells, $period),
                $degreeDayShare,
                $weatherRatio ?? $this->ratioFor($period, $this->closedPeriods($row->cells, $period), $ratios),
            ), $row->room);
        }

        $ratio = $weatherRatio ?? $this->ratioFor($period, $this->closedPeriods($table->total->cells, $period), $ratios);
        $unit = $this->collect($this->unitInput($period, $table->total->cells, $interim, $degreeDayShare, $ratio), null);
        $hasWeather = null !== $degreeDayShare || null !== $ratio;

        return new ForecastOverview($period, $unit, $rooms, $hasWeather, $this->costs->forPeriod($period, $unit, $table));
    }

    /**
     * Die Hochrechnung eines einzelnen Raums.
     */
    public function forRoom(BillingPeriod $period, Room $room, ?float $degreeDayShare = null): ?ForecastRange
    {
        foreach ($this->forPeriod($period, $degreeDayShare)->rooms as $range) {
            if ($range->room?->getId() === $room->getId()) {
                return $range;
            }
        }

        return null;
    }

    /**
     * Lässt jedes Verfahren selbst entscheiden — und hält fest, warum eines nicht kann.
     */
    private function collect(ForecastInput $input, ?Room $room): ForecastRange
    {
        $forecasts = [];
        $refusals = [];

        foreach ($this->methods as $method) {
            if ($method->supports($input)) {
                $forecasts[] = $method->forecast($input);

                continue;
            }

            $refusals[$method->key()] = $method->refusal();
        }

        return new ForecastRange($room, $forecasts, $refusals);
    }

    /**
     * Der Anteil der Heizgradtage bis zum frühesten Stichtag der Zwischenablesungen.
     *
     * Ohne Zwischenablesung gibt es keinen Anteil — und ohne vollständige Wetterreihe
     * auch nicht: Ein Anteil aus einer halben Reihe sähe genauso überzeugend aus wie ein
     * belastbarer.
     *
     * @param array<int, MeterReading> $interim
     */
    private function shareFrom(BillingPeriod $period, array $interim): ?float
    {
        $earliest = null;

        foreach ($interim as $reading) {
            $day = $reading->getRecordedOn();
            $earliest = null === $earliest ? $day : min($earliest, $day);
        }

        return $this->weather->degreeDayShare($period, $earliest);
    }

    /**
     * Das Witterungsverhältnis zur letzten gemessenen Periode — je Vergleichsperiode einmal.
     *
     * @param list<ConsumptionCell> $history
     * @param array<int, ?float>    $known
     */
    private function ratioFor(BillingPeriod $period, array $history, array &$known): ?float
    {
        $reference = null;

        foreach ($history as $cell) {
            $reference = $cell->total instanceof Quantity ? $cell->period : $reference;
        }

        if (!$reference instanceof BillingPeriod) {
            return null;
        }

        $key = (int) $reference->getId();

        return \array_key_exists($key, $known)
            ? $known[$key]
            : $known[$key] = $this->weather->weatherRatio($period, $reference);
    }

    /**
     * Die Eingaben für die Wohnung: die Summe der Zwischenstände gegen die Summe der
     * abgeschlossenen Perioden.
     *
     * @param list<ConsumptionCell>    $totals
     * @param array<int, MeterReading> $interim
     */
    private function unitInput(BillingPeriod $period, array $totals, array $interim, ?float $degreeDayShare, ?float $weatherRatio): ForecastInput
    {
        $soFar = null;
        $recorded = null;

        foreach ($interim as $reading) {
            $soFar = $soFar instanceof Quantity ? $soFar->plus($reading->getConsumption()) : $reading->getConsumption();
            $day = $reading->getRecordedOn();
            // Der früheste Stichtag gilt: Bis dahin decken alle Werte die Periode ab.
            $recorded = null === $recorded ? $day : min($recorded, $day);
        }

        return new ForecastInput($period, null, $soFar, $recorded, $this->closedPeriods($totals, $period), $degreeDayShare, $weatherRatio);
    }

    /**
     * Die abgeschlossenen Perioden — die laufende gehört nicht in ihre eigene Geschichte.
     *
     * @param list<ConsumptionCell> $cells
     *
     * @return list<ConsumptionCell>
     */
    private function closedPeriods(array $cells, BillingPeriod $period): array
    {
        return array_values(array_filter(
            $cells,
            static fn (ConsumptionCell $cell): bool => $cell->period->getId() !== $period->getId(),
        ));
    }

    /**
     * Die Zwischenstände der laufenden Periode je Raum.
     *
     * Mehrere Geräte eines Raums werden addiert. Ohne Stichtag entsteht kein
     * Zwischenstand: Ohne ihn ließe sich nicht sagen, welchen Teil der Periode der Wert
     * abdeckt, und eine Hochrechnung darauf wäre eine Zahl, die niemand nachrechnen kann.
     *
     * @return array<int, MeterReading>
     */
    private function interimByRoom(BillingPeriod $period): array
    {
        $byRoom = [];

        foreach ($this->readings->findForPeriod($period) as $reading) {
            $room = $reading->getRoom();

            if (!$room instanceof Room || MeterKind::HeatCostAllocator !== $reading->getDevice()->getKind()) {
                continue;
            }

            if (!$reading->getRecordedOn() instanceof \DateTimeImmutable) {
                continue;
            }

            $key = (int) $room->getId();
            $byRoom[$key] = isset($byRoom[$key]) ? $this->merged($byRoom[$key], $reading) : $reading;
        }

        return $byRoom;
    }

    /**
     * Zwei Ablesungen desselben Raums zu einer: Der Verbrauch addiert sich, und es gilt der
     * frühere Stichtag — bis dahin decken beide Werte die Periode ab.
     */
    private function merged(MeterReading $carried, MeterReading $next): MeterReading
    {
        $merged = new MeterReading(
            $carried->getDevice(),
            $carried->getPeriod(),
            $carried->getConsumption()->plus($next->getConsumption()),
        );
        $merged->setRecordedOn(min($carried->getRecordedOn(), $next->getRecordedOn()));
        $merged->setEstimated($carried->isEstimated() || $next->isEstimated());

        return $merged;
    }
}
