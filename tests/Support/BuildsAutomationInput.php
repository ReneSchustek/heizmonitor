<?php

declare(strict_types=1);

namespace App\Tests\Support;

use App\Entity\Automation;
use App\Entity\AutomationAction;
use App\Entity\AutomationCondition;
use App\Entity\Property;
use App\Entity\Room;
use App\Entity\SmartHomeConnection;
use App\Entity\SmartHomeDevice;
use App\Entity\Unit;
use App\Enum\AutomationActionKind;
use App\Enum\AutomationConditionKind;
use App\Enum\AutomationTriggerKind;
use App\Enum\Capability;
use App\ValueObject\AutomationInput;
use App\ValueObject\RoomTarget;
use App\ValueObject\RoomTile;

/**
 * Eingaben für die Auswertung einer Automation, ohne Datenbank.
 *
 * Hier entscheidet sich, ob die Anwendung in eine bewohnte Wohnung greift. Das muss sich
 * von Hand nachvollziehen lassen: feste Zeitpunkte, runde Werte, benannte Räume.
 *
 * Der Prüfzeitpunkt steht fest. Ein Auslöser, der gegen `now()` prüft, ist nachts um drei
 * ein anderer als mittags — und fällt genau dann um, wenn niemand hinsieht.
 */
trait BuildsAutomationInput
{
    /** Ein Montagnachmittag. */
    private const string MOMENT = '2026-02-09 14:00:00';

    private function automationMoment(string $modify = ''): \DateTimeImmutable
    {
        $moment = new \DateTimeImmutable(self::MOMENT);

        return '' === $modify ? $moment : $moment->modify($modify);
    }

    private function automationProperty(bool $located = true): Property
    {
        $property = new Property('Haus', 'Europe/Berlin', 'EUR', $this->automationMoment('-1 year'));
        $this->withAutomationId($property, 1);

        if ($located) {
            $property->setLatitude('52.520000');
            $property->setLongitude('13.405000');
        }

        return $property;
    }

    private function automationRoom(string $name = 'Bad', int $id = 7): Room
    {
        $unit = new Unit($this->automationProperty(), 'Wohnung');
        $this->withAutomationId($unit, 1);

        $room = new Room($unit, $name, 0);
        $this->withAutomationId($room, $id);

        return $room;
    }

    /**
     * @param list<Capability> $capabilities
     */
    private function automationDevice(
        ?Room $room = null,
        int $id = 3,
        array $capabilities = [],
        ?\DateTimeImmutable $contact = null,
    ): SmartHomeDevice {
        $connection = new SmartHomeConnection($this->automationProperty(), 'Box', 'fake', 'http://box.invalid');
        $this->withAutomationId($connection, 1);

        $device = new SmartHomeDevice($connection, 'ext-'.$id, 'Thermostat');
        $this->withAutomationId($device, $id);
        $device->setRoom($room);

        foreach ($capabilities as $capability) {
            $device->addCapability($capability);
        }

        if ($contact instanceof \DateTimeImmutable) {
            $device->reportedAt($contact);
        }

        return $device;
    }

    private function automation(AutomationTriggerKind $trigger, string $name = 'Probe'): Automation
    {
        $automation = new Automation($this->automationProperty(), $name, $trigger);
        $this->withAutomationId($automation, 11);

        return $automation;
    }

    private function automationCondition(AutomationConditionKind $kind): AutomationCondition
    {
        return new AutomationCondition($kind);
    }

    private function automationAction(AutomationActionKind $kind): AutomationAction
    {
        return new AutomationAction($kind);
    }

    /**
     * @param array<int, RoomTile>        $tiles
     * @param array<int, SmartHomeDevice> $devices
     * @param array<int, ?bool>           $windowOpen
     */
    private function automationInput(
        array $tiles = [],
        array $devices = [],
        array $windowOpen = [],
        ?float $outside = null,
        ?\DateTimeImmutable $sunrise = null,
        ?\DateTimeImmutable $sunset = null,
        bool $absent = false,
        bool $overridden = false,
        string $modify = '',
    ): AutomationInput {
        return new AutomationInput(
            $this->automationProperty(),
            $this->automationMoment($modify),
            $tiles,
            $devices,
            $windowOpen,
            $outside,
            $sunrise,
            $sunset,
            $absent,
            $overridden,
        );
    }

    /**
     * Eine Kachel mit einem jungen Messwert.
     */
    private function automationTile(Room $room, ?float $temperature, bool $stale = false): RoomTile
    {
        return new RoomTile(
            $room,
            $temperature,
            [new RoomTarget('Thermostat', 21.0)],
            null,
            $this->automationMoment(),
            $stale,
            1,
        );
    }

    private function withAutomationId(object $entity, int $id): void
    {
        $property = new \ReflectionProperty($entity, 'id');
        $property->setValue($entity, $id);
    }
}
