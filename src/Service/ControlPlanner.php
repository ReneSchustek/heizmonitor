<?php

declare(strict_types=1);

namespace App\Service;

use App\Entity\DeviceGroup;
use App\Entity\Property;
use App\Entity\Room;
use App\Entity\SmartHomeDevice;
use App\Enum\Capability;
use App\Enum\ControlOperation;
use App\Enum\DeviceState;
use App\Enum\OperatingMode;
use App\Repository\SmartHomeDeviceRepository;
use App\ValueObject\ConfirmedChange;
use App\ValueObject\ControlPlan;
use App\ValueObject\ExcludedDevice;
use App\ValueObject\PlannedChange;

/**
 * Stellt zusammen, was eine Steueraktion bewirken würde — bevor sie es tut.
 *
 * Der aktuelle Wert wird frisch gelesen. Aus der Messreihe genommen wäre er der Stand
 * von vorhin; eine Vorschau, die sich auf veraltete Werte stützt, verspricht etwas anderes,
 * als danach geschieht. Ein Gerät, das gerade nicht antwortet, erscheint unter den
 * ausgeschlossenen — nicht mit einem alten Wert.
 *
 * Ein Gerät wird genau einmal angesprochen, auch wenn es über Raum und Gruppe
 * zweimal ausgewählt wurde.
 *
 * Nichts wird stillschweigend übergangen. Jedes ausgeschlossene Gerät steht mit seinem
 * Grund in der Vorschau.
 */
final readonly class ControlPlanner
{
    public function __construct(
        private SmartHomeDeviceRepository $devices,
        private CurrentTargets $targets,
        private TargetTemperatureCalculator $calculator,
    ) {
    }

    /**
     * Die Geräte einer Auswahl — jedes genau einmal.
     *
     * @param list<Room>            $rooms
     * @param list<SmartHomeDevice> $devices
     * @param list<DeviceGroup>     $groups
     *
     * @return list<SmartHomeDevice>
     */
    public function devicesOf(array $rooms, array $devices, array $groups): array
    {
        $chosen = [];

        foreach ($groups as $group) {
            // Ein Raum in der Gruppe folgt dem Raum: Was heute dort hängt, ist dabei.
            foreach ($group->getRooms() as $room) {
                $rooms[] = $room;
            }

            foreach ($group->getDevices() as $device) {
                $devices[] = $device;
            }
        }

        foreach ($rooms as $room) {
            foreach ($this->devices->findForRoom($room) as $device) {
                $chosen[(int) $device->getId()] = $device;
            }
        }

        foreach ($devices as $device) {
            $chosen[(int) $device->getId()] = $device;
        }

        return array_values($chosen);
    }

    /**
     * Prüft die bestätigten Zielwerte — ohne sie neu zu rechnen.
     *
     * Die Vorschau ist verbindlich. Gesendet wird, was dort stand. Geprüft wird
     * trotzdem noch einmal, ob das Gerät den Wert überhaupt annimmt: Zwischen Vorschau und
     * Bestätigung kann jemand ein Gerät abgeschaltet haben.
     *
     * @param list<SmartHomeDevice> $devices
     * @param array<int, float>     $confirmed Zielwert je Gerätekennung
     *
     * @return list<ConfirmedChange>
     */
    public function confirm(array $devices, array $confirmed, ControlOperation $operation): array
    {
        $changes = [];

        foreach ($devices as $device) {
            $celsius = $confirmed[(int) $device->getId()] ?? null;
            $range = $device->getTargetRange();

            if (null === $celsius || null === $range || null !== $this->refusalFor($device, $operation) || !$range->accepts($celsius)) {
                continue;
            }

            $changes[] = new ConfirmedChange($device, $celsius);
        }

        return $changes;
    }

    /**
     * Die Vorschau einer relativen Änderung.
     *
     * @param list<SmartHomeDevice> $devices
     */
    public function relative(Property $property, array $devices, float $delta): ControlPlan
    {
        return $this->plan($property, $devices, ControlOperation::ChangeTarget, $delta, null);
    }

    /**
     * Die Vorschau einer gemeinsamen Solltemperatur.
     *
     * @param list<SmartHomeDevice> $devices
     */
    public function absolute(Property $property, array $devices, float $celsius, ControlOperation $operation = ControlOperation::SetTarget): ControlPlan
    {
        return $this->plan($property, $devices, $operation, null, $celsius);
    }

    /**
     * Die Vorschau einer Betriebsart — ohne Werte, aber mit denselben Ausschlüssen.
     *
     * @param list<SmartHomeDevice> $devices
     */
    public function mode(array $devices, OperatingMode $mode): ControlPlan
    {
        $switching = [];
        $excluded = [];

        foreach ($devices as $device) {
            $refusal = $this->refusalFor($device, ControlOperation::SetMode);

            if (null !== $refusal) {
                $excluded[] = new ExcludedDevice($device, $refusal);

                continue;
            }

            $switching[] = $device;
        }

        return new ControlPlan(excluded: $excluded, switching: $switching, mode: $mode);
    }

    /**
     * @param list<SmartHomeDevice> $devices
     */
    private function plan(Property $property, array $devices, ControlOperation $operation, ?float $delta, ?float $celsius): ControlPlan
    {
        $current = $this->targets->of($devices);
        $changes = [];
        $excluded = [];

        foreach ($devices as $device) {
            $refusal = $this->refusalFor($device, $operation);

            if (null !== $refusal) {
                $excluded[] = new ExcludedDevice($device, $refusal);

                continue;
            }

            $range = $device->getTargetRange();
            $now = $current[(int) $device->getId()] ?? null;

            if (null === $range) {
                $excluded[] = new ExcludedDevice($device, 'control.refused.no_range');

                continue;
            }

            if (null === $now) {
                // Nicht erreichbar oder ohne gemeldeten Sollwert: Ein alter Wert aus der
                // Messreihe wäre eine Behauptung über den Augenblick.
                $excluded[] = new ExcludedDevice($device, 'control.refused.unreadable');

                continue;
            }

            $target = null === $delta
                ? $this->calculator->absolute((float) $celsius, $range)
                : $this->calculator->relative($now, $delta, $range);

            if (null === $target) {
                $excluded[] = new ExcludedDevice($device, 'control.refused.out_of_range');

                continue;
            }

            $changes[] = new PlannedChange($device, $now, $target);
        }

        return new ControlPlan($changes, $excluded);
    }

    /**
     * Warum ein Gerät außen vor bleibt — oder `null`, wenn nichts dagegen spricht.
     */
    private function refusalFor(SmartHomeDevice $device, ControlOperation $operation): ?string
    {
        return match (true) {
            !$device->isActive() => 'control.refused.inactive',
            DeviceState::Missing === $device->getState() => 'control.refused.offline',
            !$device->can($operation->requires()) => 'control.refused.capability',
            // Eine Betriebsart braucht keinen Sollwert.
            ControlOperation::SetMode !== $operation && !$device->can(Capability::TemperatureTarget) => 'control.refused.no_target',
            default => null,
        };
    }
}
