<?php

declare(strict_types=1);

namespace App\Service\Demo;

use App\Entity\Property;
use App\Entity\Room;
use App\Entity\SmartHomeConnection;
use App\Entity\SmartHomeDevice;
use App\Entity\Unit;
use App\Entity\WeatherMeasurement;
use App\Enum\Capability;
use App\Enum\DemoDeviceKind;
use App\Enum\DeviceType;
use App\Integration\Fake\FakeSmartHomeProvider;
use App\Repository\PropertyRepository;
use App\Repository\RoomRepository;
use App\Repository\SmartHomeConnectionRepository;
use App\Repository\SmartHomeDeviceRepository;
use App\Repository\UnitRepository;
use App\Repository\WeatherMeasurementRepository;
use App\Service\Aggregation;
use App\Service\AnomalyScan;
use App\Service\DegreeDays;
use App\Service\DeviceRooms;
use App\Service\HeatingIntervals;
use App\ValueObject\DemoDevicePlan;
use App\ValueObject\DemoRequest;
use Monolog\Attribute\WithMonologChannel;
use Psr\Log\LoggerInterface;
use Symfony\Component\Clock\ClockInterface;

/**
 * Erzeugt einen vollständigen Demo-Bestand.
 *
 * Wer ein Werkzeug ohne Hardware nicht ansehen kann, probiert es nicht aus. Das ist der
 * eine Zweck. Der zweite wiegt schwerer: Ein Jahr Messdaten mit bekanntem Verlauf ist der
 * einzige Weg, Verdichtung, Heizintervalle und Vergleich gegen ein erwartetes Ergebnis zu
 * prüfen — und nicht nur gegen „es kommt irgendetwas heraus".
 *
 * Verdichtet wird über die echten Wege. Tageswerte und Heizintervalle werden nicht
 * daneben geschrieben, sondern von denselben Diensten gerechnet, die auch im Betrieb
 * laufen. Ein Bestand mit selbst geschriebenen Aggregaten prüfte die Verdichtung nicht mit
 * — er verdeckte einen Fehler darin.
 *
 * Derselbe Startwert ergibt denselben Bestand. Ohne diese Zusage ließe sich kein
 * erwarteter Wert festschreiben, und jede Änderung an der Verdichtung sähe aus wie eine
 * andere Zufallszahl.
 */
