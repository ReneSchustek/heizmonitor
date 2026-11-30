<?php

declare(strict_types=1);

namespace App\ValueObject;

use App\Entity\Room;
use App\Enum\ValueOrigin;

/**
 * Was auf der Startseite über einen Raum steht.
 *
 * Ein veralteter Wert wird nicht gezeigt. Liegt die letzte Messung länger zurück, als
 * der Takt es erlaubt, steht dort der Zeitpunkt und kein Messwert: Eine Zahl von gestern
 * sähe genauso aus wie eine von jetzt, und genau das ist der Fehler, den niemand bemerkt.
 *
 * Über Sollwerte wird nicht gemittelt. Die gemessenen Temperaturen eines Raums lassen
 * sich mitteln — sie beschreiben denselben Raum. Zwei Sollwerte beschreiben zwei
 * Entscheidungen und bleiben deshalb einzeln stehen.
 *
 * Der Heizzustand kommt aus der Ventilstellung. Aus „Soll über Ist" auf „heizt" zu
 * schließen wäre geraten: Ein Thermostat kann die Anforderung längst zurückgenommen haben.
 * Meldet kein Gerät des Raums eine Ventilstellung, sagt die Kachel dazu nichts.
 */
final readonly class RoomTile
{
    /**
     * @param list<RoomTarget> $targets      je Gerät ein Sollwert
     * @param float|null       $valve        mittlere Ventilstellung in Prozent
     * @param int              $devices      wie viele aktive Geräte im Raum hängen
     */
    public function __construct(
        public Room $room,
        public ?float $temperature = null,
        public array $targets = [],
        public ?float $valve = null,
        public ?\DateTimeImmutable $measuredAt = null,
        public bool $stale = false,
        public int $devices = 0,
    ) {
    }

    /**
     * Ob überhaupt je etwas gemessen wurde. Ein Raum ohne Gerät gehört dazu.
     */
    public function hasReading(): bool
    {
        return null !== $this->measuredAt;
    }

    /**
     * Ob ein Wert gezeigt werden darf: gemessen und jung genug.
     */
    public function isCurrent(): bool
    {
        return $this->hasReading() && !$this->stale;
    }

    /**
     * Ob geheizt wird. `null` heißt: Kein Gerät des Raums meldet eine Ventilstellung —
     * dann steht dort nichts statt einer geratenen Aussage.
     */
    public function isHeating(): ?bool
    {
        return null === $this->valve ? null : $this->valve > 0.0;
    }

    public function targetsDisagree(): bool
    {
        return \count(array_unique(array_map(static fn (RoomTarget $target): float => $target->value, $this->targets))) > 1;
    }

    /**
     * Die Herkunft der angezeigten Zahlen. Sie stammen aus der Messreihe des Raums, nicht
     * aus einem Abruf an der Anlage — die Startseite befragt kein Gerät.
     */
    public function source(): ?ValueSource
    {
        return null === $this->measuredAt
            ? null
            : new ValueSource(ValueOrigin::Measured, $this->room->getName(), $this->measuredAt);
    }
}
