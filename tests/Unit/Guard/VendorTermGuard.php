<?php

declare(strict_types=1);

namespace App\Tests\Unit\Guard;

/**
 * Durchsucht Quelltext nach Begriffen, die nur bei einem Hersteller vorkommen.
 *
 * Die Architektur hält die Anbindungen hinter Schnittstellen, damit ein zweites System
 * dazukommen kann, ohne die halbe Anwendung anzufassen. Diese Trennung fällt nicht mit
 * einem Entschluss, sondern mit einer Variablen, die jemand `$ain` nennt, weil es gerade
 * kürzer war. Danach steht der Begriff in einem Dienst, ein Jahr später in fünf, und die
 * Trennung gibt es nur noch auf dem Papier.
 *
 * Gesucht wird mit Wortgrenzen: Ein Herstellerbegriff, der zufällig in einem längeren Wort
 * steckt, ist keiner.
 */
final class VendorTermGuard
{
    /**
     * Begriffe, die ausschließlich in eine Anbindung gehören, und ob sie Wortgrenzen
     * brauchen. Die Liste wächst mit jedem angebundenen System.
     *
     * Die Unterscheidung ist nötig. Ein eigenwilliger Begriff wie `fritz` steckt auch
     * mitten in `FritzClient` und soll dort gefunden werden. Ein kurzer wie `ain` steckt
     * auch in `domain` — ohne Wortgrenzen meldete der Prüfer Fehlalarme, und nach dem
     * dritten schaltet ihn jemand ab.
     *
     * @var array<string, bool>
     */
    private const array VENDOR_TERMS = [
        'fritz' => false,
        'ain' => true,
        'switchcmd' => false,
        'hkr' => false,
        'techem' => false,
        'dew21' => false,
    ];

    /**
     * @return list<string> je Fundstelle eine Zeile „Zeile N: Begriff — Ausschnitt"
     */
    public function findVendorTerms(string $code): array
    {
        $findings = [];

        foreach (self::VENDOR_TERMS as $term => $needsBoundaries) {
            $pattern = $needsBoundaries
                ? '/\b'.preg_quote($term, '/').'\b/i'
                : '/'.preg_quote($term, '/').'/i';

            preg_match_all($pattern, $code, $matches, \PREG_OFFSET_CAPTURE);

            foreach ($matches[0] as [$hit, $offset]) {
                $line = substr_count(substr($code, 0, $offset), "\n") + 1;
                $findings[] = \sprintf('Zeile %d: %s — %s', $line, $term, trim($this->lineAt($code, $offset)));
            }
        }

        return $findings;
    }

    private function lineAt(string $code, int $offset): string
    {
        $start = strrpos(substr($code, 0, $offset), "\n");
        $start = false === $start ? 0 : $start + 1;
        $end = strpos($code, "\n", $offset);

        return false === $end ? substr($code, $start) : substr($code, $start, $end - $start);
    }
}
