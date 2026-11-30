<?php

declare(strict_types=1);

namespace App\Service\Demo;

use App\Enum\Capability;
use App\Enum\DemoDeviceKind;
use App\ValueObject\DemoDevicePlan;
use App\ValueObject\DemoRoomProfile;

/**
 * Die Wohnung des Demo-Bestands: sechs Räume, zwei Anlagen, zehn Geräte.
 *
 * Sie steht an einer Stelle und nicht verteilt. Wer den Bestand ändert — einen Raum
 * dazu, ein Gerät weg —, ändert diese Datei und sonst keine; alles Weitere hängt daran.
 *
 * Jeder Raum verhält sich anders. Das Bad ist warm und verliert schnell, das
 * Schlafzimmer bleibt kühl, der Flur hat den kleinsten Heizkörper. Ein Bestand, in dem sechs
 * Räume dasselbe tun, zeigt keine Auswertung.
 *
 * Nicht jedes Gerät kann alles. Ein Thermostat meldet keine Ventilstellung — an ihm
 * wird die Ableitung über den Vergleich von Ist und Soll geprüft statt über das Ventil.
 * Eines meldet keine Batterie. Das ist die Wirklichkeit, und die Anwendung soll ihr
 * standhalten.
 *
 * Mengen, Beträge und Zeiten hier sind Beispielwerte.
 */
