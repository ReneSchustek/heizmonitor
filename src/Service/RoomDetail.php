<?php

declare(strict_types=1);

namespace App\Service;

use App\Entity\Room;
use App\Entity\SmartHomeDevice;
use App\Repository\SmartHomeDeviceRepository;
use App\ValueObject\DatabaseMoment;
use App\ValueObject\DeviceState;
use Doctrine\DBAL\Connection;

/**
 * Der augenblickliche Stand der Geräte eines Raums — aus der Messreihe, nicht von der Anlage.
 *
 * Die Seite befragt kein Gerät. Sie zeigt, was aufgezeichnet ist; ein Abruf an der Box
 * machte sie von deren Erreichbarkeit abhängig. Wer den Augenblick sehen will, findet ihn
 * beim Gerät.
 *
 * Eine Abfrage für alle Geräte des Raums, nicht eine je Gerät.
 */
final readonly class RoomDetail
{
    public function __construct(
        private Connection $database,
        private SmartHomeDeviceRepository $devices,
    ) {
    }

    /**
     * @return list<DeviceState>
     */
    public function devicesOf(Room $room): array
    {
        $latest = $this->latestPerDevice($room);

        return array_map(
            static fn (SmartHomeDevice $device): DeviceState => new DeviceState(
                $device,
                $latest[(int) $device->getId()]['values'] ?? [],
                $latest[(int) $device->getId()]['moment'] ?? null,
            ),
            $this->devices->findForRoom($room),
        );
    }

    /**
     * Der jüngste Wert je Gerät und Metrik.
     *
     * @return array<int, array{values: array<string, float>, moment: ?\DateTimeImmutable}>
     */
    private function latestPerDevice(Room $room): array
    {
        $rows = $this->database->fetchAllAssociative(
            'SELECT d.id AS device, v.metric AS metric, v.value AS value, v.measured_at AS measured_at
             FROM app_smart_home_device d
             JOIN LATERAL (
                 SELECT DISTINCT ON (m.metric) m.metric, m.value, m.measured_at
                 FROM app_measurement m
                 WHERE m.device_id = d.id
                 ORDER BY m.metric, m.measured_at DESC
             ) v ON TRUE
             WHERE d.room_id = :room',
            ['room' => (int) $room->getId()],
        );

        /** @var array<int, array{values: array<string, float>, moment: ?\DateTimeImmutable}> $latest */
        $latest = [];

        foreach ($rows as $row) {
            $device = (int) $row['device'];
            $latest[$device] ??= ['values' => [], 'moment' => null];
            $latest[$device]['values'][(string) $row['metric']] = (float) $row['value'];

            // Der jüngste Zeitpunkt über alle Metriken: Er sagt, wann das Gerät zuletzt
            // etwas geliefert hat.
            $moment = DatabaseMoment::orNull($row['measured_at']);
            $known = $latest[$device]['moment'];

            if (null !== $moment && (null === $known || $moment > $known)) {
                $latest[$device]['moment'] = $moment;
            }
        }

        return $latest;
    }
}