#[WithMonologChannel('demo')]
final readonly class DemoInstaller
{
    /** Der Name des Demo-Objekts. Daran ist es in jeder Ansicht zu erkennen. */
    public const string PROPERTY = 'Demo-Wohnung';

    private const string UNIT = 'Wohnung';
    private const string TIMEZONE = 'Europe/Berlin';
    private const string CURRENCY = 'EUR';

    public function __construct(
        private DemoLandscape $landscape,
        private DemoClimate $climate,
        private DemoMeasurements $measurements,
        private DemoBilling $billing,
        private DemoControlHistory $history,
        private PropertyRepository $properties,
        private UnitRepository $units,
        private RoomRepository $rooms,
        private SmartHomeConnectionRepository $connections,
        private SmartHomeDeviceRepository $devices,
        private WeatherMeasurementRepository $weather,
        private DegreeDays $degreeDays,
        private DeviceRooms $placement,
        private Aggregation $aggregation,
        private HeatingIntervals $intervals,
        private AnomalyScan $anomalies,
        private ClockInterface $clock,
        private LoggerInterface $logger,
    ) {
    }

    /**
     * Ob es außer dem Demo-Bestand schon Objekte gibt.
     *
     * Vor dem Erzeugen wird gefragt, nicht danach. Ein Demo-Bestand neben echten Daten
     * ist eine Zumutung: Er sieht aus wie ein zweites Objekt und lässt sich nur noch von
     * Hand auseinandersortieren.
     */
    public function hasRealData(): bool
    {
        foreach ($this->properties->findAll() as $property) {
            if (!$property->isDemo()) {
                return true;
            }
        }

        return false;
    }

    /**
     * Legt den Bestand an und gibt das erzeugte Objekt zurück.
     */
    public function install(DemoRequest $request): Property
    {
        $property = $this->createProperty();
        $unit = new Unit($property, self::UNIT);
        $this->units->save($unit);

        $rooms = $this->createRooms($unit);
        $devices = $this->createDevices($property, $rooms, $request);

        $this->writeWeather($property, $request);
        $this->series($rooms, $devices, $request);
        $this->condense($property, $request);
        $this->billing->install($unit, $rooms, $request);
        $this->history->install($property, $this->thermostats($devices), $request);
        $this->anomalies->run($property);

        $this->logger->info('Demo-Bestand angelegt: {days} Tage, Startwert {seed}.', [
            'days' => $request->days(),
            'seed' => $request->seed,
        ]);

        return $property;
    }

    /**
     * Das Objekt — von Anfang an als Demo gekennzeichnet.
     */
    private function createProperty(): Property
    {
        $property = new Property(self::PROPERTY, self::TIMEZONE, self::CURRENCY, $this->clock->now());
        $property->markAsDemo();
        $property->setAddress("Musterstraße 1\n12345 Musterstadt");
        $this->properties->save($property);

        return $property;
    }

    /**
     * Die Räume in der Reihenfolge der Landschaft.
     *
     * @return list<Room>
     */
    private function createRooms(Unit $unit): array
    {
        $rooms = [];

        foreach ($this->landscape->rooms() as $profile) {
            $room = new Room($unit, $profile->name, $this->rooms->nextPosition($unit));
            $this->rooms->save($room);
            $rooms[] = $room;
        }

        return $rooms;
    }

    /**
     * Die Geräte samt Fähigkeiten, Verbindung und Raum.
     *
     * @param list<Room> $rooms
     *
     * @return list<array{plan: DemoDevicePlan, device: SmartHomeDevice}>
     */
    private function createDevices(Property $property, array $rooms, DemoRequest $request): array
    {
        $connections = $this->createConnections($property, $request);
        $devices = [];

        foreach ($this->landscape->devices() as $plan) {
            $device = new SmartHomeDevice($connections[$plan->connection], $plan->externalId, $plan->name);
            $device->setType($this->typeOf($plan));
            $device->setManufacturer('Attrappe');
            $device->setModel($plan->model);
            $device->setFirmware('1.0');
            $device->reportedAt($request->until);

            if ($plan->has(Capability::BatteryRead)) {
                $device->setBattery((int) $this->measurements->battery($plan, $request->until, $request));
            }

            // Ohne Regelbereich weist die Vorschau jeden Regler ab: „nennt keinen
            // Regelbereich". Der Bestand zeigte damit von allem etwas — nur nicht das
            // Steuern, und ausgerechnet dort ist die Vorschau das Kernstück.
            if ($plan->has(Capability::TemperatureWrite)) {
                $device->setTargetRange(FakeSmartHomeProvider::targetRange());
            }

            foreach ($plan->capabilities as $capability) {
                $device->addCapability($capability);
            }

            $this->devices->save($device);
            $this->placement->place($device, $rooms[$plan->room], $request->from);

            $devices[] = ['plan' => $plan, 'device' => $device];
        }

        return $devices;
    }

    /**
     * Die beiden Anlagen. Sie zeigen auf die Attrappe und nicht auf eine echte Adresse.
     *
     * Sie tragen das Ende des erzeugten Zeitraums als letzten geglückten Zugriff. Ohne das
     * stünde über einem Bestand aus zwei Jahren Messwerten die Zeile „noch keine Abfrage
     * geglückt" — der Zustand der Anlage widerspräche dem, was unter ihm zu sehen ist.
     *
     * Jede trägt ihre eigene Adresse. An ihr erkennt die Attrappe, welche Geräte sie
     * melden soll. Ohne diese Unterscheidung fände `app:poll` zu keinem Gerät des Bestands
     * einen Messwert, und die Vorschau der Steuerung wiese jedes Gerät ab.
     *
     * Und sie nennen den Takt, den die Reihe wirklich hat. Ohne eigene Angabe gilt die
     * Vorgabe der Anwendung von fünf Minuten; die Kacheln gelten dann nach zehn Minuten als
     * veraltet, während der Bestand alle fünfzehn Minuten einen Wert trägt. Jede Kachel
     * stünde damit vom ersten Augenblick an auf „kein Wert" — an einem Bestand, der
     * lückenlos ist.
     *
     * @return list<SmartHomeConnection>
     */
    private function createConnections(Property $property, DemoRequest $request): array
    {
        $connections = [];

        foreach (DemoLandscape::CONNECTIONS as $entry) {
            $connection = new SmartHomeConnection($property, $entry['name'], FakeSmartHomeProvider::KIND, $entry['address']);
            $connection->setUsername('demo');
            $connection->setPollInterval(\sprintf('PT%dM', DemoRequest::STEP_MINUTES));
            $connection->succeeded($request->until);
            $this->connections->save($connection);
            $connections[] = $connection;
        }

        return $connections;
    }

    /**
     * Das Wetter des Zeitraums, Tag für Tag.
     */
    private function writeWeather(Property $property, DemoRequest $request): void
    {
        $days = [];
        $limit = $this->degreeDays->heatingLimit();
        $reference = $this->degreeDays->reference();

        for ($day = $request->from; $day < $request->until; $day = $day->modify('+1 day')) {
            $values = $this->climate->dayOf($day, $request->seed);

            $measurement = new WeatherMeasurement(
                $property,
                $day,
                $values['mean'],
                $values['minimum'],
                $values['maximum'],
                'demo',
                $request->until,
            );

            // Die Heizgradtage stehen an der Messung, nicht an der Anzeige. Ohne sie
            // stünde in einem Januar mit 1,5 Grad Außentemperatur eine Null, und alles
            // Wetterbereinigte daran — Verbrauch je Heizgradtag, Hochrechnung,
            // Heizbedarf gegen Heizdauer — rechnete gegen diese Null.
            $measurement->setDegreeDays(DegreeDays::of($values['mean'], $limit, $reference), $limit, $reference);

            $days[] = $measurement;
        }

        $this->weather->saveAll($days);
    }

    /**
     * Die Messreihen, Raum für Raum.
     *
     * @param list<Room>                                                $rooms
     * @param list<array{plan: DemoDevicePlan, device: SmartHomeDevice}> $devices
     */
    private function series(array $rooms, array $devices, DemoRequest $request): void
    {
        foreach ($this->landscape->rooms() as $index => $profile) {
            $inRoom = [];

            foreach ($devices as $entry) {
                if ($entry['plan']->room === $index) {
                    $inRoom[] = ['plan' => $entry['plan'], 'id' => (int) $entry['device']->getId()];
                }
            }

            $written = $this->measurements->forRoom($profile, $inRoom, $request);
            $this->logger->info('Demo: {room} mit {written} Messwerten.', ['room' => $rooms[$index]->getName(), 'written' => $written]);
        }
    }

    /**
     * Verdichtung und Heizintervalle — über die Wege, die auch im Betrieb laufen.
     */
    private function condense(Property $property, DemoRequest $request): void
    {
        for ($day = $request->from; $day < $request->until; $day = $day->modify('+1 day')) {
            $this->aggregation->daily($property, $day);
        }

        for ($month = $request->from->modify('first day of this month'); $month < $request->until; $month = $month->modify('+1 month')) {
            $this->aggregation->monthly($property, $month);
        }

        $this->intervals->rebuildProperty($property, $request->from, $request->until);
    }

    /**
     * Die Thermostate — nur sie lassen sich stellen.
     *
     * @param list<array{plan: DemoDevicePlan, device: SmartHomeDevice}> $devices
     *
     * @return list<SmartHomeDevice>
     */
    private function thermostats(array $devices): array
    {
        $thermostats = [];

        foreach ($devices as $entry) {
            if (DemoDeviceKind::Thermostat === $entry['plan']->kind && $entry['plan']->has(Capability::TemperatureWrite)) {
                $thermostats[] = $entry['device'];
            }
        }

        return $thermostats;
    }

    private function typeOf(DemoDevicePlan $plan): DeviceType
    {
        return match ($plan->kind) {
            DemoDeviceKind::Thermostat => DeviceType::Thermostat,
            DemoDeviceKind::Socket => DeviceType::Switchable,
            DemoDeviceKind::WindowContact => DeviceType::Sensor,
        };
    }
}