final readonly class DemoLandscape
{
    /**
     * Die Anlagen, über die die Geräte erreicht werden — Name und Adresse.
     *
     * Jede Anlage hat ihre eigene Adresse. An ihr erkennt die Attrappe, welche Geräte
     * sie melden soll; eine gemeinsame Adresse ließe jede Anlage alle zehn Geräte nennen,
     * und eine Verbindungsprüfung meldete mehr Geräte, als an ihr hängen. Die
     * Endung gibt es im Netz nicht — der Bestand ruft nirgendwo hin.
     */
    public const array CONNECTIONS = [
        ['name' => 'Anlage Wohnung', 'address' => 'http://anlage-wohnung.invalid'],
        ['name' => 'Anlage Dachgeschoss', 'address' => 'http://anlage-dachgeschoss.invalid'],
    ];

    /** Das Gerät mit der schwachen Batterie und das mit der Lücke stehen hier namentlich. */
    private const string WEAK_BATTERY = 'demo-bedroom';
    private const string WITH_GAP = 'demo-study';

    /**
     * Die Räume in ihrer Reihenfolge.
     *
     * @return list<DemoRoomProfile>
     */
    public function rooms(): array
    {
        return [
            new DemoRoomProfile('Wohnzimmer', 21.5, 18.0, 0.115, 4.6),
            new DemoRoomProfile('Küche', 20.0, 18.0, 0.130, 3.4, wakes: 7),
            new DemoRoomProfile('Bad', 23.0, 19.0, 0.150, 3.8, wakes: 6, sleeps: 23),
            new DemoRoomProfile('Schlafzimmer', 18.5, 16.5, 0.105, 3.0, wakes: 6, sleeps: 21),
            new DemoRoomProfile('Arbeitszimmer', 21.0, 17.5, 0.120, 3.6, wakes: 8, sleeps: 19),
            new DemoRoomProfile('Flur', 18.0, 17.0, 0.140, 2.4),
        ];
    }

    /**
     * Die Geräte in ihrer Reihenfolge.
     *
     * @return list<DemoDevicePlan>
     */
    public function devices(): array
    {
        return [
            $this->thermostat('demo-living-room-north', 'Thermostat Wohnzimmer Nord', 0),
            $this->thermostat('demo-living-room-south', 'Thermostat Wohnzimmer Süd', 0),
            $this->thermostat('demo-kitchen', 'Thermostat Küche', 1),
            $this->thermostat('demo-bathroom', 'Thermostat Bad', 2, connection: 1),
            $this->thermostat(self::WEAK_BATTERY, 'Thermostat Schlafzimmer', 3, connection: 1),
            $this->thermostat(self::WITH_GAP, 'Thermostat Arbeitszimmer', 4, connection: 1),
            // Ohne Ventilmeldung: Sein Heizen wird aus Ist und Soll abgeleitet.
            $this->thermostat('demo-hallway', 'Thermostat Flur', 5, valve: false, battery: false),
            $this->socket('demo-socket-living-room', 'Steckdose Wohnzimmer', 0),
            $this->socket('demo-socket-study', 'Steckdose Arbeitszimmer', 4, connection: 1),
            $this->windowContact('demo-window-bedroom', 'Fensterkontakt Schlafzimmer', 3),
        ];
    }

    /**
     * Die Geräte einer Anlage, wie die Attrappe sie meldet.
     *
     * Eine Quelle für beide Seiten. Der Bestand legt seine Geräte aus dieser Liste an,
     * und dieselbe Liste beantwortet die Abfrage — sonst kennt die Attrappe `fake-1` und der
     * Bestand `demo-bedroom`, `app:poll` schreibt „0 Werte von 6 Geräten", und die Vorschau
     * der Steuerung weist jedes Gerät ab. Wer den Bestand ohne Hardware ausprobiert, sähe
     * alles außer dem Steuern.
     *
     * Die Grundtemperatur kommt aus dem Raum. Ein Gerät meldet, was in seinem Raum
     * herrscht; eine eigene Zahl daneben wäre die zweite Angabe für dieselbe Sache.
     *
     * `null` heißt: Diese Adresse gehört zu keiner Anlage des Bestands.
     *
     * @return ?list<array{id: string, name: string, model: string, base: float, capabilities: list<Capability>, unknown: list<string>}>
     */
    public function forAddress(string $address): ?array
    {
        $index = null;

        foreach (self::CONNECTIONS as $position => $connection) {
            if ($connection['address'] === $address) {
                $index = $position;
            }
        }

        if (null === $index) {
            return null;
        }

        $rooms = $this->rooms();
        $devices = [];

        foreach ($this->devices() as $plan) {
            if ($plan->connection === $index) {
                $devices[] = [
                    'id' => $plan->externalId,
                    'name' => $plan->name,
                    'model' => $plan->model,
                    'base' => $rooms[$plan->room]->comfort,
                    'capabilities' => $plan->capabilities,
                    'unknown' => [],
                ];
            }
        }

        return $devices;
    }

    private function thermostat(string $id, string $name, int $room, int $connection = 0, bool $valve = true, bool $battery = true): DemoDevicePlan
    {
        $capabilities = [
            Capability::TemperatureRead,
            Capability::TemperatureTarget,
            Capability::TemperatureWrite,
            Capability::ModeRead,
            Capability::ModeWrite,
            Capability::ComfortWrite,
            Capability::SavingWrite,
        ];

        if ($valve) {
            $capabilities[] = Capability::ValveRead;
        }

        if ($battery) {
            $capabilities[] = Capability::BatteryRead;
        }

        return new DemoDevicePlan(
            $id,
            $name,
            'Heizkörperregler',
            DemoDeviceKind::Thermostat,
            $capabilities,
            $room,
            $connection,
            gap: self::WITH_GAP === $id,
            weakBattery: self::WEAK_BATTERY === $id,
        );
    }

    private function socket(string $id, string $name, int $room, int $connection = 0): DemoDevicePlan
    {
        return new DemoDevicePlan(
            $id,
            $name,
            'Schaltsteckdose',
            DemoDeviceKind::Socket,
            [Capability::PowerRead, Capability::EnergyRead, Capability::SwitchWrite, Capability::TemperatureRead],
            $room,
            $connection,
        );
    }

    private function windowContact(string $id, string $name, int $room, int $connection = 0): DemoDevicePlan
    {
        return new DemoDevicePlan(
            $id,
            $name,
            'Fensterkontakt',
            DemoDeviceKind::WindowContact,
            [Capability::WindowRead, Capability::BatteryRead],
            $room,
            $connection,
        );
    }
}
