# Mitwirken

Danke für das Interesse. Dieses Dokument sagt, wie das Projekt gebaut ist, was von einem
Beitrag erwartet wird und woran ein Beitrag gemessen wird, damit niemand Arbeit
hineinsteckt, die am Ende an einer Formalie scheitert.

## Bevor Sie anfangen

**Bei einer Änderung, die mehr als eine Datei berührt: erst ein Issue.** Ein Vorschlag, der
in zwei Sätzen besprochen wurde, kostet niemanden einen Nachmittag. Kleine Korrekturen
(ein Tippfehler, ein falscher Anzeigetext, eine Ungenauigkeit in der Dokumentation) dürfen
direkt als Pull Request kommen.

**Eine Sicherheitslücke gehört nicht in ein Issue.** Der Weg dafür steht in
[SECURITY.md](SECURITY.md).

**Der Umgangston** steht im [Verhaltenskodex](CODE_OF_CONDUCT.md).

## Wie das Projekt gebaut ist

Klassischer Symfony-Aufbau, ohne zusätzliche Schichten:

```
Controller / Command / MessageHandler  →  Service  →  Repository  →  Entity
```

- `src/Controller/`: nimmt eine Anfrage entgegen, gibt eine Antwort zurück. Keine Fachlogik
- `src/Command/`: dieselbe Rolle für die Konsole
- `src/Service/`: hier steht, was die Anwendung tut
- `src/Repository/`: Abfragen auf die Datenbank
- `src/Entity/`: Doctrine-Entities; sie dürfen anämisch sein
- `src/Port/`: Schnittstellen zur Außenwelt
- `src/Integration/`: deren Umsetzungen, je Anbieter ein eigener Ordner
- `templates/`: Twig; `assets/`: Stimulus und CSS über AssetMapper
- `translations/`: jeder nutzersichtbare Text, deutsch und englisch

**Die eine Ausnahme sind die Fremdanbindungen.** Smart Home, Wetter, Abrechnungsdokumente
und Benachrichtigungswege liegen hinter Schnittstellen: `SmartHomeProviderInterface`,
`WeatherProviderInterface`, `BillingDocumentParserInterface`,
`NotificationProviderInterface`. **Kein Dienst außerhalb von `src/Integration/Fritz/` darf
FRITZ!-Begriffe kennen.** Wer eine zweite Anbindung ergänzt, ergänzt sie dort und ändert
sonst nichts.

## Umgebung einrichten

Gearbeitet wird gegen PHP 8.5 und PostgreSQL 17, dieselben Fassungen, gegen die die
Prüfstrecke läuft. Der mitgelieferte Docker-Stapel bringt beide mit; der Weg ohne Docker
steht in [docs/installation.md](docs/installation.md).

```bash
composer install
php bin/console doctrine:migrations:migrate --no-interaction

# Eigene Datenbank für die Testreihe
php bin/console doctrine:database:create --env=test
php bin/console doctrine:migrations:migrate --no-interaction --env=test
```

Zum Ausprobieren gibt es einen vollständigen Demo-Bestand mit zwei Jahren Messdaten:

```bash
php bin/console app:demo:install
php bin/console app:demo:remove    # entfernt ihn wieder; echte Daten bleiben unberührt
```

## Die Prüfstrecke

Drei Läufe, alle drei müssen sauber sein:

```bash
composer test        # PHPUnit: Unit, Integration, Functional
composer phpstan     # statische Analyse, Stufe 8
composer cs-check    # Stilprüfung im Trockenlauf
composer cs-fix      # Stil korrigieren
```

**Erwartet werden 0 Befunde, 0 Änderungen und eine grüne Testreihe.** Eine unterdrückte
Meldung gilt nicht als behoben: keine neue Zeile in einer Ausnahmeliste, kein
`@phpstan-ignore`, kein `@codingStandardsIgnore`. Wenn die Analyse recht hat, wird der Code
geändert; wenn sie unrecht hat, gehört die Begründung in den Pull Request.

Derselbe Lauf wiederholt sich bei jedem Push in der Prüfstrecke auf GitHub.

## Was von Tests erwartet wird

**Jede Änderung am Verhalten bringt ihren Test mit.** Nicht als Formalie: Die Anwendung
leitet aus Messreihen Zahlen ab, die jemand einer Abrechnung gegenüberstellt. Eine falsche
Zahl fällt niemandem auf, weil sie plausibel aussieht.

- `tests/Unit/`: Rechenwege, Wertobjekte, Aufzählungstypen. Keine Datenbank
- `tests/Integration/`: Dienste gegen die Datenbank, Auswerter gegen Beispieldokumente
- `tests/Functional/`: der Weg durch die Oberfläche, Anmeldung eingeschlossen

Zwei Dinge, über die neue Tests regelmäßig stolpern:

- **Zeit wird nicht dem Zufall überlassen.** Wer mit „jetzt" rechnet, nimmt
  `Symfony\Component\Clock`, nicht `new DateTimeImmutable()`. Ein Test, der am
  Monatsersten anders ausgeht, ist kein Test
