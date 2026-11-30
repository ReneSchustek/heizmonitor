# Glossar Deutsch–Englisch

Die Begriffe dieser Anwendung in beiden Sprachen. Er ist die Grundlage der englischen
Fassung: Wer einen Begriff übersetzt, schlägt hier nach, statt ihn neu zu erfinden — sonst
heißt dieselbe Sache an zwei Stellen verschieden.

**Nicht übersetzt werden die Formularbezeichnungen deutscher Heizkostenabrechnungen.** Sie
stehen so auf dem Papier, das der Benutzer vor sich hat; eine englische Entsprechung wäre
beim Vergleich mit dem Original nur im Weg. Sie stehen unten in einem eigenen Abschnitt, mit
einer englischen Erläuterung daneben.

## Struktur und Geräte

| Deutsch | Englisch | Anmerkung |
|---------|----------|-----------|
| Objekt | property | Haus, Wohnung, Ferienwohnung — die oberste Ebene |
| Gebäude | building | überspringbare Ebene zwischen Objekt und Einheit |
| Einheit | unit | die Wohnung, auf die sich eine Abrechnung bezieht |
| Raum | room | der Ort eines Thermostats |
| Verbindung | connection | der Zugang zu einer Anlage |
| Anlage | installation | die Gegenstelle, etwa eine FRITZ!Box |
| Gerät | device | ein Thermostat, ein Schalter, ein Fühler |
| Raumfühler | room sensor | Gerät, das die Raumluft misst; zählt vor dem Heizkörperregler zur Raumtemperatur |
| Fähigkeit | capability | was ein Gerät kann — vor jedem Befehl geprüft |
| Gruppe | group | frei geschnittene Menge aus Räumen und Geräten |

## Messung und Auswertung

| Deutsch | Englisch | Anmerkung |
|---------|----------|-----------|
| Messwert | reading | ein einzelner Wert eines Geräts zu einem Zeitpunkt |
| Sollwert | target value | die eingestellte Temperatur |
| Ventilstellung | valve position | in Prozent |
| Heizintervall | heating interval | ein abgeleiteter Zeitraum, in dem geheizt wurde |
| Heizaktivität | heating activity | die Zeit, die die Heizintervalle eines Raums abdecken — eine Dauer |
| Heizdauer | heating time | dasselbe in der Anzeige einer Kennzahl |
| Verdichtung | aggregation | Tages- und Monatskennzahlen aus den Rohdaten |
| Abdeckung | coverage | wie viele Tage des Zeitraums Werte tragen |
| Vorzeitraum | preceding period | der Zeitraum, gegen den verglichen wird |
| Auffälligkeit | finding | eine Beobachtung, keine Ursache |
| Schweregrad | severity | die fünfstufige Skala der ganzen Anwendung |
| Auszeit | time out | Urlaub oder Handgriff mit Ablaufdatum |
| Zeitplan | schedule | wiederkehrende Sollwerte nach Wochentag |
| Heizprofil | heating profile | ein benannter Sollwert |
| Steueraktion | control action | ein Zug über mehrere Geräte |
| Rücknahme | undo | das Zurückstellen einer Steueraktion |

## Abrechnung

| Deutsch | Englisch | Anmerkung |
|---------|----------|-----------|
| Abrechnungsperiode | billing period | der Zeitraum einer Abrechnung, oft kein Kalenderjahr |
| Abrechner | billing company | das Unternehmen, das abrechnet — ein Feld, keine feste Zuordnung |
| Erfassungsgerät | metering device | Heizkostenverteiler oder Zähler |
| Heizkostenverteiler | heat cost allocator | liefert eine Verhältniszahl, keine Energiemenge |
| Verbrauchseinheit | consumption unit | der Zählwert eines Heizkostenverteilers |
| Ablesung | reading | der Wert eines Erfassungsgeräts für eine Periode |
| Schätzwert | estimated value | vom Abrechner geschätzt statt abgelesen |
| Gerätewechsel | device change | Tausch innerhalb einer Periode |
| Kostenart | cost type | Grundkosten, Verbrauchskosten, Sonstiges |
| Grundkosten | base costs | fallen an, ob geheizt wird oder nicht |
| Verbrauchskosten | consumption costs | hängen an der abgelesenen Menge |
| Verteilerschlüssel | distribution key | das Verhältnis, in dem verteilt wird |
| Abschlag | instalment | die monatliche Vorauszahlung |
| Saldo | balance | Kosten gegen Abschläge |
| Hochrechnung | projection | immer als Prognose gekennzeichnet |
| Liegenschaft | estate | das ganze Haus, ausschließlich in Summen |
| Abrechnungsprüfung | statement review | rechnet nach, bewertet nicht |

