<?php

declare(strict_types=1);

namespace App\Tests\Unit\Guard;

/**
 * Durchsucht Vorlagen nach Prognosewerten ohne Kennzeichnung.
 *
 * Jede Prognose ist klar gekennzeichnet, und zwar an jeder einzelnen Zahl statt einmal in
 * der Fußzeile. Eine Fußzeile reist nicht mit, wenn jemand eine Zeile aus einer Tabelle in
 * ein Schreiben an den Abrechner kopiert; dort steht dann eine Zahl, die niemand gemessen
 * hat, und sie sieht aus wie eine Ablesung.
 *
 * Die Regel erodiert mit einer Zeile. Wer eine Spalte ergänzt oder eine Kachel umbaut,
 * lässt das Abzeichen weg, weil es eng wird — und niemand merkt es, weil die Zahl ja stimmt.
 *
 * Gesucht wird jede Ausgabe, die aus einer Hochrechnung stammt: ein Wert aus `forecast`
 * oder aus `costs` einer Prognose, durch den Mengen- oder Betragsfilter, oder die
 * Spannweite selbst. In Sichtweite muss die Kennzeichnung stehen.
 */
final class ForecastMarkingGuard
{
    /**
     * Wie viele Zeilen um die Ausgabe herum als „unmittelbar daneben" gelten.
     *
     * Großzügig, weil eine Spannweite über mehrere Zeilen umbricht — aber nicht so
     * großzügig, dass eine Kennzeichnung im nächsten Abschnitt noch zählt.
     */
    private const int NEARBY_LINES = 8;

    /** Der Übersetzungsschlüssel, der die Kennzeichnung trägt. */
    private const string MARKER = 'forecast.marker';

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

            $findings[] = \sprintf('Zeile %d: Prognosewert ohne Kennzeichnung — %s', $line, trim($snippet));
        }

        return $findings;
    }

    /**
     * Die Ausgaben, die aus einer Hochrechnung stammen, samt ihrer Stelle im Text.
     *
     * @return array<int, string>
     */
    private function outputs(string $template): array
    {
        preg_match_all('/\{\{(.{0,500}?)\}\}/s', $template, $matches, \PREG_SET_ORDER | \PREG_OFFSET_CAPTURE);

        $found = [];

        foreach ($matches as $match) {
            $expression = $match[1][0];

            if ($this->showsAValue($expression) && $this->isForecast($expression)) {
                $found[(int) $match[0][1]] = $match[0][0];
            }
        }

        return $found;
    }

    /**
     * Ob dieser Ausdruck eine Menge oder einen Betrag ausgibt.
     */
    private function showsAValue(string $expression): bool
    {
        return 1 === preg_match("/\|\s*(?:quantity|money)\b|'forecast\.range'/i", $expression);
    }

    /**
     * Ob dieser Ausdruck einen hochgerechneten Wert ausgibt.
     *
     * `costs` allein genügt nicht: Die Abrechnungsseiten zeigen echte Kosten. Erst zusammen
     * mit einer Prognose wird daraus ein Prognosewert.
     */
    private function isForecast(string $expression): bool
    {
        return 1 === preg_match('/\bforecast\b/i', $expression)
            || 1 === preg_match('/\b(?:range|overview|review|score)\b[\w.]*\.(?:costs|value|lowest|highest)\b/i', $expression);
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