- **Jede schreibende Route wird gedrückt.** Es gibt eine Prüfung, die zählt, welche Routen
  die Testreihe tatsächlich ausgelöst hat. Eine neue Route ohne eigenen Test lässt sie
  fehlschlagen, auch dann, wenn alles andere grün ist

Keine echten Daten in Testdateien: keine echte Abrechnung, keine echte Gerätekennung, keine
echte Anschrift. Beispieldokumente werden nachgebaut.

## Sprache und Anzeigetexte

**Code ist englisch, Prosa ist deutsch.** Klassen, Methoden, Eigenschaften, Fälle eines
Aufzählungstyps und Namen von Testmethoden sind englisch. Kommentare, Dokumentation und
Commit-Nachrichten sind deutsch, mit richtigen Umlauten; `ae`, `oe`, `ue` und `ss` als
Ersatz gelten als Fehler.

**Kein nutzersichtbarer Text steht fest im Code oder in einer Vorlage.** Jeder Text bekommt
einen Schlüssel in `translations/` und wird in **beiden** Sprachen gepflegt. Eine Prüfung
vergleicht die Kataloge gegeneinander und meldet fehlende ebenso wie überzählige
Schlüssel: Ein Text, der nur auf Deutsch existiert, lässt sie fehlschlagen.

Dasselbe gilt für Farben und Abstände: Sie kommen aus den Gestaltungsmerkmalen, nicht aus
einem festen Wert in einer Vorlage. Auch das wird geprüft.

Kommentare erklären das **Warum**, ein bis zwei Zeilen. Was der Code tut, steht im Code.

## Fachliche Leitplanken

Diese Punkte sind nicht verhandelbar; ein Beitrag, der sie verletzt, wird abgelehnt, so gut
er sonst sein mag:

- **Keine erfundenen Messwerte.** Angezeigt wird nur, was das Gerät geliefert hat. Eine
  Lücke bleibt eine Lücke
- **Vor jedem Steuerbefehl wird die Fähigkeit des Geräts geprüft.** Nicht jedes Gerät kann
  alles
- **Heizaktivität ist nicht Verbrauch.** Die gemessene Aktivität und die Verbrauchseinheiten
  der Abrechnung werden gegenübergestellt — nie gleichgesetzt und nie ineinander umgerechnet
- **Rohdaten werden nicht überschrieben und nicht gelöscht**, solange die Aufbewahrungsfrist
  läuft
- **Kein importierter Wert ohne Herkunft:** Datei, Seite, Originalwert, Stand der Korrektur
- **Eine Hochrechnung ist als solche gekennzeichnet**, in der Oberfläche und in jedem
  Export
- **Ein Teilfehler wird als Teilfehler gemeldet.** „4 erfolgreich, 1 fehlgeschlagen", nie
  eine pauschale Erfolgsmeldung

## Zweige und Commits

Es gibt genau einen dauerhaften Zweig: `main`. Alles andere entsteht daneben und
verschwindet wieder.

```bash
git switch -c feature/kurzer-name main
# arbeiten, Zwischen-Commits sind erwünscht
git switch main
git merge --no-ff feature/kurzer-name
```

**Commit-Nachrichten sind deutsch und beschreiben die Änderung sachlich:** eine Zeile,
Gegenwart, kein abschließender Punkt. Wenn eine Begründung nötig ist, steht sie nach einer
Leerzeile darunter.

```
Gut:      Leere Ergebnisse bei ungültigem Datum abfangen
Schlecht: fix
Schlecht: WIP
```

Kein Werkzeug erscheint als Autor oder Mitautor.

## Der Pull Request

- Ein Pull Request, ein Thema. Zwei unabhängige Änderungen sind zwei Pull Requests
- Die Vorlage ausfüllen; sie fragt nur nach dem, was für die Durchsicht gebraucht wird
- Die Prüfstrecke muss grün sein. Ein roter Lauf wird nicht durchgesehen
- Bei einer Änderung an der Oberfläche: ein Bildschirmfoto, hell und dunkel
- Bei einer Änderung am Datenmodell: die Wanderung liegt bei, und sie ist umkehrbar oder
  sagt selbst, warum nicht
- Wirkt sich die Änderung für den Nutzer aus, kommt eine Zeile in die
  [Änderungsliste](CHANGELOG.md) unter *Unveröffentlicht*

Beiträge werden unter der [MIT-Lizenz](LICENSE) veröffentlicht. Wer einen Pull Request
öffnet, stimmt dem zu.

## Wenn etwas unklar ist

Fragen gehören in ein Issue, auch die, von denen jemand denkt, sie seien zu klein dafür.
Der Weg abseits von GitHub führt über [ruhrcoder.de](https://ruhrcoder.de).

## Geschwindigkeit messen

`composer bench` misst die teuersten Wege gegen einen Bestand von einem Jahr aus einem festen Startwert: die Startseite, die nächtliche Verdichtung und die Ableitung der Heizintervalle. Der Lauf gehört nicht zur Testreihe; er legt den Bestand in der Testdatenbank an und entfernt ihn danach.
