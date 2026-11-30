<?php

declare(strict_types=1);

namespace App\Service;

use App\Entity\BillingPeriod;
use App\Enum\ComparisonRefusal;
use App\Enum\ConsumptionColumn;
use App\Enum\DivergenceVerdict;
use App\Enum\PeriodPreset;
use App\Repository\BillingPeriodRepository;
use App\Repository\RoomRepository;
use App\ValueObject\AnalysisPeriod;
use App\ValueObject\ConsumptionCell;
use App\ValueObject\ConsumptionSort;
use App\ValueObject\DivergenceReport;
use App\ValueObject\HeatingActivity;
use App\ValueObject\IntervalSummary;
use App\ValueObject\RoomDivergence;
use Symfony\Component\Clock\ClockInterface;

/**
 * Die Gegenüberstellung von eigener Messung und fremder Abrechnung.
 *
 * Der Gegenstand des Projekts — und die Stelle, an der der größte Fehler naheliegt: aus
 * zwei Zahlen eine dritte zu machen. Hier geschieht das nicht. Beide Reihen werden mit sich
 * selbst verglichen, nie miteinander; verglichen werden die Veränderungsraten, und ihr
 * Abstand steht in Prozentpunkten.
 *
 * Ohne tragfähige Grundlage kein Vergleich. Deckt die eigene Messung zu wenig der
 * Periode ab, gibt es keine Prozentzahl — sie sähe genauso überzeugend aus wie eine
 * belastbare. Ebenso wenig ohne Vorperiode: Eine Veränderungsrate braucht zwei Werte.
 *
 * Gerechnet wird nicht zum zweiten Mal. Die Heizaktivität kommt aus
 * `HeatingActivityReader`, der Verbrauch aus `ConsumptionComparison` — denselben Stellen,
 * aus denen auch Temperaturanalyse und Verbrauchsvergleich lesen.
 */
