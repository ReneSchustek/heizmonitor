<?php

declare(strict_types=1);

namespace App\Service;

use App\Entity\BillingDocument;
use App\Entity\BillingPeriod;
use App\Entity\HeatingInterval;
use App\Entity\MeterDevice;
use App\Entity\Property;
use App\Entity\SmartHomeDevice;
use App\Enum\AnomalyKind;
use App\Enum\BillingField;
use App\Enum\Capability;
use App\Enum\ConsumptionColumn;
use App\Enum\MeasurementMetric;
use App\Repository\AnomalyRuleRepository;
use App\Repository\BillingDocumentRepository;
use App\Repository\BillingPeriodRepository;
use App\Repository\HeatingIntervalRepository;
use App\Repository\MeasurementRepository;
use App\Repository\MeterDeviceRepository;
use App\Repository\SmartHomeDeviceRepository;
use App\ValueObject\AnomalyBilling;
use App\ValueObject\AnomalyInput;
use App\ValueObject\AnomalyPolicy;
use App\ValueObject\ConsumptionSort;
use App\ValueObject\RoomTile;
use Symfony\Component\Clock\ClockInterface;

/**
 * Trägt die Eingaben eines Prüflaufs einmal zusammen.
 *
 * Alle Regeln teilen sich eine Abfragerunde. Fragte jede Regel selbst, ginge je Regel eine
 * Runde zur Datenbank, und das im Fünf-Minuten-Takt.
 *
 * Der häufige Lauf holt nur, was er braucht. Eine Verbrauchsauffälligkeit ändert sich
 * nicht im Minutentakt; die Abrechnungsdaten dafür alle fünf Minuten zu holen wäre Last
 * ohne Erkenntnis.
 */
