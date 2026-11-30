<?php

declare(strict_types=1);

namespace App\ValueObject;

use App\Entity\Room;

/**
 * Der Überblick der Startseite über den gewählten Zeitraum.
 *
 * Die Reihenfolge folgt der Auffälligkeit. Wer zwölf Kacheln von links nach rechts
 * absucht, findet den einen Raum, auf den es ankommt, als letzten. Er steht deshalb vorn.
 */
final readonly class DashboardSummary
{
    /**
     * @param list<DashboardMetric> $metrics
     * @param list<Outlier>         $outliers der auffälligste zuerst
     * @param list<RoomCourse>      $courses  in der Reihenfolge der Räume
     */
    public function __construct(
        public AnalysisPeriod $period,
        public array $metrics = [],
        public array $outliers = [],
        public array $courses = [],
        public ActivityScatter $scatter = new ActivityScatter(),
        /** Ob für den Zeitraum überhaupt Wetterdaten vorliegen. */
        public bool $hasWeather = false,
        /**
         * Die vom Konto gewählte Reihenfolge der Räume — leer, solange niemand geordnet hat.
         *
         * Wer selbst geordnet hat, will es so. Die Anwendung schiebt ihm dann keinen
         * Ausreißer nach vorn: Eine Reihenfolge, die sich hinter dem Rücken ändert, ist
         * keine.
         *
         * @var list<int>
         */
        public array $roomOrder = [],
    ) {
    }

    /**
     * Die Verläufe, Ausreißer zuerst.
     *
     * @return list<RoomCourse>
     */
    public function orderedCourses(): array
    {
        if ([] !== $this->roomOrder) {
            return $this->byChosenOrder();
        }

        $rooms = $this->outlierRooms();
        $courses = $this->courses;

        usort($courses, static fn (RoomCourse $left, RoomCourse $right): int => [
            isset($rooms[(int) $right->room->getId()]),
            $right->heatingHours(),
        ] <=> [
            isset($rooms[(int) $left->room->getId()]),
            $left->heatingHours(),
        ]);

        return $courses;
    }

    /**
     * Die Verläufe in der gewählten Reihenfolge.
     *
     * Ein Raum, den die Reihenfolge nicht kennt, steht hinten und fehlt nicht. Er ist
     * angelegt worden, nachdem jemand geordnet hat; ihn zu unterschlagen wäre die
     * schlimmste Art von Fehler — niemand vermisst, was er nicht sieht.
     *
     * @return list<RoomCourse>
     */
    private function byChosenOrder(): array
    {
        $byRoom = [];

        foreach ($this->courses as $course) {
            $byRoom[(int) $course->room->getId()] = $course;
        }

        $sorted = [];

        foreach ($this->roomOrder as $id) {
            if (isset($byRoom[$id])) {
                $sorted[] = $byRoom[$id];
                unset($byRoom[$id]);
            }
        }

        return [...$sorted, ...array_values($byRoom)];
    }

    /**
     * Die Kennungen der Räume, die in irgendeiner Kennzahl aus der Reihe fallen.
     *
     * @return array<int, true>
     */
    public function outlierRooms(): array
    {
        $rooms = [];

        foreach ($this->outliers as $outlier) {
            $rooms[(int) $outlier->room->getId()] = true;
        }

        return $rooms;
    }

    public function isOutlier(Room $room): bool
    {
        return isset($this->outlierRooms()[(int) $room->getId()]);
    }
}
