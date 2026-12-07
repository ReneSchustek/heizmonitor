<?php

declare(strict_types=1);

namespace App\Tests\Support;

use App\Entity\Building;
use App\Entity\Property;
use App\Entity\Room;
use App\Entity\Unit;
use App\Repository\BuildingRepository;
use App\Repository\PropertyRepository;
use App\Repository\RoomRepository;
use App\Repository\UnitRepository;
use Symfony\Component\Clock\ClockInterface;

/**
 * Legt Objekte, Gebäude, Einheiten und Räume für Tests an — über die echten Repositories.
 *
 * Ein von Hand eingefügter Datensatz umginge die Fremdschlüssel und damit genau die Regel,
 * um die es hier geht.
 */
trait CreatesStructure
{
    use UsesServices;

    private function createProperty(string $name, bool $active = true): Property
    {
        $properties = $this->service(PropertyRepository::class);

        $property = new Property($name, 'Europe/Berlin', 'EUR', $this->service(ClockInterface::class)->now());
        $property->setActive($active);
        $properties->save($property);

        return $property;
    }

    private function createBuilding(Property $property, string $name): Building
    {
        $building = new Building($property, $name);
        $this->service(BuildingRepository::class)->save($building);

        return $building;
    }

    private function createUnit(Property $property, string $name, ?Building $building = null): Unit
    {
        $unit = new Unit($property, $name, $building);
        $this->service(UnitRepository::class)->save($unit);

        return $unit;
    }

    private function createRoom(Unit $unit, string $name, bool $active = true): Room
    {
        $rooms = $this->service(RoomRepository::class);

        $room = new Room($unit, $name, $rooms->nextPosition($unit));
        $room->setActive($active);
        $rooms->save($room);

        return $room;
    }
}
