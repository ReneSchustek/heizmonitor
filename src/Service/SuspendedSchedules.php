<?php

declare(strict_types=1);

namespace App\Service;

use App\Entity\HeatingSchedule;
use App\Entity\SmartHomeDevice;
use App\Entity\TemporaryOverride;
use App\Repository\HeatingScheduleRepository;

/**
 * Setzt Zeitpläne für die Dauer einer Auszeit aus — und lässt sie danach wieder laufen.
 *
 * Ausgesetzt, nicht überstimmt. Sonst schaltete der Wochenplan die Wohnung mitten im
 * Urlaub wieder auf Wohlfühltemperatur, und die Absenkung wäre nach dem ersten
 * Umschaltpunkt vorbei.
 *
 * Nur die, die vorher liefen. Wer einen Plan vor dem Urlaub selbst angehalten hat,
 * findet ihn danach angehalten vor. Welche das waren, steht an der Auszeit — sonst wäre
 * nach zwei Wochen nicht mehr zu sagen, wer welchen Plan angehalten hat.
 */
final readonly class SuspendedSchedules
{
    public function __construct(
        private HeatingScheduleRepository $schedules,
        private SchedulePlan $plan,
    ) {
    }

    /**
     * Die Zeitpläne, die diese Auszeit aussetzen würde.
     *
     * @param list<SmartHomeDevice> $devices
     *
     * @return list<HeatingSchedule>
     */
    public function affectedBy(TemporaryOverride $override, array $devices): array
    {
        if (!$override->getKind()->suspendsSchedules()) {
            return [];
        }

        $active = $this->schedules->findActiveFor($override->getProperty());
        $affected = [];

        foreach ($devices as $device) {
            $schedule = $this->plan->forDevice($active, $device);

            if (null !== $schedule && !\in_array($schedule, $affected, true)) {
                $affected[] = $schedule;
            }
        }

        return $affected;
    }

    /**
     * @param list<SmartHomeDevice> $devices
     */
    public function suspend(TemporaryOverride $override, array $devices): void
    {
        foreach ($this->affectedBy($override, $devices) as $schedule) {
            $schedule->setActive(false);
            $this->schedules->save($schedule);
            $override->suspended($schedule);
        }
    }

    public function release(TemporaryOverride $override): void
    {
        foreach ($override->getSuspendedSchedules() as $schedule) {
            $schedule->setActive(true);
            $this->schedules->save($schedule);
        }

        $override->releaseSchedules();
    }
}
