<?php

declare(strict_types=1);

namespace App\Attribute;

/**
 * Kennzeichnet eine Entität als eintragspflichtig für das Änderungsprotokoll.
 *
 * Die Kennzeichnung steht an der Entität und nicht in einer Liste im Protokolldienst: Wer
 * eine neue Entität anlegt, entscheidet an Ort und Stelle, ob ihre Änderungen
 * nachvollziehbar sein müssen — und sieht die Entscheidung beim nächsten Lesen wieder.
 *
 * Messwerte tragen sie nicht. Sie ändern sich nie, und ein Protokoll über Millionen
 * unveränderter Zeilen sagt nichts aus.
 */
#[\Attribute(\Attribute::TARGET_CLASS)]
final readonly class Auditable
{
    /**
     * @param string       $subjectType die Objektart im Protokoll, kurz und stabil
     * @param list<string> $hidden      Felder, deren Änderung festgehalten wird, deren Werte
     *                                  aber nicht — Kennwörter, Geheimnisse, Schlüssel
     * @param list<string> $ignored     Felder, die gar nicht auftauchen. Gedacht für Werte,
     *                                  die der Betrieb selbst fortschreibt — ein Zeitpunkt
     *                                  der letzten Anmeldung ist keine Änderung, die jemand
     *                                  zu verantworten hätte, und ein Eintrag je Anmeldung
     *                                  ersäufte die Einträge, auf die es ankommt
     */
    public function __construct(
        public string $subjectType,
        public array $hidden = [],
        public array $ignored = [],
    ) {
    }
}
