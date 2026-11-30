# Erste Schritte

Von der frisch installierten Anwendung bis zur ersten Kachel mit einem gemessenen Wert. Der
Weg hat fünf Schritte und dauert etwa eine Viertelstunde — der letzte Schritt besteht
hauptsächlich aus Warten.

Voraussetzung ist eine laufende Anwendung mit einem Konto
([Installation](installation.md)) und eine FRITZ!Box mit Smart-Home-Konto
([FRITZ!Box einrichten](fritzbox.md)).

## Der Weg im Überblick

| Schritt | Wo | Ergebnis |
|--------:|----|----------|
| 1 | Objekte | Das Haus oder die Wohnung, um die es geht |
| 2 | Struktur | Einheit und Räume |
| 3 | Verbindungen | Die Anlage, die die Werte liefert |
| 4 | Geräte | Die Thermostate, jedes einem Raum zugeordnet |
| 5 | Übersicht | Die erste Messung |

## 1. Das Objekt

**Objekte → Objekt anlegen.** Ein Objekt ist das Haus oder die Wohnung — der Ort, an dem
gemessen wird.

Zeitzone und Währung sind bereits mit dem gefüllt, was in den Einstellungen steht; wer nur
ein Objekt führt, muss dort nichts ändern. Beides gehört zum Ort und nicht zur Installation:
Eine Ferienwohnung im Ausland rechnet in einer anderen Währung ab, und ihre Messwerte gehören
in ihre Zeitzone.

Führen Sie mehrere Objekte, erscheint in der Seitenleiste eine Auswahl. Bei einem Objekt
bleibt sie weg — das ist die richtige Menge Führung für den Normalfall.

## 2. Einheiten und Räume

**Struktur.** Dort steht alles zum gewählten Objekt beisammen.

Die Anwendung kennt vier Ebenen: **Objekt → Gebäude → Einheit → Raum**. Die Ebene *Gebäude*
dürfen Sie überspringen; für eine Wohnung genügen Objekt, eine Einheit und die Räume.

Die **Einheit** ist das, worauf sich eine Heizkostenabrechnung bezieht — bei einer Wohnung
also die Wohnung. Legen Sie eine an, auch wenn es nur eine gibt: Die Abrechnung hängt später
daran.

Dann die **Räume**, einen je Raum mit Thermostat. Ein Raum bekommt Namen, Farbe und Zeichen;
Farbe und Zeichen stammen aus einer festen Auswahl. **Die Farbe ordnet, der Name benennt** —
wer Farben nicht unterscheiden kann, verliert nichts.

Räume ohne Thermostat anzulegen lohnt sich vorerst nicht. Sie bleiben leer und sagen das
auch — aber sie füllen die Übersicht.

## 3. Die Verbindung

**Verbindungen → Verbindung anlegen**, Adresse und Zugangsdaten der Box eintragen, dann
**Verbindung prüfen**. Die Einzelheiten stehen in [FRITZ!Box einrichten](fritzbox.md).

Erst wenn die Prüfung die Firmware-Fassung und eine Gerätezahl nennt, geht es weiter.

## 4. Geräte übernehmen

An der Verbindung führt **Geräte suchen** zu einer Liste dessen, was die Anlage kennt. **Die
Suche legt nichts an** — sie zeigt nur.

Kreuzen Sie an, was Sie führen wollen, und wählen Sie gleich daneben den Raum. Beides in
einem Schritt: Auf jede Übernahme eine zweite Runde Zuordnung folgen zu lassen wäre doppelte
Arbeit für dieselbe Entscheidung. **Ausgewählte übernehmen** legt sie an.

Was Sie nicht ankreuzen, bleibt liegen und lässt sich jederzeit nachholen. Zweimal suchen
erzeugt keine Dubletten.

**Ein Raum darf mehrere Thermostate haben.** Die Übersicht mittelt dann die gemessene
Temperatur — sie beschreiben denselben Raum. Die **Sollwerte werden nicht gemittelt**: Halten
zwei Geräte verschiedene Vorgaben, stehen beide da und ein Hinweis dazu. Der Raum heizt dann
gegen sich selbst, und das soll sichtbar bleiben.

## 5. Die erste Messung

Jetzt läuft die Anwendung von selbst. Der Takt stößt jede Minute an und fragt die
Verbindungen ab, die fällig sind — in der Vorgabe alle fünf Minuten.

**Nach spätestens fünf Minuten** trägt die Übersicht die ersten Werte. Solange dort noch
nichts steht, sagt die Kachel, was fehlt: kein Gerät zugeordnet, oder noch kein Messwert
eingetroffen. Eine leere Fläche gibt es nicht.

Wer nicht warten will, stößt eine Abfrage von Hand an:

```bash
docker compose exec app php bin/console app:poll --force
```

Er sagt je Verbindung, wie viele Werte von wie vielen Geräten geschrieben wurden. Scheitert
eine von mehreren, steht das als solches da — „1 von 3" und nicht „fertig".

### Bleibt es leer?

Der mit Abstand häufigste Grund ist ein nicht laufender Verbraucher der Warteschlange. Ohne
ihn misst die Anwendung nicht.

```bash
docker compose exec app php bin/console app:health
```

Steht dort **Erfassung: kritisch** mit einer Zeitangabe, ist das der Fall. Weiter in
[Betrieb](betrieb.md#der-arbeiter-als-dienst).

## Was sich danach lohnt

| Als Nächstes | Warum |
|--------------|-------|
| **Wetterquelle einrichten** (*Wetter*) | Ohne sie fehlen Heizgradtage — und damit die Grundlage, kaltes Wetter von verändertem Verhalten zu unterscheiden. Zwei der fünf Hochrechnungsverfahren brauchen sie. |
| **Abrechnungsperiode anlegen** (*Abrechnung*) | Erst damit zeigt die Übersicht Kosten und Hochrechnung. Siehe [Abrechnung](abrechnung.md). |
| **Zweiter Faktor** (*Profil*) | Spätestens, sobald die Anwendung von außen erreichbar ist. |
| **Sicherung einrichten** | Bevor Daten da sind, die man vermissen würde. Siehe [Betrieb](betrieb.md#sicherung). |

Ein paar Tage passiert danach scheinbar wenig — die Anwendung sammelt. Nach etwa einer Woche
tragen Auswertung, Heizzeiten und die Kennzahlen der Übersicht etwas aus; die
Ausreißererkennung braucht mindestens vier Räume mit brauchbar belegten Zeiträumen.

**Zum Ausprobieren ohne Hardware** gibt es einen Demo-Bestand mit zwei Jahren erfundener
Messdaten:

```bash
docker compose exec app php bin/console app:demo:install
```

Er ist überall als Demo gekennzeichnet und lässt sich mit `app:demo:remove` rückstandslos
entfernen. Er weigert sich, wenn bereits echte Daten vorliegen.
