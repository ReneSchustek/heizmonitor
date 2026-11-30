<?php

declare(strict_types=1);

namespace App\Service;

use App\Entity\BillingPeriod;
use App\Entity\ForecastRecord;
use App\Entity\Property;
use App\Entity\Room;
use App\Enum\ForecastCheckpoint;
use App\Repository\BillingPeriodRepository;
use App\Repository\ForecastRecordRepository;
use App\Repository\UnitRepository;
use App\ValueObject\Forecast;
use App\ValueObject\ForecastRange;
use Symfony\Component\Clock\ClockInterface;

/**
 * Hält fest, was die Verfahren zu einem Stand der laufenden Periode gesagt haben.
 *
 * Ohne Mitschrift gibt es keine Bewertung. Beim Abschluss einer Periode ersetzt der
 * abgerechnete Wert den Zwischenstand; die Grundlage, auf der ein Verfahren nach einem
 * Drittel gerechnet hat, ist dann fort. Rückwirkend nachzurechnen hieße, sie zu erfinden.
 *
 * Je Prüfpunkt genau einmal. Ein zweiter Eintrag desselben Punktes verschöbe später den
 * Mittelwert der Bewertung, ohne dass eine neue Beobachtung hinzugekommen wäre.
 *
 * Der Sammelposten ohne Raumzuordnung wird nicht mitgeschrieben. Er ist kein Raum;
 * seine Zeile stünde neben der Einheit unter demselben leeren Raum und wäre von ihr nicht
 * mehr zu unterscheiden.
 */
final readonly class ForecastDiary
{
    public function __construct(
        private UnitRepository $units,
        private BillingPeriodRepository $periods,
        private ForecastService $forecasts,
        private ForecastRecordRepository $records,
        private ClockInterface $clock,
    ) {
    }

    /**
     * Schreibt für jede laufende Periode dieses Objekts mit, was heute erreicht ist.
     *
     * @return int wie viele Einträge entstanden sind
     */
    public function record(Property $property): int
    {
        $today = $this->clock->now()->setTime(0, 0);
        $written = [];

        foreach ($this->units->findActiveFor($property) as $unit) {
            $period = $this->periods->findCoveringDay($unit, $today);

            if ($period instanceof BillingPeriod && !$period->isClosed()) {
                $written = [...$written, ...$this->recordPeriod($period, $today)];
            }
        }

        $this->records->saveAll($written);

        return \count($written);
    }

    /**
     * @return list<ForecastRecord>
     */
    private function recordPeriod(BillingPeriod $period, \DateTimeImmutable $today): array
    {
        $checkpoint = ForecastCheckpoint::reachedBy($this->shareOf($period, $today));
        $overview = $this->forecasts->forPeriod($period);
        $entries = $this->entriesFor($period, $overview->unit, null, $checkpoint, $today);

        foreach ($overview->rooms as $range) {
            $room = $range->room;

            if ($room instanceof Room) {
                $entries = [...$entries, ...$this->entriesFor($period, $range, $room, $checkpoint, $today)];
            }
        }

        return $entries;
    }

    /**
     * @return list<ForecastRecord>
     */
    private function entriesFor(
        BillingPeriod $period,
        ForecastRange $range,
        ?Room $room,
        ForecastCheckpoint $checkpoint,
        \DateTimeImmutable $today,
    ): array {
        if ($range->isEmpty() || $this->records->hasCheckpoint($period, $room, $checkpoint)) {
            return [];
        }

        return array_map(
            static fn (Forecast $forecast): ForecastRecord => new ForecastRecord(
                $period,
                $room,
                $checkpoint,
                $forecast->method,
                $forecast->value,
                $forecast->confidence,
                $forecast->supportPoints,
                $today,
            ),
            $range->forecasts,
        );
    }

    /**
     * Der Anteil der Periode, der heute hinter uns liegt — der heutige Tag zählt mit.
     */
    private function shareOf(BillingPeriod $period, \DateTimeImmutable $today): float
    {
        $elapsed = (int) $period->getStartsOn()->diff($today)->days + 1;

        return min($elapsed, $period->days()) / max($period->days(), 1);
    }
}
