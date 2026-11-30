<?php

declare(strict_types=1);

namespace App\Service;

use App\Entity\Room;
use App\Repository\DeviceHistoryRepository;
use App\Repository\MeterDeviceRepository;
use App\ValueObject\RoomBillingView;
use App\ValueObject\RoomDevices;

/**
 * Der Abrechnungsteil eines Raums — Geräte, Kette und Entwicklung über die Perioden.
 *
 * Gerechnet wird hier nicht. Die Kette kommt aus `DeviceChain`, die Entwicklung aus
 * `ConsumptionComparison` — und damit aus derselben Summenbildung, die auch die
 * Ablesungsliste und der Verbrauchsvergleich benutzen. Das Raumdetail zeigt deshalb genau
 * die Zahlen, die auch der Vergleich zeigt; zwei Wege dorthin ergäben irgendwann zwei
 * Zahlen, und niemand könnte sagen, welche gilt.
 */
final readonly class RoomBilling
{
    public function __construct(
        private MeterDeviceRepository $devices,
        private DeviceHistoryRepository $changes,
        private DeviceChain $chain,
        private ConsumptionComparison $comparison,
    ) {
    }

    public function of(Room $room): RoomBillingView
    {
        $devices = $this->devices->findForRoom($room);

        return new RoomBillingView(
            new RoomDevices(
                $room,
                $this->chain->ordered($devices),
                $this->chain->defectsIn($devices, $this->changes->findForRoom($room)),
            ),
            $this->comparison->forRoom($room),
            ConsumptionComparison::REFERENCE_DAYS,
        );
    }
}
