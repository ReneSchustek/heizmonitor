<?php

declare(strict_types=1);

namespace App\Tests\Unit\Service;

use App\Entity\Building;
use App\Entity\DeviceGroup;
use App\Entity\HeatingSchedule;
use App\Entity\Property;
use App\Entity\Room;
use App\Entity\ScheduleEntry;
use App\Entity\SmartHomeConnection;
use App\Entity\SmartHomeDevice;
use App\Entity\Unit;
use App\Enum\DayPattern;
use App\Service\SchedulePlan;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * Die Auswahl des zutreffenden Plans und seine Umschaltpunkte.
 *
 * Ohne Datenbank und ohne Uhr. Nur so lässt sich eine ganze Woche in Millisekunden
 * durchspielen — und die Nacht der Zeitumstellung gleich mit, in beide Richtungen.
 */
#[CoversClass(SchedulePlan::class)]
final class SchedulePlanTest extends TestCase
{
    public function testASimulatedWeekSwitchesAtTheRightMoments(): void
    {
        $property = $this->property();
        $schedule = new HeatingSchedule($property, 'Woche');

        // Vier Punkte Montag bis Freitag, zwei am Wochenende.
        foreach ([['06:00', 21.0], ['08:30', 19.0], ['17:00', 21.5], ['22:00', 17.0]] as [$time, $celsius]) {
            $schedule->addEntry(new ScheduleEntry(DayPattern::WorkDays, $time, $celsius));
        }

        foreach ([['08:00', 21.0], ['23:00', 17.0]] as [$time, $celsius]) {
            $schedule->addEntry(new ScheduleEntry(DayPattern::Weekend, $time, $celsius));
        }

        // Montag, 2. März 2026, 00:00 Ortszeit bis zum darauffolgenden Montag.
        $from = new \DateTimeImmutable('2026-03-02 00:00:00', new \DateTimeZone('Europe/Berlin'));
        $points = $this->plan()->between($schedule, $from, $from->modify('+7 days'));

        self::assertCount(5 * 4 + 2 * 2, $points);

        $moments = array_map(
            static fn ($point): string => $point->moment->setTimezone(new \DateTimeZone('Europe/Berlin'))->format('D H:i'),
            $points,
        );

        self::assertSame('Mon 06:00', $moments[0]);
        self::assertSame('Mon 22:00', $moments[3]);
        self::assertSame('Sat 08:00', $moments[20]);
        self::assertSame('Sun 23:00', $moments[23]);
    }

    public function testTheStartIsExclusiveAndTheEndInclusive(): void
    {
        $schedule = new HeatingSchedule($this->property(), 'Grenzen');
        $schedule->addEntry(new ScheduleEntry(DayPattern::Daily, '06:00', 21.0));

        $six = new \DateTimeImmutable('2026-03-02 06:00:00', new \DateTimeZone('Europe/Berlin'));

        // Der Anfang ist in aller Regel der zuletzt ausgeführte Punkt: Ihn noch einmal
        // auszuführen wäre ein zweiter Eingriff in die Wohnung.
        self::assertCount(0, $this->plan()->between($schedule, $six, $six));
        self::assertCount(1, $this->plan()->between($schedule, $six->modify('-1 second'), $six));
        self::assertCount(0, $this->plan()->between($schedule, $six, $six->modify('+1 second')));
    }

    public function testAnEmptyRangeYieldsNothing(): void
    {
        $schedule = new HeatingSchedule($this->property(), 'Leer');
        $schedule->addEntry(new ScheduleEntry(DayPattern::Daily, '06:00', 21.0));

        $moment = new \DateTimeImmutable('2026-03-02 12:00:00', new \DateTimeZone('Europe/Berlin'));

        self::assertSame([], $this->plan()->between($schedule, $moment, $moment->modify('-1 hour')));
    }

    public function testTheSwitchToSummerTimeKeepsTheLocalHour(): void
    {
        $schedule = new HeatingSchedule($this->property(), 'Sommerzeit');
        $schedule->addEntry(new ScheduleEntry(DayPattern::Daily, '06:00', 21.0));

        // In der Nacht zum 29. März 2026 springt die Uhr von 02:00 auf 03:00.
        $from = new \DateTimeImmutable('2026-03-28 00:00:00', new \DateTimeZone('Europe/Berlin'));
        $points = $this->plan()->between($schedule, $from, $from->modify('+3 days'));

        $local = array_map(
            static fn ($point): string => $point->moment->setTimezone(new \DateTimeZone('Europe/Berlin'))->format('Y-m-d H:i P'),
            $points,
        );

        // Sechs Uhr bleibt sechs Uhr — in UTC gerechnet schaltete der Plan danach eine
        // Stunde falsch.
        self::assertSame([
            '2026-03-28 06:00 +01:00',
            '2026-03-29 06:00 +02:00',
            '2026-03-30 06:00 +02:00',
        ], $local);
    }

