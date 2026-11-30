<?php

declare(strict_types=1);

namespace App\Service\Demo;

use App\Enum\Capability;
use App\Enum\DemoDeviceKind;
use App\Enum\MeasurementMetric;
use App\Repository\MeasurementRepository;
use App\ValueObject\DemoDevicePlan;
use App\ValueObject\DemoRequest;
use App\ValueObject\DemoRoomProfile;

/**
 * Die Messreihen des Demo-Bestands — aus einem Wärmemodell, nicht aus Zufallszahlen.
 *
 * Der Raum wird gerechnet, nicht gewürfelt. Je Viertelstunde: Das Ventil öffnet, wenn
 * es unter dem Sollwert liegt; der Raum gewinnt Wärme über den Heizkörper und verliert sie
 * nach draußen. Daraus folgt von selbst, was ein Bestand zeigen soll — das Ventil läuft der
 * Temperatur voraus, die Heizdauer steigt mit der Kälte, und die Nachtabsenkung sieht aus
 * wie eine Nachtabsenkung.
 *
 * Zufallszahlen wären hier das Gegenteil von realistisch. Sie sähen auf jedem Diagramm
 * aus wie Rauschen; an ihnen ließe sich weder die Ableitung von Heizintervallen noch ein
 * Vergleich zweier Räume erproben.
 *
 * Nicht jede Größe braucht denselben Takt. Temperatur und Ventil bewegen sich ständig,
 * der Sollwert zweimal am Tag, die Batterie einmal. Viertelstündlich derselbe Wert füllte
 * die Tabelle, ohne mehr zu sagen.
 */
