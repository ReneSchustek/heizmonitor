<?php

declare(strict_types=1);

namespace App\Service;

use App\Entity\Room;
use App\Entity\SmartHomeDevice;
use App\Port\Dto\DeviceReading;
use App\Port\Exception\IntegrationException;
use App\Repository\SmartHomeDeviceRepository;
use App\ValueObject\LiveReading;
use App\ValueObject\RoomLive;
use Symfony\Component\Clock\ClockInterface;

/**
 * Holt den augenblicklichen Stand der Geräte — und speichert nichts.
 *
 * Eine Momentaufnahme ist keine Messung. Sie entsteht, weil jemand hinsieht, nicht
 * weil ein Zeitplan sie verlangt; sie wird angezeigt und wieder vergessen. Was dauerhaft
 * aufgezeichnet wird, entsteht an anderer Stelle und in eigenem Takt.
 *
 * Ein Aufruf je Verbindung, nicht je Gerät. Die Anlage liefert den ganzen Stand in
 * einer Antwort; zwölf Einzelabfragen wären zwölf Gelegenheiten für einen Teilausfall.
 */
final readonly class LiveReadings
{
    public function __construct(
        private ProviderRegistry $providers,
        private SmartHomeDeviceRepository $devices,
        private ClockInterface $clock,
    ) {
    }

    public function forDevice(SmartHomeDevice $device): LiveReading
    {
        return $this->read([$device])[0];
    }

    public function forRoom(Room $room): RoomLive
    {
        return new RoomLive($room, $this->read($this->devices->findForRoom($room)), $this->clock->now());
    }

    /**
     * @param list<SmartHomeDevice> $devices
     *
     * @return list<LiveReading>
     */
    public function read(array $devices): array
    {
        $moment = $this->clock->now();
        $readings = [];

        foreach ($this->byConnection($devices) as $group) {
            $readings = [...$readings, ...$this->readGroup($group, $moment)];
        }

        return $readings;
    }

    /**
     * @param list<SmartHomeDevice> $group Geräte einer einzigen Verbindung
     *
     * @return list<LiveReading>
     */
    private function readGroup(array $group, \DateTimeImmutable $moment): array
    {
        $active = array_values(array_filter($group, static fn (SmartHomeDevice $device): bool => $device->isActive()));
        $resting = array_values(array_filter($group, static fn (SmartHomeDevice $device): bool => !$device->isActive()));

        $readings = array_map(
            static fn (SmartHomeDevice $device): LiveReading => new LiveReading($device, $moment, [], 'live.inactive'),
            $resting,
        );

        if ([] === $active) {
            return $readings;
        }

        try {
            $reported = self::byExternalId($this->providers->for($active[0]->getConnection())->readAll());
        } catch (IntegrationException) {
            // Kein alter Wert, keine Null: Die Ansicht sagt, dass nichts zu holen war.
            return [...$readings, ...array_map(
                static fn (SmartHomeDevice $device): LiveReading => new LiveReading($device, $moment, [], 'live.unreachable'),
                $active,
            )];
        }

        foreach ($active as $device) {
            $reading = $reported[$device->getExternalId()] ?? null;

            $readings[] = null === $reading
                ? new LiveReading($device, $moment, [], 'live.silent')
                : new LiveReading($device, $reading->measuredAt, $reading->values);
        }

        return $readings;
    }

    /**
     * @param list<SmartHomeDevice> $devices
     *
     * @return list<list<SmartHomeDevice>>
     */
    private function byConnection(array $devices): array
    {
        $groups = [];

        foreach ($devices as $device) {
            $groups[(string) $device->getConnection()->getId()][] = $device;
        }

        return array_values($groups);
    }

    /**
     * @param list<DeviceReading> $readings
     *
     * @return array<string, DeviceReading>
     */
    private static function byExternalId(array $readings): array
    {
        $indexed = [];

        foreach ($readings as $reading) {
            $indexed[$reading->externalId] = $reading;
        }

        return $indexed;
    }
}
