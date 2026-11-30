<?php

declare(strict_types=1);

namespace App\ValueObject;

/**
 * Der Beginn eines Tages in der Zeitzone eines Objekts.
 *
 * Ein Tag aus der Datenbank hat keine Zeitzone. Eine Spalte vom Typ `date` kommt als
 * Mitternacht in der Vorgabezeitzone des Prozesses zurück; gerechnet wird aber gegen
 * Zeitpunkte in der Zeitzone des Objekts. Wer beides mischt, bekommt eine Abrechnungsperiode
 * mit 21 statt 20 Tagen — der Versatz allein reicht für einen weiteren angefangenen Tag.
 *
 * Die Uhrzeit wird ausdrücklich genannt. Ohne sie übernähme die Umwandlung die aktuelle
 * Stunde, und der Tag begänne mittags.
 */
final readonly class LocalMidnight
{
    public static function of(\DateTimeImmutable $day, string $timezone): \DateTimeImmutable
    {
        $midnight = $day->format('Y-m-d').' 00:00:00';

        return new \DateTimeImmutable($midnight, new \DateTimeZone($timezone));
    }
}
