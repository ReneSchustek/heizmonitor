## Was ändert sich?

<!-- Ein bis drei Sätze: die Wirkung für den Nutzer, nicht die Mechanik. -->

## Warum?

<!-- Der Anlass. Wenn es ein Issue gibt: "Behebt #123". -->

## Wie geprüft?

<!--
Was tatsächlich gelaufen ist — und, bei einer Änderung am Verhalten, welcher Test
vorher fehlgeschlagen wäre.
-->

## Vor dem Absenden

- [ ] `composer test`, `composer phpstan` und `composer cs-check` laufen sauber durch —
      ohne neue Ausnahme in einer Unterdrückungsliste
- [ ] Jede Verhaltensänderung bringt ihren Test mit
- [ ] Jeder nutzersichtbare Text steht als Schlüssel in `translations/`, deutsch **und**
      englisch
- [ ] Keine echten Daten im Code, in Tests oder in Beispieldokumenten — keine Anschrift,
      keine Gerätekennung, keine echte Abrechnung
- [ ] Bei einer Änderung am Datenmodell liegt die Wanderung bei
- [ ] Bei einer Änderung an der Oberfläche: Bildschirmfoto hell und dunkel, unten angehängt
- [ ] Wirkt sich die Änderung für den Nutzer aus: eine Zeile in `CHANGELOG.md` unter
      *Unveröffentlicht*

Die fachlichen Leitplanken stehen in [CONTRIBUTING.md](../CONTRIBUTING.md). Zwei davon
werden erfahrungsgemäß übersehen: Heizaktivität wird **nicht** in Verbrauch umgerechnet,
und angezeigt wird nur, was ein Gerät tatsächlich geliefert hat.

## Bildschirmfotos

<!-- Nur bei Änderungen an der Oberfläche. Sonst diesen Abschnitt löschen. -->
