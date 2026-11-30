<?php

declare(strict_types=1);

namespace App\Service;

use App\Entity\MeterDevice;
use App\Entity\Room;
use App\ValueObject\RoomSuggestion;

/**
 * Welcher Raum zu der Bezeichnung eines Erfassungsgeräts passen könnte.
 *
 * Vorgeschlagen, nie zugeordnet. Selbst ein Treffer, der nach dem Zusammenziehen der
 * Namen genau übereinstimmt, wird nicht gesetzt: Zwei Bäder heißen beide „Bad", und die
 * falsche Zuordnung fiele erst auf, wenn eine Auswertung sie schon benutzt hat. Der
 * Vorschlag steht in der Maske, das Setzen ist ein Klick.
 *
 * Verglichen werden zusammengezogene Namen. Klein geschrieben, Umlaute aufgelöst,
 * Bindestriche und Leerzeichen entfernt, das Wort „zimmer" abgeschnitten — damit
 * „Wohnzimmer", „wohn-zimmer" und „Wohn" zusammenfinden. Das Auflösen der Umlaute ist hier
 * ein Vergleichsschritt und keine Schreibweise: Herausgegeben wird immer der Name, wie er
 * im Raum steht.
 *
 * Die Klasse kennt keine Datenbank. Sie bekommt die Räume und gibt Vorschläge zurück.
 */
final readonly class RoomSuggestions
{
    /** Darunter ist die Ähnlichkeit Zufall und der Vorschlag ein Ärgernis. */
    private const int THRESHOLD = 60;

    /**
     * Die passenden Räume zu einem Gerät, der beste zuerst.
     *
     * @param list<Room> $rooms
     *
     * @return list<RoomSuggestion>
     */
    public function forDevice(MeterDevice $device, array $rooms): array
    {
        return $this->forLabel($device->getLabel(), $rooms);
    }

    /**
     * Die passenden Räume zu einer Bezeichnung, der beste zuerst.
     *
     * @param list<Room> $rooms
     *
     * @return list<RoomSuggestion>
     */
    public function forLabel(?string $label, array $rooms): array
    {
        $needle = $this->normalise($label ?? '');

        if ('' === $needle) {
            return [];
        }

        $suggestions = [];

        foreach ($rooms as $room) {
            $candidate = $this->normalise($room->getName());

            if ('' === $candidate) {
                continue;
            }

            $score = $this->similarity($needle, $candidate);

            if ($score >= self::THRESHOLD) {
                $suggestions[] = new RoomSuggestion($room, $score, $needle === $candidate);
            }
        }

        usort($suggestions, static fn (RoomSuggestion $left, RoomSuggestion $right): int => [$right->score, $left->room->getName()] <=> [$left->score, $right->room->getName()]);

        return $suggestions;
    }

    /**
     * Wie ähnlich sich zwei zusammengezogene Namen sind, von 0 bis 100.
     *
     * Steckt der eine ganz im anderen, gilt das als sehr ähnlich: „bad" in „badoben" ist
     * ein guter Hinweis, den ein reiner Zeichenvergleich verschenkte.
     */
    private function similarity(string $left, string $right): int
    {
        if ($left === $right) {
            return 100;
        }

        // Unter 100, damit ein genauer Treffer in der Reihenfolge immer vor einem
        // enthaltenen steht.
        if (str_contains($left, $right) || str_contains($right, $left)) {
            return 90;
        }

        similar_text($left, $right, $percent);

        return (int) round($percent);
    }

    /**
     * Der Name auf seinen Kern gebracht — nur für den Vergleich.
     */
    private function normalise(string $name): string
    {
        $folded = strtr(mb_strtolower(trim($name)), [
            'ä' => 'ae',
            'ö' => 'oe',
            'ü' => 'ue',
            'ß' => 'ss',
        ]);

        $letters = preg_replace('/[^a-z0-9]/u', '', $folded) ?? '';

        // „Wohnzimmer" und „Wohn" meinen dasselbe; die Endung trägt nichts zur
        // Unterscheidung bei. Ein Name, der nur daraus besteht, behält sie.
        $core = preg_replace('/zimmer$/', '', $letters) ?? $letters;

        return '' === $core ? $letters : $core;
    }
}
