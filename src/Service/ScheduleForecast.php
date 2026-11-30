<?php

declare(strict_types=1);

namespace App\Service;

use App\Entity\HeatingSchedule;
use App\Entity\Property;
use App\Entity\Room;
use App\Entity\SmartHomeDevice;
use App\Repository\HeatingScheduleRepository;
use App\Repository\SmartHomeDeviceRepository;
use App\ValueObject\ForecastPoint;
use Symfony\Component\Clock\ClockInterface;

/**
 * Was die Zeitpläne in den nächsten Stunden tun werden.
 *
 * Ohne diese Vorschau merkt niemand, dass sich zwei Pläne widersprechen. Ein Plan für
 * das Objekt und einer für ein Zimmer sehen einzeln beide richtig aus; erst nebeneinander
 * ist zu sehen, dass der eine den anderen an jedem Gerät schlägt.
 *
 * Ein Punkt ohne Geräte wird als solcher ausgewiesen und nicht weggelassen. Wer seinen
 * Plan in der Liste sucht und nicht findet, hält die Vorschau für kaputt; wer ihn
 * durchgestrichen findet, versteht sofort, warum er nicht greift.
 */
final readonly class ScheduleForecast
{
    public function __construct(
        private HeatingScheduleRepository $schedules,
        private SmartHomeDeviceRepository $devices,
        private SchedulePlan $plan,
        private ClockInterface $clock,
    ) {
    }

    /**
     * Die Umschaltpunkte der nächsten Stunden, über alle laufenden Pläne eines Objekts.
     * Die 24 Stunden sind ein Richtwert.
     *
     * @return list<ForecastPoint>
     */
    public function upcoming(Property $property, int $hours = 24): array
    {
        $now = $this->clock->now();
        $until = $now->modify(\sprintf('+%d hours', $hours));
        $schedules = $this->schedules->findActiveFor($property);
        $devices = $this->devices->findForProperty($property);
        $points = [];

        foreach ($schedules as $schedule) {
            // Einmal je Plan und nicht je Punkt: Die Zuordnung ändert sich innerhalb eines
            // Laufs nicht, und ein Wochenplan hat schnell dreißig Punkte.
            $governed = $this->governedDevices($schedules, $schedule, $devices);

            foreach ($this->plan->between($schedule, $now, $until) as $point) {
                $points[] = new ForecastPoint($point->moment, $point->celsius, $schedule, $governed);
            }
        }

        usort($points, static fn (ForecastPoint $left, ForecastPoint $right): int => $left->moment <=> $right->moment);

        return $points;
    }

    /**
     * Der Plan, der für ein Zimmer gilt — der speziellste über seine Geräte.
     *
     * Hängen in einem Zimmer zwei Geräte mit verschiedenen Plänen, gewinnt keiner: Dann
     * gilt für das Zimmer als Ganzes kein einheitlicher Plan, und einen davon zu nennen
     * wäre eine Auskunft, die für das andere Gerät falsch ist.
     */
    public function forRoom(Property $property, Room $room): ?HeatingSchedule
    {
        $schedules = $this->schedules->findActiveFor($property);
        $found = null;

        foreach ($this->devices->findForRoom($room) as $device) {
            $schedule = $this->plan->forDevice($schedules, $device);

            if (null === $schedule) {
                return null;
            }

            if (null !== $found && $found !== $schedule) {
                return null;
            }

            $found = $schedule;
        }

        return $found;
    }

    /**
     * Die Geräte, an denen dieser Plan der speziellste ist.
     *
     * @param list<HeatingSchedule> $schedules
     * @param list<SmartHomeDevice> $devices
     *
     * @return list<SmartHomeDevice>
     */
    private function governedDevices(array $schedules, HeatingSchedule $schedule, array $devices): array
    {
        return array_values(array_filter(
            $devices,
            fn (SmartHomeDevice $device): bool => $this->plan->forDevice($schedules, $device) === $schedule,
        ));
    }
}