final readonly class DemoMeasurements
{
    /**
     * Wie viele Zeilen in einer Anweisung geschrieben werden.
     *
     * Gewählter Richtwert, nicht gemessen.
     */
    private const int BATCH = 500;

    /** Wie weit das Ventil je Kelvin Unterschied öffnet, in Prozent: Ein Kelvin öffnet ganz. */
    private const float VALVE_PER_KELVIN = 100.0;

    /** Ein Schritt in Stunden — die Einheit, in der Gewinn und Verlust gerechnet werden. */
    private const float STEP_HOURS = DemoRequest::STEP_MINUTES / 60.0;

    /** Um so viel weicht das zweite Gerät eines Raumes vom ersten ab. */
    private const float DEVICE_OFFSET = 0.2;

    /** Ein offenes Fenster vervielfacht den Verlust. */
    private const float AIRING_LOSS = 5.0;

    /** Die Leistung an der Steckdose. Beispielwert. */
    private const float SOCKET_WATTS = 85.0;

    /** Der Ladezustand am Anfang des Bestands und wie viel davon er verliert: am Ende 65. */
    private const float BATTERY_FULL = 100.0;
    private const float BATTERY_DROP = 35.0;

    /**
     * Das eine Gerät, dessen Batterie zur Neige geht. Es endet bei 12 Prozent und damit unter
     * der Warnschwelle `device.battery_warning` (Vorgabe 20).
     */
    private const float BATTERY_WEAK_START = 45.0;
    private const float BATTERY_WEAK_DROP = 33.0;

    public function __construct(
        private DemoClimate $climate,
        private DemoAiring $airing,
        private MeasurementRepository $measurements,
    ) {
    }

    /**
     * Schreibt die Reihen aller Geräte eines Raumes.
     *
     * @param list<array{plan: DemoDevicePlan, id: int}> $devices die Geräte dieses Raumes
     *
     * @return int wie viele Messwerte entstanden sind
     */
    public function forRoom(DemoRoomProfile $profile, array $devices, DemoRequest $request): int
    {
        $airs = $this->airs($devices);
        $temperature = $profile->comfort;
        $energy = 0.0;
        $written = 0;
        $rows = [];
        $previous = [];

        foreach ($this->moments($request) as $moment) {
            $target = $profile->targetAt((int) $moment->format('G'));
            $outside = $this->climate->at($moment, $request->seed);
            $open = $airs && $this->airing->isOpen($moment, $request->seed);
            $valve = $open ? 0.0 : max(0.0, min(100.0, ($target - $temperature) * self::VALVE_PER_KELVIN));
            $energy += self::SOCKET_WATTS * self::STEP_HOURS / 1000.0;

            foreach ($devices as $index => $entry) {
                $own = $temperature + $index * self::DEVICE_OFFSET;
                $this->pointsOf($entry, $moment, $own, $target, $valve, $open, $energy, $request, $rows, $previous);
            }

            if (\count($rows) >= self::BATCH) {
                $written += $this->measurements->insertMany($rows);
                $rows = [];
            }

            $temperature = $this->stepped($profile, $temperature, $outside, $valve, $open);
        }

        return $written + $this->measurements->insertMany($rows);
    }

    /**
     * Ob in diesem Raum gelüftet wird — dort, wo ein Fensterkontakt hängt.
     *
     * Ein Temperatursturz ohne offenes Fenster daneben wäre im Bestand nicht erklärbar.
     *
     * @param list<array{plan: DemoDevicePlan, id: int}> $devices
     */
    private function airs(array $devices): bool
    {
        foreach ($devices as $entry) {
            if (DemoDeviceKind::WindowContact === $entry['plan']->kind) {
                return true;
            }
        }

        return false;
    }

    /**
     * Der Raum nach einem Schritt: Gewinn über den Heizkörper, Verlust nach draußen.
     */
    private function stepped(DemoRoomProfile $profile, float $temperature, float $outside, float $valve, bool $open): float
    {
        $gain = $profile->gain * $valve / 100.0;
        $loss = $profile->loss * ($temperature - $outside) * ($open ? self::AIRING_LOSS : 1.0);

        return $temperature + ($gain - $loss) * self::STEP_HOURS;
    }

    /**
     * Was ein einzelnes Gerät zu diesem Zeitpunkt meldet.
     *
     * @param array{plan: DemoDevicePlan, id: int}                                                             $entry
     * @param list<array{device: int, measuredAt: \DateTimeImmutable, metric: MeasurementMetric, value: float}> $rows
     * @param array<string, float>                                                                             $previous
     */
    private function pointsOf(array $entry, \DateTimeImmutable $moment, float $temperature, float $target, float $valve, bool $open, float $energy, DemoRequest $request, array &$rows, array &$previous): void
    {
        $plan = $entry['plan'];

        // Die Lücke: Das Gerät meldet in diesen Tagen nichts. Genau das soll die Anwendung
        // aushalten, ohne die fehlende Zeit zu erfinden.
        if ($plan->gap && $this->airing->isMissing($moment)) {
            return;
        }

        match ($plan->kind) {
            DemoDeviceKind::Thermostat => $this->thermostat($plan, $entry['id'], $moment, $temperature, $target, $valve, $request, $rows, $previous),
            DemoDeviceKind::Socket => $this->socket($entry['id'], $moment, $temperature, $energy, $rows),
            DemoDeviceKind::WindowContact => $this->windowContact($plan, $entry['id'], $moment, $open, $request, $rows, $previous),
        };
    }

    /**
     * @param list<array{device: int, measuredAt: \DateTimeImmutable, metric: MeasurementMetric, value: float}> $rows
     * @param array<string, float>                                                                             $previous
     */
    private function thermostat(DemoDevicePlan $plan, int $id, \DateTimeImmutable $moment, float $temperature, float $target, float $valve, DemoRequest $request, array &$rows, array &$previous): void
    {
        $rows[] = $this->row($id, $moment, MeasurementMetric::Temperature, round($temperature, 1));

        if ($plan->has(Capability::ValveRead)) {
            $rows[] = $this->row($id, $moment, MeasurementMetric::Valve, round($valve));
        }

        $this->onChange($rows, $previous, $id, $moment, MeasurementMetric::Target, $target);

        if ($plan->has(Capability::BatteryRead)) {
            $this->daily($rows, $id, $moment, MeasurementMetric::Battery, $this->battery($plan, $moment, $request));
        }
    }

    /**
     * Die Steckdose meldet stündlich: Leistung, Zählerstand und die Temperatur am Gerät.
     *
     * @param list<array{device: int, measuredAt: \DateTimeImmutable, metric: MeasurementMetric, value: float}> $rows
     */
    private function socket(int $id, \DateTimeImmutable $moment, float $temperature, float $energy, array &$rows): void
    {
        if ('00' !== $moment->format('i')) {
            return;
        }

        $rows[] = $this->row($id, $moment, MeasurementMetric::Power, self::SOCKET_WATTS);
        $rows[] = $this->row($id, $moment, MeasurementMetric::Energy, round($energy, 3));
        $rows[] = $this->row($id, $moment, MeasurementMetric::Temperature, round($temperature, 1));
    }

    /**
     * @param list<array{device: int, measuredAt: \DateTimeImmutable, metric: MeasurementMetric, value: float}> $rows
     * @param array<string, float>                                                                             $previous
     */
    private function windowContact(DemoDevicePlan $plan, int $id, \DateTimeImmutable $moment, bool $open, DemoRequest $request, array &$rows, array &$previous): void
    {
        $this->onChange($rows, $previous, $id, $moment, MeasurementMetric::Window, $open ? 1.0 : 0.0);
        $this->daily($rows, $id, $moment, MeasurementMetric::Battery, $this->battery($plan, $moment, $request));
    }

    /**
     * Der Ladezustand fällt über den Zeitraum. Ein Gerät steht am Ende unter der Schwelle —
     * sonst hätte die Auffälligkeit „schwache Batterie" im Bestand nichts zu melden.
     *
     * Gerechnet wird über den Anteil des Zeitraums und nicht über den Tag im Jahr: Sonst
     * spränge der Ladezustand zum Jahreswechsel wieder auf voll.
     */
    public function battery(DemoDevicePlan $plan, \DateTimeImmutable $moment, DemoRequest $request): float
    {
        $span = max(1, $request->until->getTimestamp() - $request->from->getTimestamp());
        $share = min(1.0, max(0.0, ($moment->getTimestamp() - $request->from->getTimestamp()) / $span));
        $start = $plan->weakBattery ? self::BATTERY_WEAK_START : self::BATTERY_FULL;
        $drop = $plan->weakBattery ? self::BATTERY_WEAK_DROP : self::BATTERY_DROP;

        return max(1.0, round($start - $drop * $share));
    }

    /**
     * Schreibt einen Wert nur, wenn er sich geändert hat.
     *
     * @param list<array{device: int, measuredAt: \DateTimeImmutable, metric: MeasurementMetric, value: float}> $rows
     * @param array<string, float>                                                                             $previous
     */
    private function onChange(array &$rows, array &$previous, int $id, \DateTimeImmutable $moment, MeasurementMetric $metric, float $value): void
    {
        $key = $id.':'.$metric->value;

        if (($previous[$key] ?? null) === $value) {
            return;
        }

        $previous[$key] = $value;
        $rows[] = $this->row($id, $moment, $metric, $value);
    }

    /**
     * Schreibt einen Wert einmal am Tag.
     *
     * @param list<array{device: int, measuredAt: \DateTimeImmutable, metric: MeasurementMetric, value: float}> $rows
     */
    private function daily(array &$rows, int $id, \DateTimeImmutable $moment, MeasurementMetric $metric, float $value): void
    {
        if ('00:00' === $moment->format('H:i')) {
            $rows[] = $this->row($id, $moment, $metric, $value);
        }
    }

    /**
     * @return array{device: int, measuredAt: \DateTimeImmutable, metric: MeasurementMetric, value: float}
     */
    private function row(int $device, \DateTimeImmutable $moment, MeasurementMetric $metric, float $value): array
    {
        return ['device' => $device, 'measuredAt' => $moment, 'metric' => $metric, 'value' => $value];
    }

    /**
     * Die Zeitpunkte des Zeitraums im Takt der Reihe.
     *
     * @return iterable<\DateTimeImmutable>
     */
    private function moments(DemoRequest $request): iterable
    {
        $step = \sprintf('+%d minutes', DemoRequest::STEP_MINUTES);

        for ($moment = $request->from; $moment < $request->until; $moment = $moment->modify($step)) {
            yield $moment;
        }
    }
}