final readonly class AnomalyInputFactory
{
    /**
     * So weit zurück reichen die Intervalle, die der Lauf ansieht.
     *
     * Gewählter Richtwert, nicht gemessen.
     */
    private const string RECENT = '-2 days';

    /**
     * So weit zurück reicht die Erfahrung, gegen die ein Intervall verglichen wird.
     *
     * Gewählter Richtwert, nicht gemessen.
     */
    private const string HISTORY = '-90 days';

    public function __construct(
        private RoomOverview $overview,
        private SmartHomeDeviceRepository $devices,
        private MeasurementRepository $measurements,
        private HeatingIntervalRepository $intervals,
        private AnomalyRuleRepository $rules,
        private BillingPeriodRepository $periods,
        private BillingDocumentRepository $documents,
        private MeterDeviceRepository $meters,
        private ConsumptionComparison $comparison,
        private DivergenceAnalysis $divergence,
        private SettingService $settings,
        private ClockInterface $clock,
    ) {
    }

    public function for(Property $property, bool $liveOnly = false): AnomalyInput
    {
        $moment = $this->clock->now();
        $tiles = $this->overview->tilesFor($property);
        $devices = $this->devices->findForProperty($property);

        return new AnomalyInput(
            $property,
            $moment,
            $tiles,
            $devices,
            $this->windowStates($property, $devices),
            $this->intervalsByRoom($tiles, $moment),
            $this->meanMinutesByRoom($tiles, $moment),
            $liveOnly ? [] : $this->billingsOf($property),
            new AnomalyPolicy($this->rules->findForProperty($property), $this->thresholds()),
        );
    }

    /**
     * Der Fensterzustand je Gerät — `null`, wo keiner gemeldet wird.
     *
     * Ohne Kontakt keine Aussage über ein Fenster. Der Unterschied zwischen „zu" und
     * „unbekannt" trägt die Regel für offene Fenster bei laufender Heizung.
     *
     * @param list<SmartHomeDevice> $devices
     *
     * @return array<int, ?bool>
     */
    private function windowStates(Property $property, array $devices): array
    {
        $values = $this->measurements->latestPerDevice($property, MeasurementMetric::Window);
        $states = [];

        foreach ($devices as $device) {
            $id = (int) $device->getId();
            $states[$id] = $device->can(Capability::WindowRead) && isset($values[$id])
                ? $values[$id] > 0.0
                : null;
        }

        return $states;
    }

    /**
     * Die jüngsten Heizintervalle je Raum.
     *
     * @param list<RoomTile> $tiles
     *
     * @return array<int, list<HeatingInterval>>
     */
    private function intervalsByRoom(array $tiles, \DateTimeImmutable $moment): array
    {
        $from = $moment->modify(self::RECENT);
        $byRoom = [];

        foreach ($tiles as $tile) {
            $byRoom[(int) $tile->room->getId()] = $this->intervals->findForRoomBetween($tile->room, $from, $moment);
        }

        return $byRoom;
    }

    /**
     * Das eigene Mittel eines Raums über die zurückliegenden Monate, in Minuten.
     *
     * Ein Raum wird mit sich selbst verglichen. Ein Bad heizt anders als ein
     * Schlafzimmer; eine gemeinsame Schwelle erzeugte im einen täglich Hinweise und im
     * anderen nie einen.
     *
     * @param list<RoomTile> $tiles
     *
     * @return array<int, float>
     */
    private function meanMinutesByRoom(array $tiles, \DateTimeImmutable $moment): array
    {
        $from = $moment->modify(self::HISTORY);
        $means = [];

        foreach ($tiles as $tile) {
            $finished = array_values(array_filter(
                $this->intervals->findForRoomBetween($tile->room, $from, $moment),
                static fn (HeatingInterval $interval): bool => !$interval->isRunning() && null !== $interval->getSeconds(),
            ));

            if ([] === $finished) {
                continue;
            }

            $seconds = array_sum(array_map(static fn (HeatingInterval $i): int => (int) $i->getSeconds(), $finished));
            // Ausdrücklich als Gleitkomma: PHP gibt bei aufgehender Teilung sonst eine
            // ganze Zahl zurück, und der Vergleich mit der Schwelle rechnet mit Minuten.
            $means[(int) $tile->room->getId()] = (float) ($seconds / \count($finished) / 60);
        }

        return $means;
    }

    /**
     * Was die Abrechnungen beisteuern: je Einheit ihre zuletzt erfasste Periode.
     *
     * @return list<AnomalyBilling>
     */
    private function billingsOf(Property $property): array
    {
        $latest = [];

        // Die jüngste Periode steht zuerst; je Einheit zählt der erste Treffer.
        foreach ($this->periods->findForProperty($property) as $period) {
            $latest[(int) $period->getUnit()->getId()] ??= $period;
        }

        return array_values(array_map($this->billingOf(...), $latest));
    }

    private function billingOf(BillingPeriod $period): AnomalyBilling
    {
        $table = $this->comparison->forUnit($period->getUnit(), ConsumptionSort::byColumn(ConsumptionColumn::Room));
        $change = [];
        $estimated = [];
        $changed = [];

        foreach ($table->rows as $row) {
            $roomId = (int) $row->room?->getId();

            foreach ($row->cells as $cell) {
                if ($cell->period->getId() !== $period->getId()) {
                    continue;
                }

                $change[$roomId] = $row->recent()->percent();
                $estimated[$roomId] = $cell->estimated;
                $changed[$roomId] = $cell->deviceChange;
            }
        }

        return new AnomalyBilling(
            $period,
            $change,
            $estimated,
            $changed,
            $this->divergenceByRoom($period),
            $this->unknownDevices($period),
        );
    }

    /**
     * Der Abstand der Veränderungsraten je Raum, in Prozentpunkten.
     *
     * @return array<int, ?float>
     */
    private function divergenceByRoom(BillingPeriod $period): array
    {
        $distances = [];

        foreach ($this->divergence->forPeriod($period)->rooms as $room) {
            $distances[(int) $room->room()->getId()] = $room->divergence();
        }

        return $distances;
    }

    /**
     * Gerätenummern der Abrechnung, zu denen kein erfasstes Gerät gehört.
     *
     * @return list<string>
     */
    private function unknownDevices(BillingPeriod $period): array
    {
        $document = $this->documents->findForPeriod($period);

        if (!$document instanceof BillingDocument) {
            return [];
        }

        $known = array_map(
            static fn (MeterDevice $device): string => $device->getNumber(),
            $this->meters->findForUnit($period->getUnit()),
        );

        $unknown = [];

        foreach ($document->getValues() as $value) {
            $number = trim((string) $value->effectiveValue());

            if (BillingField::DeviceNumber === $value->getField() && $value->counts()
                && '' !== $number && !\in_array($number, $known, true)) {
                $unknown[] = $number;
            }
        }

        // Über die Werte und nicht über die Schlüssel: Eine Gerätenummer besteht aus Ziffern,
        // und als Feldname würde sie zur Zahl — aus „0123“ würde 123.
        return array_values(array_unique($unknown));
    }

    /**
     * Die Vorgabeschwellen je Art aus den Einstellungen.
     *
     * @return array<string, float>
     */
    private function thresholds(): array
    {
        $thresholds = [];

        foreach (AnomalyKind::cases() as $kind) {
            $setting = $kind->thresholdSetting();

            if (null !== $setting) {
                $thresholds[$kind->value] = $this->settings->getDecimal($setting);
            }
        }

        return $thresholds;
    }
}
