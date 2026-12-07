<?php

declare(strict_types=1);

namespace App\Service\Demo;

use App\Entity\BillingPeriod;
use App\Entity\Cost;
use App\Entity\CostCategory;
use App\Entity\DeviceHistory;
use App\Entity\MeterDevice;
use App\Entity\MeterReading;
use App\Entity\Payment;
use App\Entity\Room;
use App\Entity\Unit;
use App\Enum\CostKind;
use App\Enum\MeterKind;
use App\Repository\BillingPeriodRepository;
use App\Repository\CostCategoryRepository;
use App\Repository\CostRepository;
use App\Repository\DeviceHistoryRepository;
use App\Repository\MeterDeviceRepository;
use App\Repository\MeterReadingRepository;
use App\Repository\PaymentRepository;
use App\Service\PaymentSchedule;
use App\ValueObject\DemoRequest;
use App\ValueObject\Money;
use App\ValueObject\Quantity;

/**
 * Die Abrechnungen des Demo-Bestands: drei Perioden mit allem, was dazugehört.
 *
 * Drei und nicht eine. Eine einzelne Periode hat nichts, womit sie sich vergleichen
 * ließe — und der Vergleich zweier Perioden ist der Grund, warum es diese Anwendung gibt.
 *
 * Höchstens ein Jahr je Periode, und die letzten beiden liegen in der Messreihe. Verglichen
 * werden immer zwei Perioden; läge nur eine davon im gemessenen Zeitraum, bliebe die
 * Gegenüberstellung leer. Und es sollen Jahre sein, soweit der Bestand sie hergibt: Zwei
 * Perioden aus verschiedenen Jahreszeiten unterscheiden sich im Verbrauch um ein Vielfaches,
 * und vor lauter jahreszeitlichen Sprüngen fiele der eine Raum, um den es geht, nicht mehr auf.
 *
 * Der abgerechnete Verbrauch folgt der Kälte — bei einem Raum nicht. Wie viel eine
 * Periode kostet, hängt daran, wie kalt es darin war; die Gradtagzahl derselben Wetterreihe,
 * aus der auch die Messwerte entstehen, gibt das her. Ein Raum springt in der letzten
 * Periode heraus, ohne dass es dort kälter gewesen wäre — genau das ist der Fall, den die
 * Gegenüberstellung finden soll. Ohne ihn zeigte der Demo-Bestand eine Auswertung, die immer
 * nur „alles in Ordnung" sagt.
 *
 * Umgerechnet wird nichts. Der Verbrauch entsteht hier aus dem Wettermodell und nicht
 * aus der gemessenen Heizaktivität; die beiden bleiben zwei getrennte Größen, die einander
 * gegenübergestellt werden.
 *
 * Ein Gerätewechsel und ein Schätzwert. Beides kommt in jeder echten Abrechnung vor,
 * und beides muss die Anwendung ausweisen, statt es glattzuziehen.
 *
 * Mengen, Beträge und Zeiten hier sind Beispielwerte.
 */
