<?php

declare(strict_types=1);

namespace App\Service;

use App\Entity\DeviceRoomAssignment;
use App\Entity\Room;
use App\Entity\SmartHomeDevice;
use App\Repository\DeviceRoomAssignmentRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Clock\ClockInterface;

/**
 * Die einzige Stelle, an der ein Gerät seinen Raum wechselt.
 *
 * Ein Umzug gilt ab jetzt. Der bisherige Zeitraum wird geschlossen und ein neuer
 * geöffnet; keine einzige bereits geschriebene Zeile wird angefasst. Wer stattdessen nur
 * das Feld am Gerät setzte, verschöbe rückwirkend jede Auswertung — die Messwerte von
 * vorletzter Woche stünden auf einmal im neuen Raum.
 */
final readonly class DeviceRooms
{
    public function __construct(
        private DeviceRoomAssignmentRepository $assignments,
        private EntityManagerInterface $manager,
        private ClockInterface $clock,
    ) {
    }

    /**
     * Ordnet das Gerät einem Raum zu — oder nimmt es aus seinem Raum heraus.
     */
    public function place(SmartHomeDevice $device, ?Room $room, ?\DateTimeImmutable $moment = null): void
    {
        $moment ??= $this->clock->now();
        $open = $this->assignments->openFor($device);

        if (null !== $open && $open->getRoom() === $room) {
            return;
        }

        $open?->endAt($moment);

        if (null !== $room) {
            $this->manager->persist(new DeviceRoomAssignment($device, $room, $moment));
        }

        // Schließen, Öffnen und der Stand am Gerät gehören in einen Schreibvorgang: Ein
        // Abbruch dazwischen hinterließe ein Gerät ohne offenen Zeitraum.
        $device->setRoom($room);
        $this->manager->persist($device);
        $this->manager->flush();
    }

    /**
     * In welchem Raum das Gerät zu diesem Zeitpunkt hing.
     */
    public function roomAt(SmartHomeDevice $device, \DateTimeImmutable $moment): ?Room
    {
        return $this->assignments->at($device, $moment)?->getRoom();
    }
}
