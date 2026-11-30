<?php

declare(strict_types=1);

namespace App\Tests\Integration\Repository;

use App\Repository\BuildingRepository;
use App\Repository\RoomRepository;
use App\Repository\UnitRepository;
use App\Tests\Support\CreatesStructure;
use App\Tests\Support\CreatesUsers;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

/**
 * Die Repositories der Struktur.
 *
 * Zwei Zusagen werden hier geprüft: Kein Finder gibt Daten eines fremden Objekts heraus,
 * und ein deaktivierter Raum verschwindet aus der Gegenwart, ohne aus dem Bestand zu
 * verschwinden.
 */
final class StructureRepositoryTest extends KernelTestCase
{
    use CreatesStructure;
    use CreatesUsers;

    public function testNoFinderReachesIntoAnotherProperty(): void
    {
        self::bootKernel();
        $mine = $this->createProperty('Meins');
        $other = $this->createProperty('Fremd');

        $this->createBuilding($other, 'Fremdes Haus');
        $this->createRoom($this->createUnit($other, 'Fremde Wohnung'), 'Fremder Raum');

        self::assertSame([], $this->service(BuildingRepository::class)->findFor($mine));
        self::assertSame([], $this->service(UnitRepository::class)->findFor($mine));
        self::assertSame([], $this->service(RoomRepository::class)->findFor($mine));
    }

    public function testADeactivatedRoomLeavesThePresentButStaysInTheRecord(): void
    {
        self::bootKernel();
        $property = $this->createProperty('Haus');
        $unit = $this->createUnit($property, 'Wohnung');
        $this->createRoom($unit, 'Bad');
        $this->createRoom($unit, 'Abstellraum', active: false);

        $rooms = $this->service(RoomRepository::class);

        // Aus der Gegenwart verschwunden — im Bestand vollständig da. Ein gelöschter Raum
        // machte jede Auswertung unlesbar, die ihn enthält.
        self::assertCount(1, $rooms->findActiveFor($property));
        self::assertCount(2, $rooms->findFor($property));
    }

    public function testRoomsComeBackInTheChosenOrder(): void
    {
        self::bootKernel();
        $property = $this->createProperty('Haus');
        $unit = $this->createUnit($property, 'Wohnung');
        $first = $this->createRoom($unit, 'Zuerst');
        $second = $this->createRoom($unit, 'Danach');

        $second->setPosition(0);
        $first->setPosition(1);
        $this->service(RoomRepository::class)->saveOrder([$second, $first]);

        $order = array_map(
            static fn ($room): string => $room->getName(),
            $this->service(RoomRepository::class)->findForUnit($unit),
        );

        self::assertSame(['Danach', 'Zuerst'], $order);
    }

    public function testANewRoomLandsAtTheEnd(): void
    {
        self::bootKernel();
        $property = $this->createProperty('Haus');
        $unit = $this->createUnit($property, 'Wohnung');
        $this->createRoom($unit, 'Erster');
        $this->createRoom($unit, 'Zweiter');

        self::assertSame(2, $this->service(RoomRepository::class)->nextPosition($unit));
    }

    public function testTheFirstRoomOfAUnitStartsAtZero(): void
    {
        self::bootKernel();
        $unit = $this->createUnit($this->createProperty('Haus'), 'Wohnung');

        self::assertSame(0, $this->service(RoomRepository::class)->nextPosition($unit));
    }

    public function testAnInactiveBuildingIsNotOffered(): void
    {
        self::bootKernel();
        $property = $this->createProperty('Haus');
        $building = $this->createBuilding($property, 'Nebengebäude');
        $building->setActive(false);
        $this->service(BuildingRepository::class)->save($building);

        self::assertSame([], $this->service(BuildingRepository::class)->findActiveFor($property));
        self::assertCount(1, $this->service(BuildingRepository::class)->findFor($property));
    }

    public function testUnitsAreCountedAndFoundPerBuilding(): void
    {
        self::bootKernel();
        $property = $this->createProperty('Haus');
        $building = $this->createBuilding($property, 'Vorderhaus');
        $this->createUnit($property, 'Vorne', $building);
        $this->createUnit($property, 'Ohne Haus');

        $units = $this->service(UnitRepository::class);

        self::assertCount(1, $units->findForBuilding($building));
        self::assertSame(1, $units->countForBuilding($building));
        self::assertSame(2, $units->countFor($property));
    }

    public function testAnInactiveUnitIsNotOffered(): void
    {
        self::bootKernel();
        $property = $this->createProperty('Haus');
        $unit = $this->createUnit($property, 'Aufgegeben');
        $unit->setActive(false);
        $this->service(UnitRepository::class)->save($unit);

        self::assertSame([], $this->service(UnitRepository::class)->findActiveFor($property));
    }

    public function testRoomsAreCounted(): void
    {
        self::bootKernel();
        $property = $this->createProperty('Haus');
        $unit = $this->createUnit($property, 'Wohnung');
        $this->createRoom($unit, 'Bad');
        $this->createRoom($unit, 'Küche');

        $rooms = $this->service(RoomRepository::class);

        self::assertSame(2, $rooms->countForUnit($unit));
        self::assertSame(2, $rooms->countFor($property));
    }

    public function testAnEmptyBuildingCanBeRemoved(): void
    {
        self::bootKernel();
        $property = $this->createProperty('Haus');
        $building = $this->createBuilding($property, 'Schuppen');

        $this->service(BuildingRepository::class)->remove($building);

        self::assertSame([], $this->service(BuildingRepository::class)->findFor($property));
    }

    public function testARoomCanBeRemovedWhileNothingHangsOnIt(): void
    {
        self::bootKernel();
        $property = $this->createProperty('Haus');
        $unit = $this->createUnit($property, 'Wohnung');
        $room = $this->createRoom($unit, 'Abstellraum');

        $this->service(RoomRepository::class)->remove($room);

        self::assertSame(0, $this->service(RoomRepository::class)->countFor($property));
    }
}
