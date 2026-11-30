<?php

declare(strict_types=1);

namespace App\Tests\Unit\Guard;

/**
 * Durchsucht Quelltext und Vorlagen nach der einen Rechnung, die es hier nicht geben darf:
 * Heizaktivität, umgerechnet in Verbrauchseinheiten.
 *
 * Das Leitbeispiel ist eine Abrechnung, deren Verbrauchseinheiten sich verdoppelt
 * haben. Es liegt nahe, aus den eigenen Messwerten einen Vergleichswert in Einheiten zu
 * rechnen und beide Zahlen nebeneinanderzustellen. Das Ergebnis sähe aus wie eine Messung,
 * wäre aber eine Schätzung mit unbekanntem Fehler und stünde ausgerechnet in dem Papier,
 * das zum Abrechner geht.
 *
 * Die Regel fällt nicht mit einem Entschluss, sondern mit einer Zeile, die jemand „nur für
 * die Anzeige" einbaut.
 *
 * Gesucht wird dort, wo das Ergebnis ein Verbrauch ist — und nur dort. Eine Rechnung mit
 * Sekunden ist für sich genommen harmlos; die halbe Anwendung rechnet mit Zeit. Verboten
 * ist, dass daraus eine Verbrauchsgröße wird:
 *
 * 1. Eine `Quantity` entsteht aus einem Ausdruck über die Heizaktivität. `Quantity` ist der
 *    Typ des Verbrauchs; ihn aus einer Heizdauer zu bauen ist die Umrechnung selbst.
 * 2. Ein nach Verbrauch benanntes Ziel bekommt eine verrechnete Heizaktivität zugewiesen.
 * 3. In einer Vorlage läuft ein Ausdruck über die Heizaktivität durch den Mengenfilter.
 */
final class ConversionGuard
{
    /**
     * Begriffe, die für die eigene Messung stehen.
     *
     * `hours` und `seconds` gehören dazu, weil aus der Heizdauer eine Umrechnung am
     * ehesten entstünde.
     */
    private const string ACTIVITY = 'heating|activity|heizaktivit|heizdauer|valve|ventil|hours|seconds';

    /** Begriffe, die für den abgerechneten Verbrauch stehen. */
    private const string CONSUMPTION = 'consumption|verbrauch|units|einheiten';

    /**
     * @return list<string> je Fundstelle eine Zeile „Zeile N: Grund — Ausschnitt"
     */
    public function findConversions(string $code): array
    {
        return [
            // Eine Menge, gebaut aus einem Ausdruck über die Heizaktivität.
            ...$this->collect(
                $code,
                '/(?:Quantity::of|new\s+Quantity)\s*\(([^;]{0,300})/i',
                'Menge aus Heizaktivität gebaut',
            ),
            // Ein nach Verbrauch benanntes Ziel, das eine verrechnete Heizaktivität bekommt.
            // Die Zuweisung allein genügt nicht: `$consumption = $reading->getConsumption()`
            // liest den abgerechneten Wert, statt ihn zu rechnen. Erst `*` oder `/` machen
            // daraus eine Umrechnung.
            ...$this->collect(
                $code,
                '/\$\w*(?:'.self::CONSUMPTION.')\w*\s*=\s*([^;]{0,300})/i',
                'Verbrauch aus verrechneter Heizaktivität',
                true,
            ),
            // In einer Vorlage: ein Ausdruck über die Heizaktivität durch den Mengenfilter.
            ...$this->collect(
                $code,
                '/\{\{([^}]{0,200}?\|\s*quantity[^}]{0,40})\}\}/i',
                'Heizaktivität als Menge dargestellt',
            ),
        ];
    }

    /**
     * @return list<string>
     */
    private function collect(string $code, string $pattern, string $reason, bool $needsOperator = false): array
    {
        preg_match_all($pattern, $code, $matches, \PREG_SET_ORDER | \PREG_OFFSET_CAPTURE);

        $findings = [];

        foreach ($matches as $match) {
            $expression = $match[1][0];

            if (1 !== preg_match('/\b\w*(?:'.self::ACTIVITY.')\w*\b/i', $expression)) {
                continue;
            }

            if ($needsOperator && 1 !== preg_match('#[*/]#', $expression)) {
                continue;
            }

            $line = substr_count(substr($code, 0, (int) $match[0][1]), "\n") + 1;
            $findings[] = \sprintf('Zeile %d: %s — %s', $line, $reason, trim($match[0][0]));
        }

        return $findings;
    }
}
