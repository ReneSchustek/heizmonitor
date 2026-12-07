<?php

declare(strict_types=1);

namespace App\Tests\Integration\Service;

use App\Entity\Building;
use App\Entity\DashboardPreference;
use App\Entity\DeviceGroup;
use App\Entity\HeatingProfile;
use App\Entity\Property;
use App\Entity\Room;
use App\Entity\SmartHomeConnection;
use App\Entity\Unit;
use App\Service\StructureDependencies;
use App\Tests\Support\CreatesStructure;
use App\Tests\Support\CreatesUsers;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Translation\TranslatorBagInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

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

    public function testEveryPossibleDependencyHasAName(): void
    {
        // Sonst stünde in der Meldung der rohe Schlüssel statt „2 Geräte“.
        self::bootKernel();
        $guarded = [Property::class, Building::class, Unit::class, Room::class, SmartHomeConnection::class, DeviceGroup::class, HeatingProfile::class];
        $translator = $this->service(TranslatorInterface::class);
        self::assertInstanceOf(TranslatorBagInterface::class, $translator);
        $missing = [];

        foreach ($this->service(EntityManagerInterface::class)->getMetadataFactory()->getAllMetadata() as $metadata) {
            foreach ($metadata->getAssociationMappings() as $mapping) {
                // Die persönliche Ansicht zählt beim Entfernen nicht mit.
                if (!$mapping->isToOneOwningSide() || !\in_array($mapping->targetEntity, $guarded, true) || DashboardPreference::class === $metadata->getName()) {
                    continue;
                }

                $short = substr($metadata->getName(), (int) strrpos($metadata->getName(), '\\') + 1);
                $key = 'structure.dependency.'.mb_strtolower((string) preg_replace('/(?<!^)[A-Z]/', '_$0', $short));

                foreach (['de', 'en'] as $locale) {
                    if (!$translator->getCatalogue($locale)->defines($key)) {
                        $missing[$locale.' '.$key] = true;
                    }
                }
            }
        }

        self::assertSame([], array_keys($missing));
    }

    private function dependencies(): StructureDependencies
    {
        return $this->service(StructureDependencies::class);
    }
}