## Wetter und Simulation

| Deutsch | Englisch | Anmerkung |
|---------|----------|-----------|
| Heizgradtag | heating degree day | Einheit Kd, nach VDI 2067 |
| Heizgrenze | heating limit | Außentemperatur, über der nicht geheizt wird |
| Raumbezugstemperatur | room reference temperature | der Sollwert, gegen den gerechnet wird |
| Gradtagzahl | degree day figure | die Summe der Heizgradtage |
| Stützpunkt | supporting point | ein Tag, der in eine Schätzung eingeht |
| Ausgleichsgerade | regression line | die Linie durch die Stützpunkte |

## Betrieb

| Deutsch | Englisch | Anmerkung |
|---------|----------|-----------|
| Bestand | stored data | was in der Datenbank liegt |
| Aufbewahrungsfrist | retention period | gilt nur für Rohdaten |
| Löschlauf | deletion run | entfernt abgelaufene Rohdaten |
| Warteschlange | queue | der Messenger-Transport |
| Versandweg | channel | wohin eine Benachrichtigung geht |
| Sperrfrist | silence period | so lange wird dieselbe Meldung nicht wiederholt |
| Sammelfenster | digest window | mehrere Befunde in einer Nachricht |
| Ruhezeit | quiet hours | in dieser Zeit wird zurückgestellt |
| Ereignisziel | webhook | eine Adresse, die bei Ereignissen aufgerufen wird |
| Sicherung | backup | Datenbankabzug, Einstellungen und Belege |
| Prüfsumme | checksum | am Archiv und an jedem eingelesenen Beleg |

## Bezeichnungen deutscher Abrechnungen — nicht übersetzt

Diese Wörter stehen so auf dem Papier. In der englischen Oberfläche steht die englische
Erläuterung voran und der deutsche Begriff in Klammern dahinter, damit sich beides beim
Vergleich mit dem Original zuordnen lässt.

| Auf der Abrechnung | In der englischen Oberfläche |
|--------------------|------------------------------|
| Abrechnungszeitraum | Billing period (Abrechnungszeitraum) |
| Gerätenummer | Device number (Gerätenummer) |
| Heizkörperleistung | Radiator output (Heizkörperleistung) |
| Verbrauchseinheiten | Consumption units (Verbrauchseinheiten) |
| Stichtag | Reference date (Stichtag) |
| Schätzwert | Estimated value (Schätzwert) |
| LN-Kennzeichnung | LN marking (LN-Kennzeichnung) |
| Grundkosten | Base costs (Grundkosten) |
| Verbrauchskosten | Consumption costs (Verbrauchskosten) |
| Gesamtkosten | Total costs (Gesamtkosten) |
| Vorauszahlungen | Advance payments (Vorauszahlungen) |
| Nachzahlung | Additional payment (Nachzahlung) |
| Guthaben | Credit (Guthaben) |
| Verteilerschlüssel | Distribution key (Verteilerschlüssel) |

## Was nicht umgerechnet wird

Zwei Grenzen gelten in beiden Sprachen gleich:

- **Die Temperatureinheit bleibt °C.** Die englische Fassung rechnet nicht in Fahrenheit um;
  das wäre eine Entscheidung mit Folgen für jede gespeicherte Zahl und für jeden Vergleich
  mit einer Abrechnung.
- **Heizaktivität und Verbrauchseinheiten bleiben getrennt.** Zwischen einer Dauer und einer
  Verhältniszahl gibt es keinen Faktor, den diese Anwendung kennen könnte.

Was sich sehr wohl nach der Sprache richtet: Zahlen- und Datumsformate. Die englische
Fassung schreibt den Punkt als Dezimaltrenner, die deutsche das Komma; gespeichert wird in
beiden Fällen dasselbe.
