<?php

declare(strict_types=1);

namespace App\ValueObject;

use App\Entity\Property;
use App\Entity\Room;
use App\Entity\SmartHomeDevice;

/**
 * Was eine Automation zur Auswertung zur Verfügung hat.
 *
 * Ohne Datenbank auswertbar. Ein Auslöser bekommt seine Eingaben als Wertobjekt; damit
 * lässt sich jede Entscheidung von Hand nachvollziehen. Das ist nötig, weil eine Automation
 * ohne Rückfrage in eine bewohnte Wohnung eingreift.
 *
 * Der Zeitpunkt steht fest. Ein Auslöser, der selbst nach der Uhr sieht, ist nachts um
 * drei ein anderer als mittags — und fällt genau dann um, wenn niemand hinsieht.
 *
 * Ein Zustand, den niemand gemeldet hat, ist unbekannt und nicht falsch. Der Unterschied
 * zwischen „Fenster zu" und „kein Kontakt" entscheidet, ob eine Automation überhaupt
 * anlaufen darf.
 */
final readonly class AutomationInput
{
    /**
     * @param array<int, RoomTile>              $tiles      der aktuelle Stand je Raumkennung
     * @param array<int, SmartHomeDevice>       $devices    die Geräte des Objekts je Kennung
     * @param array<int, ?bool>                 $windowOpen je Gerät: offen, zu oder unbekannt
     * @param ?float                            $outside    die Außentemperatur, falls bekannt
     * @param ?\DateTimeImmutable               $sunrise    Sonnenaufgang des Tages, falls berechenbar
     * @param bool                              $absent     ob gerade ein Urlaub läuft
     * @param bool                              $overridden ob eine Auszeit läuft
     */
    public function __construct(
        public Property $property,
        public \DateTimeImmutable $moment,
        public array $tiles = [],
        public array $devices = [],
        public array $windowOpen = [],
        public ?float $outside = null,
        public ?\DateTimeImmutable $sunrise = null,
        public ?\DateTimeImmutable $sunset = null,
        public bool $absent = false,
        public bool $overridden = false,
    ) {
    }

    /**
     * Dieselben Eingaben zu einem anderen Zeitpunkt.
     *
     * Für den Blick zurück. Der Probelauf gegen die Vergangenheit schreitet Tage in
     * einem Raster ab; jeden Schritt aus der Datenbank zu holen wären viertausend Runden für
     * eine Zahl. Was sich mit dem Tag ändert, bekommt er mitgereicht.
     */
    public function at(\DateTimeImmutable $moment, ?\DateTimeImmutable $sunrise, ?\DateTimeImmutable $sunset): self
    {
        return new self(
            $this->property,
            $moment,
            $this->tiles,
            $this->devices,
            $this->windowOpen,
            $this->outside,
            $sunrise,
            $sunset,
            $this->absent,
            $this->overridden,
        );
    }

    /**
     * Der Stand eines Raums — `null`, wenn es ihn nicht mehr gibt.
     */
    public function tileOf(?Room $room): ?RoomTile
    {
        return null === $room ? null : ($this->tiles[(int) $room->getId()] ?? null);
    }

    /**
     * Die zuletzt gemessene Temperatur eines Raums — nur, wenn sie jung genug ist.
     *
     * Ein veralteter Wert löst nichts aus. Dass es vor drei Stunden kalt war, ist kein
     * Grund, jetzt zu heizen.
     */
    public function temperatureOf(?Room $room): ?float
    {
        $tile = $this->tileOf($room);

        return null !== $tile && $tile->isCurrent() ? $tile->temperature : null;
    }

    public function deviceOf(?SmartHomeDevice $device): ?SmartHomeDevice
    {
        return null === $device ? null : ($this->devices[(int) $device->getId()] ?? null);
    }

    /**
     * Ob dieses Gerät ein Fenster überhaupt melden kann und es gerade tut.
     */
    public function knowsWindow(?SmartHomeDevice $device): bool
    {
        return null !== $device && null !== ($this->windowOpen[(int) $device->getId()] ?? null);
    }

    public function isWindowOpen(?SmartHomeDevice $device): bool
    {
        return null !== $device && true === ($this->windowOpen[(int) $device->getId()] ?? null);
    }

    /**
     * Der Wochentag als Zahl von 1 für Montag bis 7 für Sonntag.
     */
    public function weekday(): int
    {
        return (int) $this->moment->format('N');
    }

    /**
     * Die Minute des Tages — der Vergleichswert jedes Zeitauslösers.
     */
    public function minuteOfDay(): int
    {
        return (int) $this->moment->format('G') * 60 + (int) $this->moment->format('i');
    }
}