    public function testTheSwitchToWinterTimeKeepsTheLocalHour(): void
    {
        $schedule = new HeatingSchedule($this->property(), 'Winterzeit');
        $schedule->addEntry(new ScheduleEntry(DayPattern::Daily, '02:30', 17.0));

        // In der Nacht zum 25. Oktober 2026 springt die Uhr von 03:00 auf 02:00; 02:30
        // gibt es an diesem Tag zweimal. Geschaltet wird einmal.
        $from = new \DateTimeImmutable('2026-10-24 00:00:00', new \DateTimeZone('Europe/Berlin'));
        $points = $this->plan()->between($schedule, $from, $from->modify('+2 days'));

        self::assertCount(2, $points);

        $local = array_map(
            static fn ($point): string => $point->moment->setTimezone(new \DateTimeZone('Europe/Berlin'))->format('Y-m-d H:i'),
            $points,
        );

        self::assertSame(['2026-10-24 02:30', '2026-10-25 02:30'], $local);
    }

    public function testAMissingHourSwitchesAtTheNextValidMoment(): void
    {
        $schedule = new HeatingSchedule($this->property(), 'Lücke');
        // 02:30 gibt es am 29. März 2026 nicht: Die Stunde fällt aus.
        $schedule->addEntry(new ScheduleEntry(DayPattern::Daily, '02:30', 21.0));

        $from = new \DateTimeImmutable('2026-03-29 00:00:00', new \DateTimeZone('Europe/Berlin'));
        $points = $this->plan()->between($schedule, $from, $from->modify('+1 day'));

        // Wie ein Wecker: Die ausgefallene Uhrzeit schaltet zur nächsten gültigen — sie
        // fällt nicht aus, denn dann bliebe die Wohnung auf dem Nachtwert stehen.
        self::assertCount(1, $points);
        self::assertSame(
            '2026-03-29 03:30',
            $points[0]->moment->setTimezone(new \DateTimeZone('Europe/Berlin'))->format('Y-m-d H:i'),
        );
    }

    public function testTheMostSpecificScheduleWins(): void
    {
        $property = $this->property();
        $room = $this->room($property);
        $device = $this->device($property, $room);
        $group = new DeviceGroup($property, 'Erdgeschoss');
        $group->addDevice($device);

        $forProperty = new HeatingSchedule($property, 'Objekt');
        $forGroup = new HeatingSchedule($property, 'Gruppe');
        $forGroup->setGroup($group);
        $forRoom = new HeatingSchedule($property, 'Zimmer');
        $forRoom->setRoom($room);
        $forDevice = new HeatingSchedule($property, 'Gerät');
        $forDevice->setDevice($device);

        $plan = $this->plan();

        self::assertSame($forProperty, $plan->forDevice([$forProperty], $device));
        self::assertSame($forGroup, $plan->forDevice([$forProperty, $forGroup], $device));
        self::assertSame($forRoom, $plan->forDevice([$forProperty, $forGroup, $forRoom], $device));
        self::assertSame($forDevice, $plan->forDevice([$forProperty, $forGroup, $forRoom, $forDevice], $device));
        // Die Reihenfolge der Liste entscheidet nicht — sonst hinge das Ergebnis an der
        // Reihenfolge in der Datenbank.
        self::assertSame($forDevice, $plan->forDevice([$forDevice, $forRoom, $forGroup, $forProperty], $device));
    }

    public function testAtEqualSpecificityTheYoungerDecisionWins(): void
    {
        $property = $this->property();
        $room = $this->room($property);
        $device = $this->device($property, $room);

        $older = $this->withId(new HeatingSchedule($property, 'Zuerst'), 1);
        $younger = $this->withId(new HeatingSchedule($property, 'Danach'), 2);
        $older->setRoom($room);
        $younger->setRoom($room);

        // Irgendeine Regel muss es geben, und die jüngere Entscheidung ist die
        // wahrscheinlichere.
        self::assertSame($younger, $this->plan()->forDevice([$older, $younger], $device));
        self::assertSame($younger, $this->plan()->forDevice([$younger, $older], $device));
    }

    public function testAPausedScheduleGovernsNothing(): void
    {
        $property = $this->property();
        $device = $this->device($property, $this->room($property));
        $schedule = new HeatingSchedule($property, 'Angehalten');
        $schedule->setActive(false);

        self::assertFalse($this->plan()->applies($schedule, $device));
        self::assertNull($this->plan()->forDevice([$schedule], $device));
    }

