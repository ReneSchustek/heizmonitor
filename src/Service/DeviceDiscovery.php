<?php

declare(strict_types=1);

namespace App\Service;

use App\Entity\Room;
use App\Entity\SmartHomeConnection;
use App\Entity\SmartHomeDevice;
use App\Enum\DeviceType;
use App\Port\Dto\DeviceCandidate;
use App\Repository\SmartHomeDeviceRepository;
use App\ValueObject\DeviceOffer;
use Symfony\Component\Clock\ClockInterface;

/**
 * Findet die Geräte hinter einer Verbindung und übernimmt die, die jemand haben will.
 *
 * Die Suche legt nichts an. Eine Anlage kennt oft Geräte, die niemanden interessieren —
 * die Steckdose der Waschmaschine, ein Zwischenstecker im Keller. Wer alles übernimmt,
 * füllt die Messwerte mit Zahlen, die keiner ansieht, und die Räume mit Einträgen, die
 * keiner wollte.
 *
 * Zweimal suchen erzeugt keine Dubletten. Übernommen wird über die Kennung der Anlage;
 * was es schon gibt, wird erkannt und nicht ein zweites Mal angelegt.
 */
final readonly class DeviceDiscovery
{
    public function __construct(
        private ProviderRegistry $providers,
        private SmartHomeDeviceRepository $devices,
        private DeviceRooms $rooms,
        private ClockInterface $clock,
    ) {
    }

    /**
     * Was hinter der Verbindung steht — gefunden, nicht übernommen.
     *
     * @return list<DeviceOffer>
     */
    public function offers(SmartHomeConnection $connection): array
    {
        $known = $this->devices->findForByExternalId($connection);

        return array_map(
            fn (DeviceCandidate $candidate): DeviceOffer => new DeviceOffer(
                $candidate,
                DeviceType::fromCapabilities($candidate->capabilities),
                $known[$candidate->externalId] ?? null,
            ),
            $this->providers->for($connection)->discover(),
        );
    }

    /**
     * Übernimmt die ausgewählten Geräte, jedes mit seinem Raum.
     *
     * @param array<string, Room|null> $selection Kennung der Anlage => Raum, in den es gehört
     *
     * @return list<SmartHomeDevice> die tatsächlich neu angelegten Geräte
     */
    public function adopt(SmartHomeConnection $connection, array $selection): array
    {
        $known = $this->devices->findForByExternalId($connection);
        $adopted = [];

        foreach ($this->providers->for($connection)->discover() as $candidate) {
            if (!\array_key_exists($candidate->externalId, $selection) || isset($known[$candidate->externalId])) {
                continue;
            }

            $adopted[] = $this->deviceFrom($connection, $candidate, $selection[$candidate->externalId]);
        }

        $this->devices->saveAll($adopted);

        // Der Zeitraum beginnt mit der Übernahme. Ohne ihn ließe sich für die ersten
        // Messwerte später nicht sagen, in welchem Raum sie entstanden sind.
        foreach ($adopted as $device) {
            $room = $device->getRoom();

            if (null !== $room) {
                $this->rooms->place($device, $room);
            }
        }

        return $adopted;
    }

    private function deviceFrom(SmartHomeConnection $connection, DeviceCandidate $candidate, ?Room $room): SmartHomeDevice
    {
        $device = new SmartHomeDevice($connection, $candidate->externalId, $candidate->name);
        $device->setType(DeviceType::fromCapabilities($candidate->capabilities));
        $device->setManufacturer($candidate->manufacturer);
        $device->setModel($candidate->model);
        $device->setFirmware($candidate->firmware);
        $device->setUnknownCapabilities($candidate->unknown);
        $device->setTargetRange($candidate->targetRange);
        $device->setRoom($room);
        $device->reportedAt($this->clock->now());

        foreach ($candidate->capabilities as $capability) {
            $device->addCapability($capability);
        }

        return $device;
    }
}
