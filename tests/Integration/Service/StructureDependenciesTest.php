<?php

declare(strict_types=1);

namespace App\Tests\Integration\Service;

use App\Service\StructureDependencies;
use App\Tests\Support\CreatesStructure;
use App\Tests\Support\CreatesUsers;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

/**
 * Was an einem Datensatz hängt.
 *
 * Die Auskunft wird aus der Abbildung gewonnen und nicht aus einer gepflegten Liste. Ein
 * neuer Datentyp, der auf einen Raum zeigt, wird deshalb ohne Zutun mitgezählt; das zählt
 * vor allem für Messwerte, die an Räumen hängen.
 */
final class StructureDependenciesTest extends KernelTestCase
{
    use CreatesStructure;
    use CreatesUsers;

    public function testNothingHangsOnAFreshRoom(): void
    {
        self::bootKernel();
        $property = $this->createProperty('Haus am Hang');
        $room = $this->createRoom($this->createUnit($property, 'Wohnung'), 'Bad');

        self::assertSame([], $this->dependencies()->of($room));
    }

    public function testAUnitCountsItsRooms(): void
    {
        self::bootKernel();
        $property = $this->createProperty('Doppelhaus');
        $unit = $this->createUnit($property, 'Links');
        $this->createRoom($unit, 'Küche');
        $this->createRoom($unit, 'Bad');

        self::assertSame(['room' => 2], $this->dependencies()->of($unit));
    }

    public function testABuildingCountsItsUnits(): void
    {
        self::bootKernel();
        $property = $this->createProperty('Mehrfamilienhaus');
        $building = $this->createBuilding($property, 'Vorderhaus');
        $this->createUnit($property, 'Erdgeschoss', $building);

        self::assertSame(['unit' => 1], $this->dependencies()->of($building));
    }

    public function testAPropertyCountsEverythingBelowIt(): void
    {
        self::bootKernel();
        $property = $this->createProperty('Ferienwohnung');
        $building = $this->createBuilding($property, 'Haupthaus');
        $unit = $this->createUnit($property, 'Ferienwohnung', $building);
        $this->createRoom($unit, 'Wohnraum');

        $hanging = $this->dependencies()->of($property);

        self::assertSame(1, $hanging['building'] ?? 0);
        self::assertSame(1, $hanging['unit'] ?? 0);
        self::assertSame(1, $hanging['room'] ?? 0);
    }

    public function testNothingOfAnotherPropertyIsCounted(): void
    {
        self::bootKernel();
        $mine = $this->createProperty('Meins');
        $other = $this->createProperty('Fremd');
        $this->createUnit($other, 'Fremde Wohnung');

        self::assertSame([], $this->dependencies()->of($mine));
    }

    private function dependencies(): StructureDependencies
    {
        return $this->service(StructureDependencies::class);
    }
}