    public function testAScheduleOfAnotherPropertyDoesNotApply(): void
    {
        $property = $this->property();
        $device = $this->device($property, $this->room($property));

        self::assertFalse($this->plan()->applies(new HeatingSchedule($this->property(), 'Fremd'), $device));
    }

    public function testAGroupReachesItsDevicesAndItsRooms(): void
    {
        $property = $this->property();
        $room = $this->room($property);
        $inRoom = $this->device($property, $room);
        $listed = $this->device($property, $this->room($property, 'Küche'));
        $outside = $this->device($property, $this->room($property, 'Bad'));

        $group = new DeviceGroup($property, 'Gemischt');
        $group->addRoom($room);
        $group->addDevice($listed);

        $schedule = new HeatingSchedule($property, 'Gruppe');
        $schedule->setGroup($group);

        $plan = $this->plan();

        // Ein Zimmer in der Gruppe folgt dem Zimmer: Was heute dort hängt, ist dabei.
        self::assertTrue($plan->applies($schedule, $inRoom));
        self::assertTrue($plan->applies($schedule, $listed));
        self::assertFalse($plan->applies($schedule, $outside));
    }

    public function testADeviceScheduleOnlyMeansThatDevice(): void
    {
        $property = $this->property();
        $room = $this->room($property);
        $device = $this->device($property, $room);
        $other = $this->device($property, $room);

        $schedule = new HeatingSchedule($property, 'Gerät');
        $schedule->setDevice($device);

        self::assertTrue($this->plan()->applies($schedule, $device));
        self::assertFalse($this->plan()->applies($schedule, $other));
    }

    public function testARoomScheduleDoesNotReachADeviceWithoutARoom(): void
    {
        $property = $this->property();
        $schedule = new HeatingSchedule($property, 'Zimmer');
        $schedule->setRoom($this->room($property));

        self::assertFalse($this->plan()->applies($schedule, $this->device($property, null)));
    }

    public function testAnEmptyGroupReachesNothing(): void
    {
        $property = $this->property();
        $schedule = new HeatingSchedule($property, 'Gruppe');
        $schedule->setGroup(new DeviceGroup($property, 'Leer'));

        self::assertFalse($this->plan()->applies($schedule, $this->device($property, $this->room($property))));
    }

    public function testTheLastPointBeforeAMomentIsWhatShouldApply(): void
    {
        $schedule = new HeatingSchedule($this->property(), 'Tag');
        $schedule->addEntry(new ScheduleEntry(DayPattern::Daily, '06:00', 21.0));
        $schedule->addEntry(new ScheduleEntry(DayPattern::Daily, '22:00', 17.0));

        $moment = new \DateTimeImmutable('2026-03-02 23:30:00', new \DateTimeZone('Europe/Berlin'));
        $point = $this->plan()->lastBefore($schedule, $moment);

        self::assertNotNull($point);
        self::assertSame(17.0, $point->celsius);
    }

    public function testWithoutAnyPointThereIsNothingBefore(): void
    {
        $schedule = new HeatingSchedule($this->property(), 'Leer');

        self::assertNull($this->plan()->lastBefore($schedule, new \DateTimeImmutable('2026-03-02 12:00:00')));
    }

    /**
     * Eine Kennung, wie sie die Datenbank vergäbe.
     *
     * Der Rang bei gleicher Genauigkeit hängt an der Reihenfolge des Anlegens. Ohne
     * Kennung wäre genau die Regel nicht zu prüfen, um die es hier geht.
     */
    private function withId(HeatingSchedule $schedule, int $id): HeatingSchedule
    {
        $property = new \ReflectionProperty($schedule, 'id');
        $property->setValue($schedule, $id);

        return $schedule;
    }

    private function plan(): SchedulePlan
    {
        return new SchedulePlan();
    }

    private function property(): Property
    {
        return new Property('Haus', 'Europe/Berlin', 'EUR', new \DateTimeImmutable('2026-01-01'));
    }

    private function room(Property $property, string $name = 'Wohnzimmer'): Room
    {
        return new Room(new Unit($property, 'Wohnung', new Building($property, 'Haus')), $name, 1);
    }

    private function device(Property $property, ?Room $room): SmartHomeDevice
    {
        $device = new SmartHomeDevice(
            new SmartHomeConnection($property, 'Anlage', 'fake', 'http://anlage.example'),
            'fake-1',
            'Thermostat',
        );

        $device->setRoom($room);

        return $device;
    }
}
