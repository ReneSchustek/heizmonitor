<?php

declare(strict_types=1);

namespace App\Service;

use App\Entity\HeatingSchedule;
use App\Entity\ScheduleEntry;

/**
 * Die Wochenansicht eines Plans: welcher Umschaltpunkt steht an welchem Tag.
 *
 * Ein Muster erscheint in jeder Spalte, für die es gilt. „Mo–Fr um 6 Uhr" steht fünfmal
 * in der Woche und bleibt trotzdem eine Zeile im Plan. Wer nur montags etwas sähe, hielte
 * den Rest der Woche für ungeregelt.
 *
 * Die Ansicht rechnet nichts aus, was die Zeitzone beträfe. Sie zeigt Uhrzeiten, wie sie
 * im Plan stehen; wann daraus ein Zeitpunkt wird, entscheidet der Lauf.
 */
final readonly class ScheduleWeek
{
    /**
     * Die Umschaltpunkte je Wochentag — 1 ist Montag, 7 ist Sonntag.
     *
     * @return array<int, list<ScheduleEntry>>
     */
    public function of(HeatingSchedule $schedule): array
    {
        $week = array_fill_keys(range(1, 7), []);

        foreach ($schedule->getEntries() as $entry) {
            foreach (array_keys($week) as $weekday) {
                if ($entry->getDays()->matches($weekday)) {
                    $week[$weekday][] = $entry;
                }
            }
        }

        foreach ($week as $weekday => $entries) {
            usort($entries, static fn (ScheduleEntry $left, ScheduleEntry $right): int => $left->minuteOfDay() <=> $right->minuteOfDay());
            $week[$weekday] = $entries;
        }

        return $week;
    }

    /**
     * Die Stundenmarken der Zeitachse. Alle drei Stunden statt aller vierundzwanzig: Ein
     * Raster aus 24 Linien ist auf einem Telefon nicht mehr lesbar.
     *
     * @return list<int>
     */
    public function hours(): array
    {
        return [0, 3, 6, 9, 12, 15, 18, 21];
    }
}
