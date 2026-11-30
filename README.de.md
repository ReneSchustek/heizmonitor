# Heizmonitor

Selbst betriebene Webanwendung für Heizkörperthermostate: Sie zeichnet dauerhaft auf, was in
den Räumen geschieht, steuert die Geräte und stellt dem gemessenen Heizverhalten die
Heizkostenabrechnung gegenüber.

**[English version](README.md)**

![Übersicht mit Raumtemperaturen, Sollwerten und Kennzahlen](docs/bilder/overview-light.jpg)

## Wozu

Die Oberfläche einer FRITZ!Box zeigt, wie warm es gerade ist. Sie zeigt nicht, wie warm es im
Januar war, wie lange die Heizung im Bad tatsächlich lief und ob der Verbrauch auf der
Jahresabrechnung zu dem passt, was gemessen wurde. Der Heizmonitor schließt diese Lücke:

1. **Beobachten:** Messwerte zyklisch abholen und dauerhaft speichern.
2. **Verstehen:** Heizintervalle, Statistiken und Auffälligkeiten daraus ableiten.
3. **Steuern:** Mehrere Thermostate gemeinsam verstellen, mit Vorschau, Protokoll und Rücknahme.
4. **Prüfen:** Heizkostenabrechnungen einlesen, über Jahre vergleichen und nachrechnen.

## Funktionen

| Bereich | Umfang |
|---------|--------|
| Erfassung | FRITZ!-Geräte über die Hausautomations-Schnittstelle, mehrere Anlagen und Objekte, Abfrage von 1 bis 60 Minuten |
| Auswertung | Raumverläufe, Heizintervalle, freie Zeiträume mit Vergleich, Heizgradtage |
| Steuerung | Räume gemeinsam verstellen, Zeitpläne, Heizprofile, Urlaub, Automationen |
| Abrechnung | PDF und Foto einlesen (Techem, DEW21), Prüfmaske, Kosten, Abschläge, Hochrechnung |
| Hinweise | Auffälligkeiten mit einstellbaren Schwellen, E-Mail, Webhook, ntfy, Gotify |
| Daten | Schnittstelle unter `/api/v1`, Export als CSV, JSON, Excel und PDF, verschlüsselbare Sicherung |
| Zugang | Rollen, zweiter Faktor, Passkeys, Änderungsprotokoll |
| Oberfläche | Deutsch und Englisch, hell und dunkel, bedienbar am Telefon, keine fremden Server |

## Drei Grundsätze

**Keine erfundenen Werte.** Angezeigt wird, was ein Gerät meldet. Fehlt eine Messung, bleibt
die Stelle leer. Prognosen sind überall als Prognosen gekennzeichnet.

**Jede Zahl kennt ihre Herkunft.** Ein Messwert weiß, welches Gerät ihn wann geliefert hat. Ein
Abrechnungswert nennt Datei, Seite, Originalschreibweise und Korrekturen.

