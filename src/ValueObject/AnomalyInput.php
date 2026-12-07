<?php

declare(strict_types=1);

namespace App\ValueObject;

use App\Entity\HeatingInterval;
use App\Entity\Property;
use App\Entity\Room;
use App\Entity\SmartHomeDevice;

/**
 * Was eine Regel der Auffälligkeitserkennung zur Verfügung hat.
 *
 * Ohne Datenbank prüfbar. Eine Regel bekommt ihre Eingaben als Wertobjekt; damit lässt
 * sich jede Beobachtung von Hand nachvollziehen, und das muss sie, denn sie behauptet
 * etwas über die Wohnung eines Menschen.
 *
 * Einmal zusammengetragen, an alle Regeln gereicht. Mit je eigenen Abfragen je Regel
 * kämen bei jedem Prüflauf, alle fünf Minuten, ebenso viele Runden zur Datenbank hinzu.
 */
final readonly class AnomalyInput
{
    /**
     * @param list<RoomTile>                       $tiles       der aktuelle Stand je Raum
     * @param list<SmartHomeDevice>                $devices     die Geräte des Objekts
     * @param array<int, ?bool>                    $windowOpen  je Gerät: offen, zu oder unbekannt
     * @param array<int, list<HeatingInterval>>    $intervals   die jüngsten Intervalle je Raum
     * @param array<int, float>                    $meanMinutes das eigene Mittel je Raum in Minuten
     * @param list<AnomalyBilling>                 $billings    je Einheit die jüngste Abrechnungsperiode
     */
    public function __construct(
        public Property $property,
        public \DateTimeImmutable $moment,
        public array $tiles,
        public array $devices,
        public array $windowOpen,
        public array $intervals,
        public array $meanMinutes,
        public array $billings,
        public AnomalyPolicy $policy,
    ) {
    }

    /**
     * Ob dieses Gerät ein offenes Fenster überhaupt melden kann.
     *
     * Ohne Kontakt keine Aussage über ein Fenster. „Fenster offen" ohne Kontakt wäre eine
     * Diagnose; gemessen ist dann nur ein Temperaturabfall bei laufender Heizung.
     */
    public function knowsWindow(SmartHomeDevice $device): bool
    {
        return null !== ($this->windowOpen[(int) $device->getId()] ?? null);
    }

    public function isWindowOpen(SmartHomeDevice $device): bool
    {
        return true === ($this->windowOpen[(int) $device->getId()] ?? null);
    }

    /**
     * Der Raum zu einer Kennung — die Abrechnungsregeln arbeiten mit Kennungen und brauchen
     * für den Befund den Namen.
     */
    public function roomOf(int $id): ?Room
    {
        foreach ($this->tiles as $tile) {
            if ($tile->room->getId() === $id) {
                return $tile->room;
            }
        }

        return null;
    }

    /**
     * Die jüngsten Heizintervalle eines Raums.
     *
     * @return list<HeatingInterval>
     */
    public function intervalsOf(int $roomId): array
    {
        return $this->intervals[$roomId] ?? [];
    }
}
