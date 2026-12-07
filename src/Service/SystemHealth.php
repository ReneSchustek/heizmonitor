<?php

declare(strict_types=1);

namespace App\Service;

use App\Entity\Property;
use App\Entity\SmartHomeConnection;
use App\Entity\SmartHomeDevice;
use App\Enum\ConnectionState;
use App\Repository\RoomRepository;
use App\Repository\SmartHomeConnectionRepository;
use App\Repository\SmartHomeDeviceRepository;
use App\ValueObject\BatteryWarning;
use App\ValueObject\Duration;
use App\ValueObject\SystemState;
use Symfony\Component\Clock\ClockInterface;

/**
 * Wie es um die Anlage steht.
 *
 * Der Fall, für den es diese Auskunft gibt, ist der stille. Steht die Abfrage, sehen
 * alle Kacheln weiter plausibel aus — sie zeigen eben die zuletzt gespeicherten Werte.
 * Erst hier steht, dass seit gestern nichts mehr hinzugekommen ist.
 *
 * Eine leere Batterie ist derselbe Fall, nur früher. Ein Thermostat, dessen Batterie
 * zur Neige geht, meldet bald gar nichts mehr; die Warnung kommt, solange sie noch etwas
 * ändert.
 */
final readonly class SystemHealth
{
    /**
     * So viele Takte darf die letzte erfolgreiche Abfrage zurückliegen. Zwei, weil ein
     * einzelner ausgefallener Durchlauf im Betrieb vorkommt.
     */
    private const int OVERDUE_AFTER_INTERVALS = 2;

    public function __construct(
        private RoomRepository $rooms,
        private SmartHomeDeviceRepository $devices,
        private SmartHomeConnectionRepository $connections,
        private SettingService $settings,
        private ClockInterface $clock,
    ) {
    }

    public function of(Property $property): SystemState
    {
        // Eine abgeschaltete Verbindung ist keine Störung.
        $connections = array_values(array_filter(
            $this->connections->findFor($property),
            static fn (SmartHomeConnection $connection): bool => $connection->isActive(),
        ));
        $devices = array_values(array_filter(
            $this->devices->findForProperty($property),
            static fn (SmartHomeDevice $device): bool => $device->isActive(),
        ));

        $lastSuccess = $this->lastSuccessOf($connections);

        return new SystemState(
            \count($this->rooms->findActiveFor($property)),
            \count($devices),
            $lastSuccess,
            $this->isOverdue($lastSuccess, $connections),
            array_values(array_filter(
                $connections,
                static fn (SmartHomeConnection $connection): bool => ConnectionState::Error === $connection->getState(),
            )),
            $this->batteriesOf($devices),
        );
    }

    /**
     * @param list<SmartHomeConnection> $connections
     */
    private function lastSuccessOf(array $connections): ?\DateTimeImmutable
    {
        $moments = array_values(array_filter(array_map(
            static fn (SmartHomeConnection $connection): ?\DateTimeImmutable => $connection->getLastSuccessAt(),
            $connections,
        )));

        return [] === $moments ? null : max($moments);
    }

    /**
     * Ob die letzte erfolgreiche Abfrage zu lange zurückliegt.
     *
     * Ohne eingerichtete Verbindung gibt es nichts zu versäumen — dann ist die Anwendung
     * nicht gestört, sondern noch nicht angeschlossen.
     *
     * @param list<SmartHomeConnection> $connections
     */
    private function isOverdue(?\DateTimeImmutable $lastSuccess, array $connections): bool
    {
        if ([] === $connections) {
            return false;
        }

        if (null === $lastSuccess) {
            // Eingerichtet, aber noch nie erfolgreich: Das gehört gemeldet, sonst wartet
            // jemand auf Werte, die nie kommen.
            return true;
        }

        return $lastSuccess->getTimestamp() + $this->allowedAge($connections) < $this->clock->now()->getTimestamp();
    }

    /**
     * Der längste Takt aller Verbindungen, mal der erlaubten Zahl von Aussetzern.
     *
     * Der längste und nicht der kürzeste: Eine stündlich abgefragte Verbindung ließe die
     * Meldung sonst dauernd erscheinen, obwohl alles nach Plan läuft.
     *
     * @param non-empty-list<SmartHomeConnection> $connections
     */
    private function allowedAge(array $connections): int
    {
        $fallback = $this->settings->getDuration('polling.interval');
        $longest = 0;

        foreach ($connections as $connection) {
            $longest = max($longest, Duration::seconds($connection->intervalOr($fallback)));
        }

        return $longest * self::OVERDUE_AFTER_INTERVALS;
    }

    /**
     * @param list<SmartHomeDevice> $devices
     *
     * @return list<BatteryWarning>
     */
    private function batteriesOf(array $devices): array
    {
        $threshold = $this->settings->getInt('device.battery_warning');
        $warnings = [];

        foreach ($devices as $device) {
            $battery = $device->getBattery();

            // Nur, was das Gerät selbst gemeldet hat. Ein Gerät ohne Batterieauskunft hat
            // keine leere Batterie — es hat gar keine Auskunft.
            if (null !== $battery && $battery < $threshold) {
                $warnings[] = new BatteryWarning($device, $battery);
            }
        }

        return $warnings;
    }
}