**Heizaktivität ist kein Verbrauch.** Beide stehen nebeneinander und werden nie ineinander
umgerechnet. [Warum](docs/verfahren.md#warum-heizaktivität-nicht-in-verbrauch-umgerechnet-wird).

## Bilder

Alle Aufnahmen stammen aus dem mitgelieferten Demo-Bestand: erfundene Messwerte einer erfundenen
Wohnung.

**Raumverlauf:** gemessene Temperatur, Sollwert, Außentemperatur und Heizintervalle in einer
Darstellung.

![Raumverlauf](docs/bilder/room-history-light.jpg)

**Steuerung mit Vorschau:** Was der Befehl an jedem Gerät bewirkt, steht da, bevor er gesendet
wird.

![Steuerung mit Vorschau](docs/bilder/control-light.jpg)

**Verbrauchsvergleich:** abgerechnete Einheiten je Raum über alle Perioden, mit Hinweis auf
Schätzwerte und Gerätewechsel.

![Verbrauchsvergleich](docs/bilder/comparison-light.jpg)

**Abrechnungsprüfung:** nachgerechnet, nicht bewertet.

![Abrechnungsprüfung](docs/bilder/review-light.jpg)

<p>
  <img src="docs/bilder/mobile-overview.jpg" alt="Übersicht am Telefon" width="300">
  <img src="docs/bilder/mobile-room.jpg" alt="Raumansicht am Telefon" width="300">
</p>

Dunkles Erscheinungsbild:
[Übersicht](docs/bilder/overview-dark.jpg) ·
[Raumverlauf](docs/bilder/room-history-dark.jpg) ·
[Steuerung](docs/bilder/control-dark.jpg) ·
[Verbrauchsvergleich](docs/bilder/comparison-dark.jpg) ·
[Abrechnungsprüfung](docs/bilder/review-dark.jpg)

## Ausprobieren

Voraussetzung ist Docker mit Compose. Eine FRITZ!Box braucht es zum Ausprobieren nicht.

```bash
git clone https://github.com/ReneSchustek/heizmonitor.git
cd heizmonitor
cp .env.example .env.docker
```

In `.env.docker` eigene Werte für `APP_SECRET` und `POSTGRES_PASSWORD` eintragen und für den
lokalen Versuch `WEBAUTHN_RP_ID=localhost` sowie `DEFAULT_URI=http://localhost:8080` setzen.
Danach:

```bash
docker compose --env-file .env.docker up -d --build
docker compose --env-file .env.docker exec app php bin/console app:demo:install
docker compose --env-file .env.docker exec app php bin/console app:user:create ich@example.org "Mein Name" --role=admin
```

Die Anwendung antwortet unter `http://localhost:8080`. Der Port ist bewusst nur an `127.0.0.1`
gebunden; für den Betrieb im Netz gehört ein Reverse Proxy mit TLS davor.

## Dokumentation

| Sie wollen … | Dann hierhin |
|--------------|--------------|
| die Anwendung installieren, mit oder ohne Docker | [Installation](docs/installation.md) |
| die FRITZ!Box anbinden | [FRITZ!Box einrichten](docs/fritzbox.md) |
| von null bis zur ersten Messung | [Erste Schritte](docs/erste-schritte.md) |
| wissen, wie die Anwendung bedient wird | [Handbuch](docs/handbuch.md) |
| eine Abrechnung einlesen und prüfen | [Abrechnung](docs/abrechnung.md) |
| wissen, wie die Zahlen zustande kommen | [Die Verfahren](docs/verfahren.md) |
| das Verhalten im Einzelnen nachlesen | [Funktionen](docs/funktionen.md) |
| Konfiguration und Befehle nachschlagen | [Referenz](docs/referenz.md) |
| sie betreiben, sichern, Fehler suchen | [Betrieb](docs/betrieb.md) |
| wissen, welche Daten wo liegen | [Datenschutz](docs/datenschutz.md) |
| einen Begriff in beiden Sprachen nachschlagen | [Glossar](docs/glossar.md) |

## Grenzen

- Kein Smart-Home-System: Die Anwendung kümmert sich allein um Heizkörperthermostate und die
  dazugehörigen Sensoren.
- Angebunden ist derzeit die FRITZ!Box. Weitere Anbieter lassen sich hinter einer Schnittstelle
  ergänzen.
- Der Abrechnungsteil ist auf deutsche Heizkostenabrechnungen zugeschnitten.
- Sie ersetzt weder die Abrechnung des Dienstleisters noch eine Rechtsberatung.
- Kein Cloud-Dienst: Wer sie nutzt, betreibt sie selbst.

## Technik

PHP 8.5, Symfony 8.2, PostgreSQL 17 mit Doctrine, Twig mit AssetMapper und Stimulus, Symfony
Messenger und Scheduler. Geprüft mit PHPUnit, PHPStan (Level 8) und PHP CS Fixer; ausgeliefert
als Docker-Compose-Stapel. Texterkennung offline über Tesseract.

Anbindungen nach außen (Smart Home, Wetter, Abrechnungsdokumente, Benachrichtigungen) liegen
hinter Schnittstellen; mehr dazu unter [Funktionen](docs/funktionen.md#architektur).

## Mitwirken

Fehlerberichte, Vorschläge und Pull Requests sind willkommen: siehe
[CONTRIBUTING.md](CONTRIBUTING.md) und den [Verhaltenskodex](CODE_OF_CONDUCT.md).
Sicherheitslücken bitte nicht als Issue melden, sondern wie in [SECURITY.md](SECURITY.md)
beschrieben.

## Lizenz

MIT, siehe [LICENSE](LICENSE).

Mitgelieferte Fremdbestandteile: Roboto Flex und Roboto Mono (SIL Open Font License), Zeichen aus
Font Awesome Free 6 (CC BY 4.0), `smalot/pdfparser` (LGPL-3.0).
