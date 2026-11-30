<?php

declare(strict_types=1);

namespace App\ValueObject;

/**
 * Ein Zeitstempel, wie ihn die Datenbank liefert.
 *
 * Ohne ausdrückliche Zeitzone läse PHP die des Servers. Eine Spalte vom Typ
 * `timestamptz` kommt als Zeichenkette zurück, und ob sie ihren Versatz mitbringt, hängt
 * am Treiber. Fehlt er, wäre die Zeitzone des Betriebssystems die stillschweigende
 * Annahme — und der Wert um den Versatz verschoben. Gespeichert wird in UTC, also wird
 * auch in UTC gelesen.
 *
 * Die Umrechnung in die Zeitzone des Objekts geschieht danach und dort, wo sie hingehört.
 */
final readonly class DatabaseMoment
{
    /**
     * @param mixed $value was die Abfrage geliefert hat; alles außer einer Zeichenkette
     *                     heißt „kein Wert"
     */
    public static function orNull(mixed $value): ?\DateTimeImmutable
    {
        return \is_string($value) ? new \DateTimeImmutable($value, new \DateTimeZone('UTC')) : null;
    }
}