final readonly class DivergenceAnalysis
{
    private const string MINIMUM_COVERAGE = 'comparison.minimum_coverage';
    private const string NOTICEABLE = 'comparison.divergence_noticeable';
    private const string PRONOUNCED = 'comparison.divergence_pronounced';

    /** Dieselbe Schwelle wie im Verbrauchsvergleich — zwei Zahlen dafür wären eine zu viel. */
    private const string LENGTH_TOLERANCE = 'billing.period_length_tolerance';

    public function __construct(
        private BillingPeriodRepository $periods,
        private RoomRepository $rooms,
        private RoomAnalysis $analysis,
        private HeatingActivityReader $activity,
        private ConsumptionComparison $consumption,
        private SettingService $settings,
        private ClockInterface $clock,
    ) {
    }

    public function forPeriod(BillingPeriod $period): DivergenceReport
    {
        $previous = $this->periods->findBefore($period);
        $current = $this->activityByRoom($period);
        $before = null === $previous ? [] : $this->activityByRoom($previous);
        $consumption = $this->consumptionByRoom($period);
        $previousConsumption = null === $previous ? [] : $this->consumptionByRoom($previous);

        $rooms = [];

        foreach ($this->rooms->findForUnit($period->getUnit()) as $room) {
            $key = (int) $room->getId();
            $rooms[] = $this->divergenceOf(
                $current[$key] ?? new HeatingActivity($room, $period),
                $before[$key] ?? null,
                $consumption[$key] ?? null,
                $previousConsumption[$key] ?? null,
                null !== $previous,
            );
        }

        return new DivergenceReport($period, $previous, $rooms, $this->clock->now(), $this->minimumCoverage());
    }

    /**
     * Setzt die beiden Reihen nebeneinander und stuft den Abstand ein.
     */
    private function divergenceOf(
        HeatingActivity $activity,
        ?HeatingActivity $previousActivity,
        ?ConsumptionCell $consumption,
        ?ConsumptionCell $previousConsumption,
        bool $hasPrevious,
    ): RoomDivergence {
        $tolerance = $this->settings->getInt(self::LENGTH_TOLERANCE);
        $refusal = $this->refusalFor($activity, $previousActivity, $consumption, $previousConsumption, $hasPrevious);
        $divergence = new RoomDivergence($activity, $previousActivity, $consumption, $previousConsumption, $refusal, null, $tolerance);

        if (null !== $refusal) {
            return $divergence;
        }

        return new RoomDivergence(
            $activity,
            $previousActivity,
            $consumption,
            $previousConsumption,
            null,
            $this->verdictFor($divergence->divergence()),
            $tolerance,
            $this->settings->getInt(self::NOTICEABLE),
            $this->settings->getInt(self::PRONOUNCED),
        );
    }

    /**
     * Warum ein Vergleich nicht angeboten wird — oder nichts, wenn er tragfähig ist.
     *
     * Ein Schätzwert ist kein Grund zur Verweigerung: Der Vergleich wird angeboten und
     * gekennzeichnet. Wer ihn deshalb nicht sähe, verlöre die Auskunft, die ihn gerade
     * interessiert.
     */
    private function refusalFor(
        HeatingActivity $activity,
        ?HeatingActivity $previousActivity,
        ?ConsumptionCell $consumption,
        ?ConsumptionCell $previousConsumption,
        bool $hasPrevious,
    ): ?ComparisonRefusal {
        if (!$hasPrevious || null === $previousActivity || null === $previousConsumption) {
            return ComparisonRefusal::NoPreviousPeriod;
        }

        if (!$consumption?->isMeasured() || !$previousConsumption->isMeasured()) {
            return ComparisonRefusal::NoConsumption;
        }

        if ($activity->isEmpty() || $previousActivity->isEmpty()) {
            return ComparisonRefusal::NoActivity;
        }

        $minimum = $this->minimumCoverage() / 100;

        return $activity->coverage() < $minimum || $previousActivity->coverage() < $minimum
            ? ComparisonRefusal::LowCoverage
            : null;
    }

    /**
     * Die Einstufung des Abstands. Die Schwellen sind Einstellungen — was auffällig ist,
     * hängt am Haus und nicht am Programm.
     */
    private function verdictFor(?float $divergence): DivergenceVerdict
    {
        if (null === $divergence) {
            return DivergenceVerdict::Unremarkable;
        }

        $distance = abs($divergence);

        return match (true) {
            $distance >= $this->settings->getInt(self::PRONOUNCED) => DivergenceVerdict::Pronounced,
            $distance >= $this->settings->getInt(self::NOTICEABLE) => DivergenceVerdict::Noticeable,
            default => DivergenceVerdict::Unremarkable,
        };
    }

    /**
     * Die Heizaktivität je Raum über eine Abrechnungsperiode.
     *
     * Die Abdeckung kommt aus der Temperaturanalyse: Sie weiß, für wie viele Tage der
     * Periode überhaupt Messwerte vorliegen. Ohne diese Zahl wäre die Heizdauer eine
     * Jahreskennzahl, die vielleicht aus vier Monaten stammt.
     *
     * @return array<int, HeatingActivity>
     */
    private function activityByRoom(BillingPeriod $period): array
    {
        $from = $period->getStartsOn();
        $until = $period->endOfRange();
        $property = $period->getProperty();
        $summaries = $this->activity->between($property, $from, $until);
        $activity = [];

        foreach ($this->analysis->of($property, $this->analysisPeriod($period)) as $metrics) {
            $key = (int) $metrics->room->getId();
            $summary = $summaries[$key] ?? new IntervalSummary();

            $activity[$key] = new HeatingActivity(
                $metrics->room,
                $period,
                $summary->seconds,
                $summary->valveAverage,
                $metrics->days,
                $summary->algorithms,
            );
        }

        return $activity;
    }

    /**
     * Der Zeitraum der Periode als Auswertungszeitraum.
     *
     * Er liegt auf ganzen Tagen; damit tragen die verdichteten Tageskennzahlen die
     * Auswertung, und ein Abrechnungsjahr liest 365 Zeilen statt Millionen.
     */
    private function analysisPeriod(BillingPeriod $period): AnalysisPeriod
    {
        return new AnalysisPeriod(
            PeriodPreset::BillingYear,
            \DateTimeImmutable::createFromInterface($period->getStartsOn())->setTime(0, 0),
            \DateTimeImmutable::createFromInterface($period->endOfRange())->setTime(0, 0),
        );
    }

    /**
     * Der abgerechnete Verbrauch je Raum — aus derselben Stelle wie der Verbrauchsvergleich.
     *
     * @return array<int, ConsumptionCell>
     */
    private function consumptionByRoom(BillingPeriod $period): array
    {
        $table = $this->consumption->forUnit($period->getUnit(), ConsumptionSort::byColumn(ConsumptionColumn::Room));
        $cells = [];

        foreach ($table->rows as $row) {
            $cell = $row->cellOf((int) $period->getId());

            if (null !== $row->room && null !== $cell) {
                $cells[(int) $row->room->getId()] = $cell;
            }
        }

        return $cells;
    }

    private function minimumCoverage(): int
    {
        return $this->settings->getInt(self::MINIMUM_COVERAGE);
    }
}
