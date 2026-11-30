<?php

declare(strict_types=1);

namespace App\Service;

use App\Entity\DeviceGroup;
use App\Entity\HeatingSchedule;
use App\Entity\ScheduleEntry;
use App\Entity\SmartHomeDevice;
use App\ValueObject\SwitchPoint;

/**
 * Welcher Zeitplan für ein Gerät gilt — und wann er was schaltet.
 *
 * Ohne Datenbank und ohne Uhr: Pläne, ein Gerät und ein Zeitraum gehen hinein, Umschaltpunkte
 * kommen heraus. Nur so lässt sich eine ganze Woche in Millisekunden durchspielen, statt
 * eine Woche zu warten.
 *
 * Der speziellste Plan gewinnt: Gerät vor Raum vor Gruppe vor Objekt. Bei gleicher
 * Genauigkeit gewinnt der zuletzt angelegte — irgendeine Regel muss es geben, und die
 * jüngere Entscheidung ist die wahrscheinlichere.
 *
 * Gerechnet wird in der Zeitzone des Objekts. Ein Umschaltpunkt „06:00" meint sechs Uhr
 * morgens dort, auch in der Nacht der Zeitumstellung. In UTC gerechnet schaltete der Plan
 * im Sommer eine Stunde falsch.
 */
final readonly class SchedulePlan
{
    /**
     * Der Plan, der für dieses Gerät gilt — oder `null`, wenn keiner zutrifft.
     *
     * @param list<HeatingSchedule> $schedules
     */
    public function forDevice(array $schedules, SmartHomeDevice $device): ?HeatingSchedule
    {
        $best = null;

        foreach ($schedules as $schedule) {
            if (!$this->applies($schedule, $device)) {
                continue;
            }

            if (null === $best || $schedule->specificity() > $best->specificity()) {
                $best = $schedule;

                continue;
            }

            if ($schedule->specificity() === $best->specificity() && (int) $schedule->getId() > (int) $best->getId()) {
                $best = $schedule;
            }
        }

        return $best;
    }

    /**
     * Ob der Plan dieses Gerät überhaupt betrifft.
     *
     * Verglichen werden die Objekte selbst und nicht ihre Kennungen: Innerhalb eines
     * Entitätenmanagers gibt es je Datensatz genau ein Objekt. Über die Kennung verglichen
     * hielte ein noch nicht gespeicherter Plan jedes Gerät für seines — zwei leere
     * Kennungen sind gleich.
     */
    public function applies(HeatingSchedule $schedule, SmartHomeDevice $device): bool
    {
        if (!$schedule->isActive()) {
            return false;
        }

        if (null !== $schedule->getDevice()) {
            return $schedule->getDevice() === $device;
        }

        if (null !== $schedule->getRoom()) {
            return $schedule->getRoom() === $device->getRoom();
        }

        $group = $schedule->getGroup();

        if (null !== $group) {
            return $this->inGroup($group, $device);
        }

        // Ohne Zuordnung gilt er für das ganze Objekt — aber nur für dessen Geräte.
        return $schedule->getProperty() === $device->getConnection()->getProperty();
    }

    /**
     * Die Umschaltpunkte eines Plans zwischen zwei Zeitpunkten — `$from` ausschließend,
     * `$until` einschließend.
     *
     * Ausschließend am Anfang, weil `$from` in aller Regel der zuletzt ausgeführte Punkt
     * ist: Ihn noch einmal auszuführen wäre ein zweiter Eingriff in die Wohnung.
     *
     * @return list<SwitchPoint>
     */
    public function between(HeatingSchedule $schedule, \DateTimeImmutable $from, \DateTimeImmutable $until): array
    {
        if ($until <= $from) {
            return [];
        }

        $zone = new \DateTimeZone($schedule->getProperty()->getTimezone());
        $points = [];
        $day = $from->setTimezone($zone)->setTime(0, 0);
        $last = $until->setTimezone($zone)->setTime(0, 0);

        while ($day <= $last) {
            foreach ($schedule->getEntries() as $entry) {
                $moment = $this->momentOf($day, $entry);

                if ($moment > $from && $moment <= $until && $entry->getDays()->matches((int) $day->format('N'))) {
                    $points[] = new SwitchPoint($moment, $entry->getCelsius(), $entry);
                }
            }

            $day = $day->modify('+1 day');
        }

        usort($points, static fn (SwitchPoint $left, SwitchPoint $right): int => $left->moment <=> $right->moment);

        return $points;
    }

    /**
     * Der letzte Umschaltpunkt bis zu einem Zeitpunkt — das, was jetzt gelten sollte.
     */
    public function lastBefore(HeatingSchedule $schedule, \DateTimeImmutable $moment): ?SwitchPoint
    {
        // Jedes Muster wiederholt sich spätestens wöchentlich. Acht statt sieben Tage, weil die
        // Untergrenze von between() ausgeschlossen ist.
        $points = $this->between($schedule, $moment->modify('-8 days'), $moment);

        return [] === $points ? null : $points[array_key_last($points)];
    }

    private function inGroup(DeviceGroup $group, SmartHomeDevice $device): bool
    {
        foreach ($group->getDevices() as $member) {
            if ($member === $device) {
                return true;
            }
        }

        // Ein Raum in der Gruppe folgt dem Raum: Was heute dort hängt, ist dabei.
        foreach ($group->getRooms() as $room) {
            if ($room === $device->getRoom()) {
                return true;
            }
        }

        return false;
    }

    /**
     * Der Zeitpunkt eines Umschaltpunkts an einem bestimmten Tag.
     *
     * In der Nacht der Zeitumstellung kann eine Uhrzeit ausfallen oder doppelt vorkommen.
     * `setTime()` löst beides so auf, wie es ein Wecker täte: Die ausgefallene Stunde
     * schaltet zur nächsten gültigen, die doppelte einmal.
     */
    private function momentOf(\DateTimeImmutable $day, ScheduleEntry $entry): \DateTimeImmutable
    {
        return $day->setTime(intdiv($entry->minuteOfDay(), 60), $entry->minuteOfDay() % 60);
    }
}
