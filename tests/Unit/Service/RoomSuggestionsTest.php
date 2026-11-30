<?php

declare(strict_types=1);

namespace App\Tests\Unit\Service;

use App\Entity\MeterDevice;
use App\Entity\Property;
use App\Entity\Room;
use App\Entity\Unit;
use App\Enum\MeterKind;
use App\Service\RoomSuggestions;
use App\ValueObject\RoomSuggestion;
use PHPUnit\Framework\TestCase;

/**
 * Die Vorschläge für die Raumzuordnung.
 *
 * Der Dienst schlägt vor und ordnet nichts zu, auch nicht bei übereinstimmendem Namen. Zwei
 * Bäder können beide „Bad" heißen, und die falsche Zuordnung fiele erst auf, wenn eine
 * Auswertung sie schon benutzt hat.
 */
final class RoomSuggestionsTest extends TestCase
{
    public function testTheSameNameIsTheBestSuggestionButStaysASuggestion(): void
    {
        $bath = $this->room('Bad');
        $suggestions = (new RoomSuggestions())->forDevice($this->device('Bad'), [$this->room('Wohnzimmer'), $bath]);

        self::assertSame($bath, $suggestions[0]->room);
        self::assertSame(100, $suggestions[0]->score);
        self::assertTrue($suggestions[0]->exact);
    }

    public function testTheEndingZimmerDoesNotSeparateTwoNamesForTheSameRoom(): void
    {
        // „Bad" und „Badezimmer" sind wahrscheinlich dasselbe — vorgeschlagen, nicht gesetzt.
        $suggestions = (new RoomSuggestions())->forLabel('Bad', [$this->room('Badezimmer')]);

        self::assertCount(1, $suggestions);
        self::assertSame('Badezimmer', $suggestions[0]->room->getName());
        self::assertFalse($suggestions[0]->exact);
    }

    public function testUmlautsAndSeparatorsDoNotSeparate(): void
    {
        // Das Auflösen der Umlaute ist ein Vergleichsschritt und keine Schreibweise:
        // Herausgegeben wird immer der Name, wie er im Raum steht.
        $suggestions = (new RoomSuggestions())->forLabel('Kueche', [$this->room('Küche')]);

        self::assertCount(1, $suggestions);
        self::assertSame('Küche', $suggestions[0]->room->getName());
        self::assertTrue($suggestions[0]->exact);

        $separated = (new RoomSuggestions())->forLabel('wohn-zimmer', [$this->room('Wohnzimmer')]);
        self::assertTrue($separated[0]->exact);
    }

    public function testAContainedNameRanksHighWithoutBeingExact(): void
    {
        $suggestions = (new RoomSuggestions())->forLabel('Bad', [$this->room('Bad oben')]);

        self::assertCount(1, $suggestions);
        self::assertSame(90, $suggestions[0]->score);
        self::assertFalse($suggestions[0]->exact);
    }

    public function testAnUnrelatedNameIsNoSuggestion(): void
    {
        // Ein Vorschlag, der nichts mit dem Namen zu tun hat, ist ein Ärgernis — nach dem
        // dritten sieht sie niemand mehr an.
        self::assertSame([], (new RoomSuggestions())->forLabel('Bad', [$this->room('Wohnzimmer')]));
    }

    public function testADeviceWithoutALabelGetsNoSuggestions(): void
    {
        self::assertSame([], (new RoomSuggestions())->forDevice($this->device(null), [$this->room('Bad')]));
        self::assertSame([], (new RoomSuggestions())->forLabel('   ', [$this->room('Bad')]));
    }

    public function testTheBestSuggestionComesFirst(): void
    {
        $suggestions = (new RoomSuggestions())->forLabel('Bad', [
            $this->room('Badezimmer'),
            $this->room('Bad'),
        ]);

        self::assertSame(['Bad', 'Badezimmer'], array_map(static fn (RoomSuggestion $s): string => $s->room->getName(), $suggestions));
    }

    private function device(?string $label): MeterDevice
    {
        $device = new MeterDevice($this->unit(), '11654649', MeterKind::HeatCostAllocator);
        $device->setLabel($label);

        return $device;
    }

    private function room(string $name): Room
    {
        return new Room($this->unit(), $name);
    }

    private function unit(): Unit
    {
        static $unit = null;

        return $unit ??= new Unit(new Property('Haus', 'Europe/Berlin', 'EUR', new \DateTimeImmutable('2026-09-04')), 'Wohnung');
    }
}
