<?php

declare(strict_types=1);

namespace App\ValueObject;

use App\Entity\Property;

/**
 * Ein Tag, wie ihn das Objekt erlebt — von Mitternacht bis Mitternacht in seiner Zeitzone.
 *
 * In UTC gerechnet begänne der Tag im Sommer um zwei Uhr nachts, und jeder
 * Tageswert enthielte zwei Nächte halb. Die Grenze gehört deshalb dorthin, wo das Objekt
 * steht.
 *
 * Das Ende ist `+1 day` und nicht `+24 Stunden`. An einem Tag mit Zeitumstellung hat
 * der Tag 23 oder 25 Stunden, und beide gehören ganz in ihren Tageswert.
 */
final readonly class PropertyDay
{
    private function __construct(
        public \DateTimeImmutable $from,
        public \DateTimeImmutable $until,
    ) {
    }

    /**
     * Der letzte Tag, der am Ort des Objekts schon zu Ende ist.
     */
    public static function yesterday(Property $property, \DateTimeImmutable $now): \DateTimeImmutable
    {
        return $now->setTimezone(new \DateTimeZone($property->getTimezone()))->modify('-1 day');
    }

    public static function of(Property $property, \DateTimeImmutable $day): self
    {
        $midnight = $day->format('Y-m-d').' 00:00:00';
        $from = new \DateTimeImmutable($midnight, new \DateTimeZone($property->getTimezone()));

        return new self($from, $from->modify('+1 day'));
    }
}
