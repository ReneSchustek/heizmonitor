# Sicherheit

Der Heizmonitor steht zwischen einem privaten Heimnetz und dem offenen Netz. Er hält
Messreihen einer Wohnung, Heizkostenabrechnungen mit Namen und Anschrift und die
Zugangsdaten zur FRITZ!Box. Eine Lücke darin ist keine Kleinigkeit: Sie legt offen, wann
jemand zu Hause ist.

Wer eine findet, soll sie melden können, ohne sie vorher öffentlich zu machen.

## Gepflegte Fassungen

| Fassung | Gepflegt |
|---------|----------|
| 0.1.x   | ja       |
| älter   | nein     |

Das Projekt ist eine Vorabfassung. Gepflegt wird immer nur die jüngste veröffentlichte
Fassung; eine Rückportierung in ältere gibt es nicht. Wer eine Meldung abgibt, sollte
deshalb zuerst prüfen, ob die jüngste Fassung den Fehler noch zeigt.

## Eine Lücke melden

**Nicht über ein öffentliches Issue.** Ein Issue ist von der ersten Sekunde an lesbar, und
zwar auch für den, der die Lücke ausnutzen möchte.

Zwei Wege stehen offen:

1. **Über GitHub, vertraulich:** auf der Seite *Security* dieses Repositorys der Punkt
   *Report a vulnerability*. Die Meldung ist nur für die Betreuung des Projekts sichtbar,
   und die Antwort läuft am selben Ort weiter.
2. **Über [ruhrcoder.de](https://ruhrcoder.de)**, wenn kein GitHub-Konto vorhanden ist
   oder der Weg über GitHub nicht in Frage kommt.

Hilfreich ist alles, was das Nachstellen abkürzt: die betroffene Fassung, die Art des
Betriebs (Docker-Stapel oder eigene Installation), die Schritte bis zur Wirkung und,
falls vorhanden, ein Auszug aus dem Protokoll. Ein Nachweis, dass es geht, ist willkommen,
aber keine Bedingung. Eine begründete Vermutung ist besser als keine Meldung.

**Keine echten Daten mitschicken.** Eine Abrechnung, ein Datenbankabzug oder eine
Sicherungsdatei gehört nicht in eine Fehlermeldung; sie enthält genau das, was geschützt
werden soll. Ein anonymisierter Auszug reicht.

## Was zugesagt wird

| Schritt | Frist |
|---------|-------|
| Eingang bestätigt | drei Werktage |
| Erste Einschätzung: nachvollzogen oder nicht, Schweregrad | zehn Werktage |
| Behebung in einer Fassung | nach Schweregrad, im Austausch mit dem Melder |

Das Projekt wird in der Freizeit gepflegt. Diese Fristen sind ehrlich gemeint und nicht
großzügig gerechnet; wenn eine nicht zu halten ist, wird das gesagt, statt es auszusitzen.

Wer eine Lücke gemeldet hat, wird in der Änderungsliste genannt, es sei denn, er möchte
das ausdrücklich nicht.

## Was in den Bereich fällt

- Umgehung der Anmeldung, des zweiten Faktors oder der Rollen
- Zugriff auf Daten eines anderen Kontos
- Einschleusen von Befehlen in Datenbank, Vorlagen oder Konsole
- Angriffe über hochgeladene Abrechnungsdokumente
- Offenlegung von Geheimnissen: Zugangsdaten der Verbindungen, Zugriffstoken der
  Schnittstelle, Inhalte von Sicherungen
- Steuerbefehle an Geräte ohne die nötige Berechtigung
- Fehlende oder falsch gesetzte Schutzkopfzeilen, soweit sie eine der obigen Wirkungen
  ermöglichen

## Was nicht in den Bereich fällt

- Fehler in der FRITZ!Box, im Betriebssystem, in Docker oder in einem vorgelagerten
  Reverse Proxy. Diese gehören zum jeweiligen Hersteller
- Eine Installation, die entgegen der Anleitung ohne TLS oder ohne Reverse Proxy betrieben
  wird
- Ergebnisse von Werkzeugen ohne nachgewiesene Wirkung — eine Bewertung „Note C" ist kein
  Befund
- Denial of Service durch schiere Last
- Meldungen, die allein aus der Fassungsnummer eines Pakets abgeleitet sind, ohne dass der
  betroffene Pfad in dieser Anwendung erreichbar ist

## Was die Anwendung selbst tut

Damit eine Meldung nicht in einer bereits bekannten Grenze endet, hier der Stand der
eingebauten Vorkehrungen:

- **Anmeldung** mit zweitem Faktor (Einmalkennzahl oder Nachricht), Passkey, Ersatzcodes
  und einer Bremse gegen wiederholtes Probieren
- **Rollen** trennen Lesen und Verwalten, Zugriffstoken zusätzlich Lesen und Steuern; jeder
  schreibende Aufruf prüft sie
- **Geheimnisse** der Verbindungen liegen verschlüsselt in der Datenbank, nicht im
  Quelltext; der Schlüssel steht in der Umgebung
- **Sicherungen** werden verschlüsselt, sobald ein öffentlicher Schlüssel hinterlegt ist;
  dessen geheimer Teil gehört auf einen anderen Rechner. Ohne Schlüssel liegen sie
  unverschlüsselt außerhalb des Webverzeichnisses
- **Abrechnungsdokumente** werden nach Inhalt geprüft, nicht nach Endung, und mit Grenzen
  für Größe und Seitenzahl eingelesen
- **Nach außen** spricht ausschließlich ein Reverse Proxy; der Stapel bindet auf
  `127.0.0.1`
- Die Anwendung ruft **keinen fremden Dienst** auf, den sie nicht braucht. Welche Daten wo
  liegen und was das Haus verlässt, steht in [Datenschutz](docs/datenschutz.md)

## Nach der Behebung

Eine behobene Lücke steht in der Änderungsliste unter *Sicherheit*, mit Wirkung und
betroffener Fassung, ohne Anleitung zum Nachbauen. Wer eine Fassung betreibt, die davor
liegt, erfährt damit, ob er handeln muss.
