<?php

declare(strict_types=1);

namespace App\Tests\Support;

use App\Entity\AnomalyRule;
use App\Entity\BillingPeriod;
use App\Entity\HeatingInterval;
use App\Entity\Property;
use App\Entity\Room;
use App\Entity\SmartHomeConnection;
use App\Entity\SmartHomeDevice;
use App\Entity\Unit;
use App\Enum\AnomalyKind;
use App\Enum\Capability;
use App\Enum\DetectionStage;
use App\ValueObject\AnomalyBilling;
use App\ValueObject\AnomalyInput;
use App\ValueObject\AnomalyPolicy;
use App\ValueObject\DetectedInterval;
use App\ValueObject\RoomTarget;
use App\ValueObject\RoomTile;

/**
 * Eingaben für die Regeln der Auffälligkeitserkennung, ohne Datenbank.
 *
 * Jede Regel behauptet etwas über die Wohnung eines Menschen. Sie muss sich deshalb von
 * Hand nachvollziehen lassen: feste Zeitpunkte, runde Schwellen, benannte Räume.
 *
 * Der Prüfzeitpunkt steht fest. Eine Regel, die gegen `now()` prüft, ist nachts um drei
 * eine andere als mittags — und fällt genau dann um, wenn niemand hinsieht.
 */
trait BuildsAnomalyInput
{
    /** Der Zeitpunkt, gegen den alle Regeln der Tests prüfen. */
    private const string MOMENT = '2026-02-10 14:00:00';

    /** Die Schwellen der Tests: rund, damit die Rechnung im Kopf aufgeht. */
    private const array THRESHOLDS = [
        'temperature_out_of_range' => 5.0,
        'heating_continuously_active' => 240.0,
        'unusually_long_intervals' => 200.0,
        'device_unreachable' => 60.0,
        'battery_low' => 15.0,
        'missing_measurements' => 180.0,
        'consumption_jump' => 50.0,
        'estimated_reading' => 1.0,
        'device_change_in_period' => 1.0,
        'unknown_meter_device' => 1.0,
        'night_heating' => 60.0,
        'window_open_while_heating' => 5.0,
        'activity_versus_consumption' => 50.0,
    ];

    /**
     * @param list<RoomTile>                    $tiles
     * @param list<SmartHomeDevice>             $devices
     * @param array<int, ?bool>                 $windowOpen
     * @param array<int, list<HeatingInterval>> $intervals
     * @param array<int, float>                 $meanMinutes
     * @param list<AnomalyRule>                 $rules
     */
    private function anomalyInput(
        array $tiles = [],
        array $devices = [],
        array $windowOpen = [],
        array $intervals = [],
        array $meanMinutes = [],
        ?AnomalyBilling $billing = null,
        array $rules = [],
    ): AnomalyInput {
        return new AnomalyInput(
            $this->anomalyProperty(),
            $this->anomalyMoment(),
            $tiles,
            $devices,
            $windowOpen,
            $intervals,
            $meanMinutes,
            $billing,
            new AnomalyPolicy($rules, self::THRESHOLDS),
        );
    }

    private function anomalyMoment(string $modify = ''): \DateTimeImmutable
    {
        $moment = new \DateTimeImmutable(self::MOMENT);

        return '' === $modify ? $moment : $moment->modify($modify);
    }

    private function anomalyProperty(): Property
    {
        $property = new Property('Haus', 'Europe/Berlin', 'EUR', $this->anomalyMoment('-1 year'));
        $this->withId($property, 1);

        return $property;
    }

    private function anomalyRoom(string $name = 'Bad', int $id = 7): Room
    {
        $unit = new Unit($this->anomalyProperty(), 'Wohnung');
        $this->withId($unit, 1);

        $room = new Room($unit, $name, 0);
        $this->withId($room, $id);

        return $room;
    }

    /**
     * Eine Kachel, wie sie die Startseite zeigt — mit gemessenem Wert und Sollwert.
     */
    private function anomalyTile(
        Room $room,
        ?float $temperature = null,
        ?float $target = null,
        ?\DateTimeImmutable $measuredAt = null,
        bool $stale = false,
        int $devices = 1,
    ): RoomTile {
        return new RoomTile(
            $room,
            $temperature,
            null === $target ? [] : [new RoomTarget('Thermostat', $target)],
            null,
            $measuredAt ?? $this->anomalyMoment(),
            $stale,
            $devices,
        );
    }

    /**
     * @param list<Capability> $capabilities
     */
    private function anomalyDevice(
        ?Room $room = null,
        string $name = 'Thermostat',
        int $id = 3,
        array $capabilities = [],
        ?int $battery = null,
        ?\DateTimeImmutable $contact = null,
        bool $active = true,
    ): SmartHomeDevice {
        $connection = new SmartHomeConnection($this->anomalyProperty(), 'Box', 'fake', 'http://box.invalid');
        $this->withId($connection, 1);

        $device = new SmartHomeDevice($connection, 'ext-'.$id, $name);
        $this->withId($device, $id);
        $device->setRoom($room);
        $device->setBattery($battery);
        $device->setActive($active);

        foreach ($capabilities as $capability) {
            $device->addCapability($capability);
        }

        if ($contact instanceof \DateTimeImmutable) {
            $device->reportedAt($contact);
        }

        return $device;
    }

    private function anomalyInterval(
        SmartHomeDevice $device,
        ?Room $room,
        \DateTimeImmutable $startedAt,
        ?\DateTimeImmutable $endedAt = null,
        ?float $temperatureStart = null,
        ?float $temperatureEnd = null,
    ): HeatingInterval {
        return new HeatingInterval(
            $device,
            $room,
            new DetectedInterval(
                $startedAt,
                $endedAt,
                DetectionStage::Valve,
                temperatureStart: $temperatureStart,
                temperatureEnd: $temperatureEnd,
            ),
            'v1',
        );
    }

    private function anomalyRule(AnomalyKind $kind, ?Room $room = null, ?SmartHomeDevice $device = null): AnomalyRule
    {
        $rule = new AnomalyRule($this->anomalyProperty(), $kind);
        $rule->setRoom($room);
        $rule->setDevice($device);

        return $rule;
    }

    /**
     * @param array<int, ?float> $consumptionChange
     * @param array<int, bool>   $estimated
     * @param array<int, bool>   $deviceChange
     * @param array<int, ?float> $divergence
     * @param list<string>       $unknownDevices
     */
    private function anomalyBilling(
        array $consumptionChange = [],
        array $estimated = [],
        array $deviceChange = [],
        array $divergence = [],
        array $unknownDevices = [],
    ): AnomalyBilling {
        $unit = new Unit($this->anomalyProperty(), 'Wohnung');
        $this->withId($unit, 1);

        $period = new BillingPeriod(
            $unit,
            'Abrechnung 2024/2025',
            new \DateTimeImmutable('2024-12-01'),
            new \DateTimeImmutable('2025-11-30'),
        );
        $this->withId($period, 4);

        return new AnomalyBilling($period, $consumptionChange, $estimated, $deviceChange, $divergence, $unknownDevices);
    }

    /**
     * Setzt die Kennung, die sonst die Datenbank vergibt.
     *
     * Die Regeln arbeiten mit Kennungen — ohne sie fände keine ihren Raum wieder.
     */
    private function withId(object $entity, int $id): void
    {
        $property = new \ReflectionProperty($entity, 'id');
        $property->setValue($entity, $id);
    }
}
