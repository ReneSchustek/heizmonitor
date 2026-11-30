<?php

declare(strict_types=1);

namespace App\Tests\Unit\Guard;

/**
 * Vergleicht Übersetzungskataloge und findet Schlüssel, die eine Vorlage benutzt, ohne
 * dass sie irgendwo stehen.
 *
 * Eine fehlende Übersetzung meldet sich nicht. Symfony gibt den Schlüssel aus, wenn er
 * fehlt — auf der Seite steht dann `billing.cost.title` statt „Erfasste Kosten", und das
 * fällt erst auf, wenn jemand die Seite in der betroffenen Sprache öffnet. In einer
 * Anwendung mit zwei Sprachen ist das die halbe Oberfläche.
 *
 * Geprüft wird gegen den deutschen Katalog, nicht gegen eine Liste: Der deutsche ist
 * der gepflegte, jeder neue Schlüssel entsteht dort. Was dort steht und anderswo fehlt, ist
 * eine Lücke; was anderswo steht und dort fehlt, ist ein Überbleibsel.
 */
final class TranslationGuard
{
    /**
     * Die Schlüssel eines geparsten Katalogs, punktgetrennt und flach.
     *
     * Ein Schlüssel darf selbst Punkte enthalten (`setting.polling.interval:`) — Symfony
     * löst beides gleich auf, und das Zusammensetzen hier tut es auch.
     *
     * @param array<string, mixed> $catalogue
     *
     * @return list<string>
     */
    public function keysOf(array $catalogue, string $prefix = ''): array
    {
        $keys = [];

        foreach ($catalogue as $key => $value) {
            $path = '' === $prefix ? (string) $key : $prefix.'.'.$key;

            if (\is_array($value)) {
                $keys = [...$keys, ...$this->keysOf($value, $path)];

                continue;
            }

            $keys[] = $path;
        }

        return $keys;
    }

    /**
     * Was im ersten Katalog steht und im zweiten fehlt.
     *
     * @param list<string> $reference
     * @param list<string> $other
     *
     * @return list<string>
     */
    public function missingIn(array $reference, array $other): array
    {
        return array_values(array_diff($reference, $other));
    }

    /**
     * Die Übersetzungsschlüssel, die eine Vorlage wörtlich benutzt.
     *
     * Nur wörtliche. Ein zusammengesetzter Schlüssel wie `('setting.group.' ~ name)`
     * steht erst zur Laufzeit fest; ihn hier zu raten hieße, die halbe Vorlagensprache
     * nachzubauen. Solche Stellen deckt der Aufruf der Seite ab, nicht dieser Prüfer.
     *
     * @return list<string>
     */
    public function keysUsedIn(string $template): array
    {
        $keys = [];

        // 'key.of.a.text'|trans, auch mit Parametern dahinter.
        if (preg_match_all('/([\'"])([a-z][a-z0-9_]*(?:\.[a-z0-9_]+)+)\1\s*\|\s*trans\b/i', $template, $treffer)) {
            $keys = [...$keys, ...$treffer[2]];
        }

        // trans('key.of.a.text') als Funktionsaufruf.
        if (preg_match_all('/\btrans\(\s*([\'"])([a-z][a-z0-9_]*(?:\.[a-z0-9_]+)+)\1/i', $template, $treffer)) {
            $keys = [...$keys, ...$treffer[2]];
        }

        return array_values(array_unique($keys));
    }
}
