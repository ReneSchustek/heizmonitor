<?php

declare(strict_types=1);

namespace App\Service;

use App\Entity\BillingPeriod;
use App\Entity\Room;
use App\Entity\Unit;
use App\Repository\BillingPeriodRepository;
use App\Repository\RoomRepository;
use App\Service\Simulation\SimulationProcedure;
use App\ValueObject\IntervalSummary;
use App\ValueObject\LocalMidnight;
use App\ValueObject\Money;
use App\ValueObject\SimulationCostEstimate;
use App\ValueObject\SimulationModel;
use App\ValueObject\SimulationRequest;
use App\ValueObject\SimulationResult;
use App\ValueObject\SimulationRoomResult;
use Symfony\Component\Clock\ClockInterface;

/**
 * Führt die Simulation aus: Stützpunkte holen, Verfahren anwenden, Ergebnis zusammenstellen.
 *
 * Das Rechnen steckt nicht hier, sondern in `SimulationProcedure`. Diese Klasse holt
 * Daten und ordnet sie; das Verfahren selbst muss ohne Datenbank nachrechenbar bleiben.
 *
 * Nichts wird abgelegt. Eine Simulation ist keine Messung. Ein gespeichertes Ergebnis
 * fände über kurz oder lang den Weg in eine Auswertung und stünde dort neben Zahlen, die
 * tatsächlich gemessen wurden.
 *
 * Die Kostenangabe hat eine eigene, härtere Voraussetzung als die Heizdauer. Sie braucht
 * eine abgeschlossene Periode mit vollständiger Kostenstruktur. Ohne sie bleibt es bei der
 * Heizdauer, und die Anzeige sagt, warum.
 */
