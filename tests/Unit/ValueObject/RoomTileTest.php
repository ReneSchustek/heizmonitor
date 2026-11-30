<?php

declare(strict_types=1);

namespace App\Tests\Unit\ValueObject;

use App\Entity\Property;
use App\Entity\Room;
use App\Entity\Unit;
use App\Enum\ValueOrigin;
use App\ValueObject\RoomTarget;
use App\ValueObject\RoomTile;
use PHPUnit\Framework\TestCase;

/**
 * Was eine Raumkachel über sich sagt.
 *
 * Die drei Aussagen, auf die es ankommt: Ein zu alter Wert ist kein Wert, ein fehlendes
 * Ventil ist keine Aussage über das Heizen, und zwei Sollwerte sind ein Widerspruch und
 * kein Mittelwert.
 */
final class RoomTileTest extends TestCase
{
    public function testAStaleTileHasAReadingButShowsNoValue(): void
    {
        $tile = new RoomTile($this->room(), 21.0, measuredAt: $this->yesterday(), stale: true, devices: 1);

        self::assertTrue($tile->hasReading());
        self::assertFalse($tile->isCurrent());
    }

    public function testAFreshTileIsCurrent(): void
    {
        $tile = new RoomTile($this->room(), 21.0, measuredAt: $this->yesterday(), devices: 1);

        self::assertTrue($tile->isCurrent());
    }

    public function testARoomWithoutAnyMeasurementHasNoReading(): void
    {
        $tile = new RoomTile($this->room());

        self::assertFalse($tile->hasReading());
        self::assertFalse($tile->isCurrent());
        self::assertNull($tile->source());
    }

    public function testWithoutAValveNothingIsSaidAboutHeating(): void
    {
        // Aus „Soll über Ist" auf „heizt" zu schließen wäre geraten: Das Thermostat kann
        // die Anforderung längst zurückgenommen haben.
        $tile = new RoomTile($this->room(), 18.0, [new RoomTarget('Thermostat', 22.0)], devices: 1);

        self::assertNull($tile->isHeating());
    }

    public function testAnOpenValveMeansHeatingAndAClosedOneDoesNot(): void
    {
        self::assertTrue((new RoomTile($this->room(), 20.0, valve: 35.0))->isHeating());
        self::assertFalse((new RoomTile($this->room(), 20.0, valve: 0.0))->isHeating());
    }

    public function testTwoDifferentTargetsAreReportedAsADisagreement(): void
    {
        $tile = new RoomTile($this->room(), 20.0, [
            new RoomTarget('Fenster', 18.0),
            new RoomTarget('Tür', 22.0),
        ]);

        self::assertTrue($tile->targetsDisagree());
        // Nicht gemittelt: 18 und 22 ergeben keinen Raum mit 20 Grad Soll.
        self::assertCount(2, $tile->targets);
    }

    public function testTwoEqualTargetsAreNoDisagreement(): void
    {
        $tile = new RoomTile($this->room(), 20.0, [
            new RoomTarget('Fenster', 21.0),
            new RoomTarget('Tür', 21.0),
        ]);

        self::assertFalse($tile->targetsDisagree());
    }

    public function testTheShownValueCarriesItsOrigin(): void
    {
        $tile = new RoomTile($this->room(), 21.0, measuredAt: $this->yesterday(), devices: 1);
        $source = $tile->source();

        self::assertNotNull($source);
        self::assertSame(ValueOrigin::Measured, $source->origin);
        self::assertSame('Bad', $source->reference);
        self::assertFalse($source->isForecast());
    }

    private function yesterday(): \DateTimeImmutable
    {
        return new \DateTimeImmutable('2026-03-10 08:00:00', new \DateTimeZone('UTC'));
    }

    private function room(): Room
    {
        $property = new Property('Haus', 'Europe/Berlin', 'EUR', new \DateTimeImmutable('2026-01-01'));

        return new Room(new Unit($property, 'Wohnung'), 'Bad', 1);
    }
}
