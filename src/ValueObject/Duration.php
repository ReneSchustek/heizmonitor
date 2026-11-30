<?php

declare(strict_types=1);

namespace App\ValueObject;

/**
 * Eine Dauer als Zahl von Sekunden.
 *
 * `\DateInterval` kennt seine eigene Länge nicht: Er führt Jahre, Monate und Tage getrennt,
 * weil ein Monat je nach Monat verschieden lang ist. Wer rechnen will, legt ihn deshalb auf
 * einen festen Zeitpunkt — hier den Beginn der Unix-Zeit, der in UTC liegt und keine
 * Zeitumstellung kennt.
 *
 * Für die Takte der Anwendung — Minuten bis Stunden — ist das Ergebnis eindeutig.
 */
final readonly class Duration
{
    public static function seconds(\DateInterval $interval): int
    {
        // Die Zeitzone steht ausdrücklich dabei, obwohl `@0` sie ohnehin auf UTC festlegt:
        // Wer die Zeile liest, soll nicht nachschlagen müssen.
        return (new \DateTimeImmutable('@0', new \DateTimeZone('UTC')))->add($interval)->getTimestamp();
    }
}
