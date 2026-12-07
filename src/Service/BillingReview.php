<?php

declare(strict_types=1);

namespace App\Service;

use App\Entity\BillingDocument;
use App\Entity\BillingDocumentValue;
use App\Entity\BillingPeriod;
use App\Enum\ConsumptionColumn;
use App\Repository\BillingDocumentRepository;
use App\Repository\CostRepository;
use App\Repository\DeviceHistoryRepository;
use App\Repository\MeterDeviceRepository;
use App\Repository\MeterReadingRepository;
use App\Repository\RoomRepository;
use App\Service\Review\BillingCheck;
use App\ValueObject\ConsumptionSort;
use App\ValueObject\Money;
use App\ValueObject\Quantity;
use App\ValueObject\ReviewInput;
use App\ValueObject\ReviewReport;
use App\ValueObject\ReviewThresholds;
use Symfony\Component\Clock\ClockInterface;
use Symfony\Component\DependencyInjection\Attribute\AutowireIterator;

/**
 * Die maschinelle Prüfung einer Abrechnung.
 *
 * Sie rechnet und ändert nichts. Die Prüfung ist wiederholbar; sie schreibt keine Zeile
 * und hebt keinen Wert auf. Was sie feststellt, steht im Bericht und sonst nirgends.
 *
 * Sie stellt fest, ob die Zahlen zueinander passen — nicht, ob die Abrechnung rechtmäßig
 * ist. Das eine ist Rechenarbeit, das andere eine Bewertung, und die trifft kein Programm.
 *
 * Die Eingaben werden einmal zusammengetragen. Jede Regel bekommt dasselbe Wertobjekt;
 * zwölf Regeln mit je eigenen Abfragen ergäben zwölf Runden zur Datenbank für eine Seite.
 */
final readonly class BillingReview
{
    private const string ROUNDING = 'review.rounding_tolerance';

    private const string ESTIMATE_SHARE = 'review.estimate_share';

    private const string CONSUMPTION_JUMP = 'review.consumption_jump';

    private const string DISABLED = 'review.disabled_rules';

    /**
     * @param iterable<BillingCheck> $checks
     */
    public function __construct(
        #[AutowireIterator('app.billing_check')]
        private iterable $checks,
        private BillingDocumentRepository $documents,
        private CostRepository $costs,
        private MeterReadingRepository $readings,
        private MeterDeviceRepository $devices,
        private DeviceHistoryRepository $changes,
        private RoomRepository $rooms,
        private PaymentSchedule $payments,
        private ConsumptionComparison $comparison,
        private DeviceChain $chain,
        private SettingService $settings,
        private ClockInterface $clock,
    ) {
    }

    public function forPeriod(BillingPeriod $period): ReviewReport
    {
        $input = $this->inputFor($period);
        $results = [];

        foreach ($this->checks as $check) {
            if ($input->thresholds->allows($check->key())) {
                $results = [...$results, ...$check->check($input)];
            }
        }

        return new ReviewReport($period, $input->document, $results, $this->clock->now());
    }

    /**
     * Alles, was die Regeln brauchen — aus einer Runde Abfragen.
     */
    private function inputFor(BillingPeriod $period): ReviewInput
    {
        $unit = $period->getUnit();
        $devices = $this->devices->findForUnit($unit);
        $document = $this->documents->findForPeriod($period);
        [$consumption, $previous, $previousDays] = $this->consumptionOf($period);

        return new ReviewInput(
            $period,
            $document,
            $this->valuesOf($document),
            $this->costs->findForPeriod($period),
            $this->payments->forPeriod($period),
            $this->readings->findForPeriod($period),
            $devices,
            $this->rooms->findForUnit($unit),
            $this->chain->defectsIn($devices, $this->changes->findForUnit($unit)),
            $consumption,
            $previous,
            $this->thresholdsFor($period),
            $previousDays,
        );
    }

    /**
     * Der abgerechnete Verbrauch dieser und der vorhergehenden Periode.
     *
     * Aus derselben Summenbildung wie überall sonst; eine eigene Rechnung hier ergäbe
     * irgendwann eine zweite Zahl.
     *
     * @return array{0: ?Quantity, 1: ?Quantity, 2: ?int}
     */
    private function consumptionOf(BillingPeriod $period): array
    {
        $cells = $this->comparison
            ->forUnit($period->getUnit(), ConsumptionSort::byColumn(ConsumptionColumn::Room))
            ->total->cells;

        $current = null;
        $previous = null;
        $previousDays = null;

        foreach ($cells as $cell) {
            if ($cell->period->getId() === $period->getId()) {
                $current = $cell->total;

                break;
            }

            if ($cell->isMeasured()) {
                $previous = $cell->total;
                $previousDays = $cell->days();
            }
        }

        return [$current, $previous, $previousDays];
    }

    /**
     * Die erkannten Werte, nach Feld gebündelt.
     *
     * @return array<string, list<BillingDocumentValue>>
     */
    private function valuesOf(?BillingDocument $document): array
    {
        if (!$document instanceof BillingDocument) {
            return [];
        }

        $byField = [];

        foreach ($document->getValues() as $value) {
            $byField[$value->getField()->value][] = $value;
        }

        return $byField;
    }

    private function thresholdsFor(BillingPeriod $period): ReviewThresholds
    {
        $disabled = array_values(array_filter(array_map(
            trim(...),
            explode(',', $this->settings->getText(self::DISABLED)),
        )));

        return new ReviewThresholds(
            Money::of($this->settings->raw(self::ROUNDING), $period->getProperty()->getCurrency()),
            $this->settings->getInt(self::ESTIMATE_SHARE),
            $this->settings->getInt(self::CONSUMPTION_JUMP),
            $disabled,
        );
    }
}
