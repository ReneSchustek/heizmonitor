<?php

declare(strict_types=1);

namespace App\Tests\Unit\Guard;

/**
 * Durchsucht Vorlagen nach Simulationswerten ohne Kennzeichnung.
 *
 * Eine exakte Kostenersparnis wird nie behauptet. Eine geschätzte Stundenzahl ohne das
 * Wort daneben liest sich aber so, und sie wandert weiter, sobald jemand eine Zeile
 * herauskopiert. Am neuen Ort steht dann eine Zahl, die niemand gemessen hat, neben Zahlen,
 * die gemessen wurden.
 *
 * Die Regel fällt nicht mit einem Entschluss, sondern mit einer Zeile, die jemand
 * ergänzt, weil es in der Spalte eng wird.
 *
 * Gesucht wird jede Ausgabe, die eine geschätzte Größe zeigt: die Stundenangaben, die
 * Prozentzahl, die Spannweite und die Größenordnung des Betrags. In Sichtweite muss die
 * Kennzeichnung stehen. Der gemessene Maßstab aus der abgeschlossenen Periode gehört
 * ausdrücklich nicht dazu — er ist keine Schätzung.
 */
final class SimulationMarkingGuard
{
    /**
     * Wie viele Zeilen um die Ausgabe herum als „unmittelbar daneben" gelten.
     *
     * Großzügig, weil eine Spannweite über mehrere Zeilen umbricht — aber nicht so
     * großzügig, dass eine Kennzeichnung im nächsten Abschnitt noch zählt.
     */
    private const int NEARBY_LINES = 8;

    /** Der Übersetzungsschlüssel, der die Kennzeichnung trägt. */
    private const string MARKER = 'simulation.marker';

    /** Die Schlüssel, die eine geschätzte Zahl ausgeben. */
    private const string VALUE_KEYS = 'simulation\.(?:hours|percent|range|cost\.range)';

    /**
     * @return list<string> je Fundstelle eine Zeile „Zeile N: Grund — Ausschnitt"
     */
    public function findUnmarkedValues(string $template): array
    {
        $lines = explode("\n", $template);
        $findings = [];

        foreach ($this->outputs($template) as $offset => $snippet) {
            $line = substr_count(substr($template, 0, $offset), "\n") + 1;

            if ($this->markedNear($lines, $line)) {
                continue;
            }

            $findings[] = \sprintf('Zeile %d: Simulationswert ohne Kennzeichnung — %s', $line, trim($snippet));
        }

        return $findings;
    }

    /**
     * Die Ausgaben geschätzter Größen, samt ihrer Stelle im Text.
     *
     * @return array<int, string>
     */
    private function outputs(string $template): array
    {
        preg_match_all('/\{\{(.{0,600}?)\}\}/s', $template, $matches, \PREG_SET_ORDER | \PREG_OFFSET_CAPTURE);

        $found = [];

        foreach ($matches as $match) {
            if (1 === preg_match('/\''.self::VALUE_KEYS.'\'/', $match[1][0])) {
                $found[(int) $match[0][1]] = $match[0][0];
            }
        }

        return $found;
    }

    /**
     * @param list<string> $lines
     */
    private function markedNear(array $lines, int $line): bool
    {
        $from = max($line - self::NEARBY_LINES, 1);
        $until = min($line + self::NEARBY_LINES, \count($lines));

        for ($index = $from; $index <= $until; ++$index) {
            if (str_contains($lines[$index - 1], self::MARKER)) {
                return true;
            }
        }

        return false;
    }
}