final readonly class DemoBilling
{
    /** Der Raum mit dem auffälligen Sprung. */
    private const string CONSPICUOUS = 'Arbeitszimmer';

    /** Der Raum, dessen Erfassungsgerät mitten in der letzten Periode gewechselt wurde. */
    private const string EXCHANGED = 'Bad';

    /** Der Raum, dessen letzte Ablesung geschätzt ist. */
    private const string ESTIMATED = 'Flur';

    /** Der Verbrauch je Raum in der ersten Periode, in Einheiten. */
    private const array BASE_CONSUMPTION = [
        'Wohnzimmer' => 420.0,
        'Küche' => 190.0,
        'Bad' => 260.0,
        'Schlafzimmer' => 130.0,
        'Arbeitszimmer' => 210.0,
        'Flur' => 60.0,
    ];

    /** Die Heizgrenze der Gradtagzahl in Grad Celsius, wie die Vorgabe der Einstellungen. */
    private const float HEATING_LIMIT = 15.0;

    /** Der Sprung des auffälligen Raumes in der letzten Periode: 65 Prozent mehr. */
    private const float JUMP = 1.65;

    /** Die Kostenarten je Periode: Name, Art und Betrag in der ersten Periode. */
    private const array COSTS = [
        ['Heizung Verbrauch', CostKind::Consumption, '1840.00'],
        ['Heizung Grundkosten', CostKind::Base, '610.00'],
        ['Warmwasser', CostKind::Consumption, '395.00'],
        ['Messdienst', CostKind::Other, '128.50'],
    ];

    /** Wie die Kosten von Periode zu Periode steigen. */
    private const array COST_TREND = [1.0, 1.08, 1.19];

    /** Der monatliche Abschlag je Periode. */
    private const array PAYMENTS = ['210.00', '230.00', '255.00'];

    /** So viele Perioden entstehen. */
    private const int COUNT = 3;

    /** Länger als ein Jahr wird eine Periode nicht. */
    private const int MAX_DAYS = 365;

    public function __construct(
        private DemoClimate $climate,
        private BillingPeriodRepository $periods,
        private CostCategoryRepository $categories,
        private CostRepository $costs,
        private PaymentRepository $payments,
        private MeterDeviceRepository $meters,
        private MeterReadingRepository $readings,
        private DeviceHistoryRepository $changes,
        private PaymentSchedule $schedule,
    ) {
    }

    /**
     * Legt Perioden, Kosten, Abschläge, Erfassungsgeräte und Ablesungen an.
     *
     * @param list<Room> $rooms
     *
     * @return list<BillingPeriod> die Perioden, älteste zuerst
     */
    public function install(Unit $unit, array $rooms, DemoRequest $request): array
    {
        $currency = $unit->getProperty()->getCurrency();
        $periods = $this->periods($unit, $request);
        $meters = $this->meters($unit, $rooms, $request);
        $categories = $this->costCategories($unit);

        $shares = $this->shares($periods, $request);

        foreach ($periods as $index => $period) {
            $this->costsOf($period, $index, $currency, $categories);
            $this->readingsOf($period, $index, $shares[$index], $meters, $rooms);
            $this->payments->save(new Payment($unit, Money::of(self::PAYMENTS[$index], $currency), $period->getStartsOn()));
        }

        // Erst wenn alle Sätze stehen: Eine abgeschlossene Periode hält ihre Abschläge fest.
        foreach ($periods as $period) {
            if ($period->isClosed()) {
                $period->freezePayments($this->schedule->forPeriod($period));
                $this->periods->save($period);
            }
        }

        return $periods;
    }

    /**
     * Drei gleich lange Perioden, die letzte endet mit dem Bestand.
     *
     * @return list<BillingPeriod>
     */
    private function periods(Unit $unit, DemoRequest $request): array
    {
        $periods = [];
        $end = $request->until->setTime(0, 0);

        $length = $this->lengthOf($request);

        for ($index = 0; $index < self::COUNT; ++$index) {
            $starts = $end->modify(\sprintf('-%d days', (self::COUNT - $index) * $length));
            // Der letzte Tag der Periode, nicht der erste der nächsten: Zwei Perioden, die
            // sich einen Tag teilen, gelten einander nicht als Vorgänger.
            $ends = $end->modify(\sprintf('-%d days', (self::COUNT - $index - 1) * $length + 1));

            $period = new BillingPeriod($unit, $this->nameOf($starts, $ends), $starts, $ends);

            // Nur die laufende bleibt offen: An einer geschlossenen Periode wird nichts
            // mehr nachgetragen, und genau das soll der Bestand auch zeigen.
            if (self::COUNT - 1 !== $index) {
                $period->close($ends);
            }

            $this->periods->save($period);
            $periods[] = $period;
        }

        return $periods;
    }

    /**
     * Die Länge einer Periode in Tagen.
     *
     * Höchstens ein Jahr, und höchstens die Hälfte des Bestands: Die letzten beiden
     * Perioden müssen in der Messreihe liegen, sonst hat die Gegenüberstellung nichts zu
     * vergleichen.
     */
    private function lengthOf(DemoRequest $request): int
    {
        return min(self::MAX_DAYS, max(2, intdiv($request->days(), 2)));
    }

    /**
     * Wie viel Kälte auf jede Periode entfiel, im Verhältnis zum Durchschnitt.
     *
     * Die Gradtagzahl entscheidet. Drei Perioden aus einem Jahr fallen in verschiedene
     * Jahreszeiten; ein Verbrauch, der in allen dreien gleich wäre, ließe jeden Raum
     * auffällig aussehen — und dann fiele der eine, der es wirklich ist, nicht mehr auf.
     *
     * @param list<BillingPeriod> $periods
     *
     * @return list<float>
     */
    private function shares(array $periods, DemoRequest $request): array
    {
        $degreeDays = array_map(fn (BillingPeriod $period): float => $this->degreeDays($period, $request->seed), $periods);
        $mean = array_sum($degreeDays) / max(1, \count($degreeDays));

        return array_map(static fn (float $own): float => $mean > 0.0 ? $own / $mean : 1.0, $degreeDays);
    }

    /**
     * Die Gradtagzahl einer Periode aus derselben Wetterreihe, die auch die Messwerte trägt.
     */
    private function degreeDays(BillingPeriod $period, int $seed): float
    {
        $sum = 0.0;

        for ($day = $period->getStartsOn(); $day < $period->endOfRange(); $day = $day->modify('+1 day')) {
            $sum += max(0.0, self::HEATING_LIMIT - $this->climate->meanOf($day, $seed));
        }

        return $sum;
    }

    /**
     * Der Name einer Periode: die beiden Monate, die sie einschließt.
     */
    private function nameOf(\DateTimeImmutable $starts, \DateTimeImmutable $ends): string
    {
        return \sprintf('Abrechnung %s bis %s', $starts->format('m/Y'), $ends->modify('-1 day')->format('m/Y'));
    }

    /**
     * Ein Heizkostenverteiler je Raum — im Bad zwei, weil er gewechselt wurde.
     *
     * @param list<Room> $rooms
     *
     * @return array<string, list<MeterDevice>> je Raumname die Geräte, ältestes zuerst
     */
    private function meters(Unit $unit, array $rooms, DemoRequest $request): array
    {
        $meters = [];

        foreach ($rooms as $index => $room) {
            $device = new MeterDevice($unit, \sprintf('HKV-%04d', 1001 + $index), MeterKind::HeatCostAllocator);
            $device->setRoom($room);
            $device->setInstalledOn($request->until->setTime(0, 0)->modify(\sprintf('-%d days', self::COUNT * self::MAX_DAYS)));
            $this->meters->save($device);

            $meters[$room->getName()] = [$device];
        }

        $meters[self::EXCHANGED][] = $this->exchanged($unit, $meters[self::EXCHANGED][0], $request);

        return $meters;
    }

    /**
     * Der Nachfolger eines gewechselten Geräts.
     *
     * Der Vorgänger wird nicht gelöscht. Seine Ablesungen gehören zur Abrechnung; ohne
     * ihn stünde die Hälfte des Verbrauchs ohne Herkunft da.
     */
    private function exchanged(Unit $unit, MeterDevice $previous, DemoRequest $request): MeterDevice
    {
        // Mitten in der letzten Periode: Ein Wechsel genau zwischen zwei Perioden wäre
        // keiner, den die Abrechnung ausweisen müsste.
        $exchange = $request->until->setTime(0, 0)->modify(\sprintf('-%d days', intdiv($this->lengthOf($request), 2)));
        $previous->setRemovedOn($exchange);
        $previous->setNote('Gerät defekt, im laufenden Abrechnungszeitraum getauscht.');
        $this->meters->save($previous);

        $successor = new MeterDevice($unit, $previous->getNumber().'-N', MeterKind::HeatCostAllocator);
        $successor->setRoom($previous->getRoom());
        $successor->setInstalledOn($exchange);
        $successor->setNote('Nachfolger des getauschten Geräts.');
        $this->meters->save($successor);

        // Der Eintrag über den Wechsel: Ohne ihn stünden zwei Ablesungen desselben Raumes
        // nebeneinander, und niemand wüsste, warum.
        $this->changes->save(new DeviceHistory($previous, $successor, $exchange));

        return $successor;
    }

    /**
     * Die Kostenarten des Objekts.
     *
     * Sie gehören dem Objekt und nicht der Periode. Dreimal dieselbe Art anzulegen
     * ergäbe drei Arten mit demselben Namen, und der Vergleich über die Perioden liefe ins
     * Leere.
     *
     * @return array<string, CostCategory>
     */
    private function costCategories(Unit $unit): array
    {
        $categories = [];

        foreach (self::COSTS as $entry) {
            [$name, $kind] = $entry;

            $category = new CostCategory($unit->getProperty(), $name, $kind);
            $this->categories->save($category);
            $categories[$name] = $category;
        }

        return $categories;
    }

    /**
     * Die Kosten einer Periode.
     *
     * @param array<string, CostCategory> $categories
     */
    private function costsOf(BillingPeriod $period, int $index, string $currency, array $categories): void
    {
        foreach (self::COSTS as $entry) {
            [$name, , $amount] = $entry;

            $this->costs->save(new Cost(
                $period,
                $categories[$name],
                $name,
                Money::of(\sprintf('%.2F', (float) $amount * self::COST_TREND[$index]), $currency),
            ));
        }
    }

    /**
     * Die Ablesungen einer Periode — je Raum eine, im Bad zwei.
     *
     * @param float                            $share  wie viel Kälte auf diese Periode entfiel
     * @param array<string, list<MeterDevice>> $meters
     * @param list<Room>                       $rooms
     */
    private function readingsOf(BillingPeriod $period, int $index, float $share, array $meters, array $rooms): void
    {
        $last = self::COUNT - 1 === $index;

        foreach ($rooms as $room) {
            $name = $room->getName();
            $consumption = self::BASE_CONSUMPTION[$name] * $share;

            // Der auffällige Raum: In der letzten Periode springt der abgerechnete
            // Verbrauch, ohne dass mehr geheizt worden wäre.
            if ($last && self::CONSPICUOUS === $name) {
                $consumption *= self::JUMP;
            }

            if ($last && self::EXCHANGED === $name) {
                $this->split($period, $meters[$name], $consumption);

                continue;
            }

            $reading = new MeterReading($meters[$name][0], $period, Quantity::of(\sprintf('%.1F', $consumption)));
            $reading->setRecordedOn($period->getEndsOn());

            if ($last && self::ESTIMATED === $name) {
                $reading->setEstimated(true);
                $reading->setNote('Wohnung war zum Ablesetermin nicht zugänglich.');
            }

            $this->readings->save($reading);
        }
    }

    /**
     * Der Verbrauch eines gewechselten Geräts, auf Vorgänger und Nachfolger verteilt.
     *
     * @param list<MeterDevice> $devices Vorgänger und Nachfolger
     */
    private function split(BillingPeriod $period, array $devices, float $consumption): void
    {
        $portions = [0.55, 0.45];

        foreach ($devices as $position => $device) {
            $reading = new MeterReading($device, $period, Quantity::of(\sprintf('%.1F', $consumption * $portions[$position])));
            $reading->setRecordedOn($device->getRemovedOn() ?? $period->getEndsOn());
            $reading->setNote(0 === $position ? 'Zwischenablesung beim Gerätetausch.' : 'Ablesung des Nachfolgegeräts.');
            $this->readings->save($reading);
        }
    }
}
