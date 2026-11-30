<?php

declare(strict_types=1);

namespace App\Service\Demo;

/**
 * Lüften und Lücken — die beiden Unregelmäßigkeiten des Demo-Bestands.
 *
 * Ein Bestand ohne Störung prüft nichts. Wer nur glatte Reihen erzeugt, sieht nie, wie
 * die Anwendung mit einem offenen Fenster umgeht oder mit einem Gerät, das drei Tage lang
 * nichts gemeldet hat. Beides kommt vor, und beides muss sichtbar sein — als offenes
 * Fenster und als Lücke, nicht als geratener Wert.
 *
 * Beides hängt am Datum, nicht an einer Zufallsquelle. Dieselbe Anfrage ergibt dieselbe
 * Antwort, ganz gleich, in welcher Reihenfolge gefragt wird.
 */
final readonly class DemoAiring
{
    /** Gelüftet wird morgens, nach dem Aufstehen. */
    private const int AIRING_HOUR = 7;

    /** So lange steht das Fenster offen. */
    private const int AIRING_MINUTES = 30;

    /**
     * Im Schnitt an jedem dritten Tag wird gelüftet. Welche Tage es sind, entscheidet der
     * Rest der Teilung.
     */
    private const int AIRING_EVERY = 3;

    /** Der Tag im Monat, an dem das eine Gerät nichts meldet. */
    private const int MISSING_DAY = 12;

    /** So viele Tage dauert die Lücke. */
    private const int MISSING_DAYS = 3;

    /**
     * Ob in diesem Augenblick das Fenster offen steht.
     */
    public function isOpen(\DateTimeImmutable $moment, int $seed): bool
    {
        if (0 !== crc32($seed.':airing:'.$moment->format('Y-m-d')) % self::AIRING_EVERY) {
            return false;
        }

        $minutes = (int) $moment->format('G') * 60 + (int) $moment->format('i');
        $start = self::AIRING_HOUR * 60;

        return $minutes >= $start && $minutes < $start + self::AIRING_MINUTES;
    }

    /**
     * Ob das Gerät mit der Lücke an diesem Tag schweigt.
     */
    public function isMissing(\DateTimeImmutable $moment): bool
    {
        $day = (int) $moment->format('j');

        return $day >= self::MISSING_DAY && $day < self::MISSING_DAY + self::MISSING_DAYS;
    }
}