final readonly class SimulationService
{
    /** Wie viele Tage mindestens Stützpunkte liefern müssen. */
    public const string MINIMUM_POINTS = 'simulation.minimum_points';

    /** Wie weit die beobachteten Sollwerte mindestens auseinanderliegen müssen, in Kelvin. */
    public const string MINIMUM_SPREAD = 'simulation.minimum_spread';

    /** Wie weit zurück nach Stützpunkten gesucht wird, in Tagen. */
    public const string LOOKBACK_DAYS = 'simulation.lookback_days';

    public function __construct(
        private SimulationPoints $points,
        private SimulationProcedure $procedure,
        private SettingService $settings,
        private WeatherService $weather,
        private DegreeDays $degreeDays,
        private BillingPeriodRepository $periods,
        private CostDistribution $costs,
        private HeatingActivityReader $activity,
        private RoomRepository $rooms,
        private ClockInterface $clock,
    ) {
    }

    public function simulate(SimulationRequest $request): SimulationResult
    {
        $mean = $request->assumedMean ?? $this->lastYearMean($request);

        if (null === $mean) {
            return SimulationResult::refused(
                $request,
                'simulation.refused.no_outside_temperature',
                SimulationCostEstimate::refused('simulation.cost.refused.no_estimate'),
            );
        }

        // Jeder Tag mit demselben Mittel: Ein angenommener Verlauf wäre eine Erfindung
        // mehr, und die Bandbreite des Ergebnisses trüge sie nicht.
        $degreeDays = $this->degreeDays->forDay($mean) * $request->days();
        $result = SimulationResult::of(
            $request,
            $this->roomsOf($request, $degreeDays),
            SimulationCostEstimate::refused('simulation.cost.refused.no_estimate'),
            $mean,
            $degreeDays,
            null === $request->assumedMean,
        );

        return $result->withCosts($this->costsOf($result));
    }

    /**
     * Das Außentemperaturmittel desselben Zeitraums im Vorjahr — die Vorgabe der Eingabe.
     *
     * Ohne Wetterreihe gibt es keine Vorgabe. Ein geratenes Mittel wäre die Grundlage
     * jeder Zahl auf dieser Seite; es zu erfinden hieße, das ganze Ergebnis zu erfinden.
     */
    public function lastYearMean(SimulationRequest $request): ?float
    {
        if ([] === $request->rooms) {
            return null;
        }

        $lastYear = $request->lastYear();

        return $this->weather
            ->between($request->rooms[0]->getProperty(), $lastYear->from, $lastYear->until->modify('-1 day'))
            ->meanTemperature();
    }

    /**
     * Je Raum ein Modell aus den eigenen Tagen — oder die Erklärung, warum keines entsteht.
     *
     * @return list<SimulationRoomResult>
     */
    private function roomsOf(SimulationRequest $request, float $degreeDays): array
    {
        if ([] === $request->rooms) {
            return [];
        }

        $property = $request->rooms[0]->getProperty();
        $until = $this->clock->now()->setTimezone(new \DateTimeZone($property->getTimezone()))->setTime(0, 0);
        $from = $until->modify(\sprintf('-%d days', $this->settings->getInt(self::LOOKBACK_DAYS)));
        $points = $this->points->forRooms($request->rooms, $from, $until);
        $targets = $this->points->latestTargets($request->rooms);

        $minimumPoints = $this->settings->getInt(self::MINIMUM_POINTS);
        $minimumSpread = $this->settings->getDecimal(self::MINIMUM_SPREAD);

        $results = [];

        foreach ($request->rooms as $room) {
            $key = (int) $room->getId();
            $model = $this->procedure->modelFrom($points[$key] ?? [], $minimumPoints, $minimumSpread);
            $current = $targets[$key] ?? null;

            $results[] = $model->isAvailable() && null !== $current
                ? SimulationRoomResult::of(
                    $room,
                    $model,
                    $current,
                    $model->estimateFor($current, $degreeDays),
                    $model->estimateFor($request->simulatedTarget, $degreeDays),
                )
                : SimulationRoomResult::refused($room, null === $current
                    ? SimulationModel::refused('simulation.refused.no_current_target', $points[$key] ?? [])
                    : $model);
        }

        return $results;
    }

    /**
     * Die Größenordnung des Betrags — oder der Grund, warum es keinen gibt.
     *
     * Der Maßstab ist ein gemessenes Paar aus einer abgeschlossenen Periode: so viele
     * Stunden geheizt, so viel an Verbrauchskosten abgerechnet. Das ist keine Umrechnung von
     * Heizaktivität in Verbrauchseinheiten, sondern die Erfahrung dieses
     * Haushalts — und sie gilt auch nur für ihn.
     */
    private function costsOf(SimulationResult $result): SimulationCostEstimate
    {
        if ($result->isEmpty()) {
            return SimulationCostEstimate::refused('simulation.cost.refused.no_estimate');
        }

        $unit = $this->sharedUnit($result->request->rooms);

        if (!$unit instanceof Unit) {
            return SimulationCostEstimate::refused('simulation.cost.refused.mixed_units');
        }

        $period = $this->latestClosed($unit);

        if (!$period instanceof BillingPeriod) {
            return SimulationCostEstimate::refused('simulation.cost.refused.no_closed_period');
        }

        $split = $this->costs->forPeriod($period);
        $measuredCosts = $split->consumptionCosts;

        if (!$measuredCosts instanceof Money || $measuredCosts->isZero()) {
            return SimulationCostEstimate::refused('simulation.cost.refused.incomplete');
        }

        // Die Verbrauchskosten gelten der ganzen Einheit; also zählen auch alle ihre Räume.
        $measuredHours = $this->hoursIn($period, $this->rooms->findForUnit($unit));

        if ($measuredHours <= 0.0) {
            return SimulationCostEstimate::refused('simulation.cost.refused.no_activity');
        }

        return $this->rangeOf($result, $period, $measuredCosts, $measuredHours);
    }

    /**
     * Die Spanne des Betrags, nach außen auf volle Währungseinheiten gelegt.
     *
     * Nie auf den Cent. „Zwischen 40 und 90 Euro" ist die ehrlichere Aussage als
     * „62,47 Euro" — die zweite sieht aus, als hätte sie jemand ausgerechnet.
     */
    private function rangeOf(SimulationResult $result, BillingPeriod $period, Money $measuredCosts, float $measuredHours): SimulationCostEstimate
    {
        $perHour = $measuredCosts->asNumber() / $measuredHours;
        $change = abs($result->changeHours());
        $band = $result->total(false)->band + $result->total(true)->band;

        return SimulationCostEstimate::of(
            $period,
            $measuredCosts,
            $measuredHours,
            Money::of((string) floor(max(0.0, $change - $band) * $perHour), $measuredCosts->currency),
            Money::of((string) ceil(($change + $band) * $perHour), $measuredCosts->currency),
            $result->savesTime(),
        );
    }

    /**
     * Die Heizstunden dieser Räume in der Periode.
     *
     * @param list<Room> $rooms
     */
    private function hoursIn(BillingPeriod $period, array $rooms): float
    {
        $summaries = $this->activity->between(
            $period->getProperty(),
            LocalMidnight::of($period->getStartsOn(), $period->getProperty()->getTimezone()),
            LocalMidnight::of($period->endOfRange(), $period->getProperty()->getTimezone()),
        );

        $seconds = 0;

        foreach ($rooms as $room) {
            $summary = $summaries[(int) $room->getId()] ?? null;
            $seconds += $summary instanceof IntervalSummary ? $summary->seconds : 0;
        }

        return $seconds / 3600;
    }

    /**
     * Die Einheit, zu der alle gefragten Räume gehören — oder nichts, wenn es mehrere sind.
     *
     * Eine Kostenstruktur gilt je Einheit. Räume aus zwei Wohnungen gegen eine Abrechnung zu
     * halten ergäbe einen Betrag, der zu keiner der beiden gehört.
     *
     * @param list<Room> $rooms
     */
    private function sharedUnit(array $rooms): ?Unit
    {
        $unit = null;

        foreach ($rooms as $room) {
            if (null !== $unit && $room->getUnit()->getId() !== $unit->getId()) {
                return null;
            }

            $unit = $room->getUnit();
        }

        return $unit;
    }

    private function latestClosed(Unit $unit): ?BillingPeriod
    {
        foreach ($this->periods->findForUnit($unit) as $period) {
            if ($period->isClosed()) {
                return $period;
            }
        }

        return null;
    }
}
