<?php

declare(strict_types=1);

namespace App\Service;

use App\Entity\HeatingInterval;
use App\Entity\Property;
use App\Entity\Room;
use App\Repository\HeatingIntervalRepository;
use App\Repository\RoomRepository;
use App\ValueObject\HeatingDay;
use App\ValueObject\PropertyDay;
use Symfony\Component\Clock\ClockInterface;

/**
 * Die Heizzeiten eines Objekts an einem Tag, nach Räumen geordnet.
 *
 * Der Tag beginnt in der Zeitzone des Objekts. In UTC gerechnet begänne der Tag im
 * Sommer um zwei Uhr nachts, und eine durchgeheizte Nacht läge zur Hälfte im Nachbartag.
 *
 * Eine Abfrage für alle Räume, nicht eine je Raum.
 */
final readonly class HeatingOverview
{
    public function __construct(
        private HeatingIntervalRepository $intervals,
        private RoomRepository $rooms,
        private ClockInterface $clock,
    ) {
    }

    /**
     * @return list<HeatingDay>
     */
    public function of(Property $property, \DateTimeImmutable $day): array
    {
        $bounds = PropertyDay::of($property, $day);
        $byRoom = $this->byRoom($this->intervals->findForDay($property, $bounds->from, $bounds->until));
        $now = $this->clock->now();

        return array_map(
            static fn (Room $room): HeatingDay => new HeatingDay(
                $room,
                $bounds->from,
                $bounds->until,
                $now,
                $byRoom[(int) $room->getId()] ?? [],
            ),
            $this->rooms->findActiveFor($property),
        );
    }

    /**
     * @param list<HeatingInterval> $intervals
     *
     * @return array<int, list<HeatingInterval>>
     */
    private function byRoom(array $intervals): array
    {
        $byRoom = [];

        foreach ($intervals as $interval) {
            $room = $interval->getRoom();

            if (null !== $room) {
                $byRoom[(int) $room->getId()][] = $interval;
            }
        }

        return $byRoom;
    }
}
