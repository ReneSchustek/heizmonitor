# Handbuch

Wie der Heizmonitor bedient wird. Die Einrichtung — Installation, Konfiguration, Betrieb —
steht in der [README](../README.de.md); hier geht es um das, was danach kommt.

Das Handbuch wächst mit der Anwendung. Beschrieben ist, was es gibt; was noch nicht
existiert, steht auch nicht hier.

## Inhalt

- [Das erste Konto](#das-erste-konto)
- [Anmelden](#anmelden)
- [Das eigene Profil](#das-eigene-profil)
- [Erscheinungsbild](#erscheinungsbild)
- [Hilfe in der Anwendung](#hilfe-in-der-anwendung)
- [Impressum und Datenschutz](#impressum-und-datenschutz)
- [Zweiter Faktor](#zweiter-faktor)
- [Passkeys](#passkeys)
- [Wenn Sie sich ausgesperrt haben](#wenn-sie-sich-ausgesperrt-haben)
- [Konten verwalten](#konten-verwalten)
- [Die Übersicht](#die-übersicht)
- [Objekte, Einheiten und Räume](#objekte-einheiten-und-räume)
- [Verbindungen zu den Anlagen](#verbindungen-zu-den-anlagen)
- [Geräte](#geräte)
- [Messwerte](#messwerte)
- [Heizzeiten](#heizzeiten)
- [Auswertung](#auswertung)
- [Wetter](#wetter)
- [Mehrere Räume verstellen](#mehrere-räume-verstellen)
- [Verlauf und Rücknahme](#verlauf-und-rücknahme)
- [Urlaub und Auszeit](#urlaub-und-auszeit)
- [Ein einzelner Raum](#ein-einzelner-raum)
- [Bestand, Aufbewahrung und Löschung](#bestand-aufbewahrung-und-löschung)
- [Abrechnungen einlesen](#abrechnungen-einlesen)
- [Erfassungsgeräte und Ablesungen](#erfassungsgeräte-und-ablesungen)
- [Verbrauchsvergleich](#verbrauchsvergleich)
- [Messung gegen Abrechnung](#messung-gegen-abrechnung)
- [Hochrechnung](#hochrechnung)
- [Kosten](#kosten)
- [Wasser](#wasser)
- [Abrechnungsprüfung](#abrechnungsprüfung)
- [Auffälligkeiten](#auffälligkeiten)
- [Benachrichtigungen](#benachrichtigungen)
- [Automationen](#automationen)
- [Simulation](#simulation)
- [Liegenschaft](#liegenschaft)
- [Schnittstelle](#schnittstelle)
- [Ereignisziele](#ereignisziele)
- [Export](#export)
- [Sicherung](#sicherung)
- [Betrieb](#betrieb)
- [Zum Ausprobieren](#zum-ausprobieren)
- [Einstellungen](#einstellungen)
- [Änderungsprotokoll](#änderungsprotokoll)
- [Woher ein Wert kommt](#woher-ein-wert-kommt)

## Das erste Konto

Eine frische Installation hat kein Konto und bietet auch keines an. Wer die Anwendung
aufruft, bekommt den Befehl genannt, mit dem das erste Konto entsteht:

```bash
php bin/console app:user:create ihre@adresse.example "Ihr Name" --role=admin
```

Das Kennwort wird verdeckt abgefragt, es steht also nicht in der Befehlszeile und landet
nicht in der Historie der Sitzung. Im Docker-Betrieb steht vor dem Befehl
`docker compose exec app`.

**Warum es dafür keine Seite gibt:** Ein Einrichtungsassistent, der offen im Netz steht,
gehört dem, der die Adresse zuerst aufruft. Die Konsole erreicht nur, wer ohnehin auf dem
Rechner ist.

## Anmelden

Die Anmeldung fragt E-Mail-Adresse und Kennwort. Ist für das Konto ein zweiter Faktor
eingeschaltet, folgt danach die Abfrage des Codes.

Ein paar Dinge, die auffallen können:

- **Eine falsche Adresse und ein falsches Kennwort sehen gleich aus.** Das ist Absicht: Die
  Antwort soll nicht verraten, welche Adressen es gibt.
- **Nach mehreren Fehlversuchen antwortet die Anwendung mit einer Sperre.** Sie gilt fünf
  Versuche je Konto und fünfundzwanzig je Absenderadresse, jeweils für eine Viertelstunde.
  Warten genügt; es muss nichts zurückgesetzt werden.
- **Ein gesperrtes Konto meldet sich erst nach der Kennwortprüfung.** Auch das ist Absicht
  und aus demselben Grund.

## Das eigene Profil

Unter **Profil** stehen Anzeigename, Sprache und Zeitzone.

Die **Zeitzone** ist mehr als eine Anzeigefrage: Gespeichert wird jeder Messwert in UTC,
angezeigt wird er in der Zeitzone des Kontos. Steht dort die falsche, verschieben sich
Messwerte über Tagesgrenzen — ein Wert von kurz nach Mitternacht landet dann im falschen
Tag.

Das **Kennwort** wird auf einer eigenen Seite gewechselt. Dafür wird das aktuelle Kennwort
gebraucht, und das neue muss mindestens zwölf Zeichen haben. Länge trägt bei einem Kennwort
mehr als Zeichenklassen: Eine Vorschrift „Ziffer und Sonderzeichen" erzeugt vorhersagbare
Muster, Länge nicht.

### Die Sprache

Unter **Profil → Sprache** wählen Sie Deutsch oder Englisch. Die Wahl wirkt sofort; eine
neue Anmeldung braucht es nicht. Sie gehört zum Konto und nicht zur Installation — zwei
Personen dürfen verschiedene Sprachen haben.

Wer noch nicht angemeldet ist, bekommt den Vorschlag seines Browsers. Angeboten wird nur,
wofür ein Übersetzungskatalog vorliegt; verlangt der Browser Französisch, erscheint die
Vorgabe der Anwendung und keine halb übersetzte Oberfläche.

**Zahlen und Datumsangaben folgen der Sprache**, die Temperatureinheit bleibt °C. Die
Bezeichnungen deutscher Heizkostenabrechnungen bleiben ebenfalls deutsch, mit englischer
Erläuterung daneben — sie stehen so auf dem Papier, das Sie vor sich haben. Die Begriffe in
beiden Sprachen stehen in `docs/glossar.md`.

**Benachrichtigungen kommen in der Sprache ihres Empfängers.** Sie steht am Versandweg und
nicht am Konto: Ein Empfänger ist eine Adresse oder ein Thema und muss kein Konto dieser
Anwendung sein. Ohne Angabe gilt die Vorgabe der Anwendung.

## Menü auf dem Handy

Auf schmalen Bildschirmen öffnet das Symbol mit den drei Strichen oben rechts das Menü. Ein
weiterer Tipp schließt es wieder, ein Seitenwechsel ebenso.

Tabellen stehen dort als Karten untereinander, jeder Wert mit seiner Spalte. Tabellen, in denen es auf
den Vergleich der Spalten ankommt, lassen sich seitlich schieben. Die Auswertung der Startseite ist
anfangs zugeklappt.

## Erscheinungsbild

Hell oder dunkel, umschaltbar in der Seitenleiste und im Profil. Ohne eigene Wahl bleibt die
Anwendung hell.

Die Wahl hängt am Bildschirm, nicht am Konto: Sie gilt für diesen Browser und wirkt schon
auf der Anmeldeseite, also bevor überhaupt jemand angemeldet ist.

## Hilfe in der Anwendung

Die Hilfe legt ihre zwölf Themen auf **Reiter**: sichtbar ist eines, die Reihe darüber ist
zugleich das Verzeichnis. Ein Reiter ist ein gewöhnlicher Verweis — die Adresse eines Themas
(`/hilfe#hilfe-abrechnung`) lässt sich weitergeben und öffnet es beim Aufruf.

Dasselbe Muster benutzen der **zweite Faktor** (ein Reiter je Verfahren) und die
**Auffälligkeiten** (Lage und Befunde). Wo Abschnitte dagegen eigene Adressen brauchen —
Einstellungen, Raum, Abrechnung, Struktur —, sind es Unterseiten und keine Reiter.

Unten in der Seitenleiste steht **Hilfe**. Die Seite führt die Themen der Anwendung auf, zu
jedem eine knappe Antwort — was die Übersicht zeigt, wie eine Verbindung entsteht, was eine
Hochrechnung bedeutet.

**Schneller geht es über das Fragezeichen neben der Überschrift.** Es steht auf den Seiten,
die am ehesten eine Erklärung brauchen — Übersicht, Verbindungen, Geräte, Abrechnung,
Hochrechnung, Hinweise, Betrieb — und springt gleich zum passenden Thema.

Was dort in Absätzen steht, steht in diesem Handbuch in Kapiteln. Am Ende der Hilfeseite
steht der Weg hierher.

## Impressum und Datenschutz

Unter jeder Seite steht eine Fußzeile mit Name und Fassung, der Lizenz und den Verweisen auf
Impressum und Datenschutzerklärung. Beide Seiten sind ohne Anmeldung erreichbar.

### Die eigenen Angaben eintragen

Solange kein Betreiber eingetragen ist, bleibt das Impressum leer und die Fußzeile verweist
nicht darauf — eine erfundene Anschrift wäre schlimmer als keine.

Eintragen unter **Einstellungen → Rechtliches**:

| Feld | Was hineingehört |
|------|------------------|
| Betreiber | Der Name, der im Impressum steht. Ohne ihn gibt es kein Impressum. |
| Firma | Freiwillig. Steht über dem Namen. |
| Straße und Hausnummer, Postleitzahl, Ort | Die ladungsfähige Anschrift. |
| E-Mail-Adresse | Der Weg für Rückfragen — auch für Auskunft und Löschung nach der Datenschutz-Grundverordnung. |

Fehlt eines der Felder, sagt die Seite das dem Verwalter, bevor es jemand anderes vermisst.

Unter **Einstellungen → Allgemein** steht daneben die Adresse des Quelltextes. Ist sie
eingetragen, verweist die Fußzeile darauf; sonst steht dort nur die Lizenz.

**Die Angaben stehen in der Datenbank und nicht im Quelltext.** Wer die Anwendung aus dem
öffentlichen Repository bezieht, bekommt leere Felder und trägt seine eigenen ein.

### Was in der Datenschutzerklärung steht

Sie beschreibt diese Anwendung und keine allgemeine: welche Daten sie führt, wie lange sie
sie hält, wie gelöscht wird und was den Server verlässt. Der letzte Punkt ist der wichtigste
— im Regelbetrieb verlässt nichts den Server. Nach außen geht nur, was eingerichtet wird:
Wetterabruf, Benachrichtigungen, Ereignisziele und die Schnittstelle. Alles davon lässt sich
abschalten.

## Zweiter Faktor

Zu finden unter **Profil → Zweiter Faktor verwalten**. Jedes Konto entscheidet für sich;
niemand kann den zweiten Faktor eines fremden Kontos ein- oder ausschalten, auch kein
Verwalter.

### Zeitcode aus einer App

Der übliche Weg. Sie brauchen eine Authenticator-App auf dem Telefon.

1. **Zeitcode einrichten** wählen.
2. Den angezeigten QR-Code mit der App abfotografieren. Wenn das nicht geht, steht das
   Geheimnis darunter zum Abtippen.
3. Den sechsstelligen Code aus der App eingeben und bestätigen.

Erst dieser letzte Schritt schaltet den Zeitcode ein. Eine abgebrochene Einrichtung
hinterlässt nichts — sonst wäre ein Konto ausgesperrt, dessen Einrichtung auf halber
Strecke steckengeblieben ist.

Ein Code gilt 30 Sekunden. Eine ungenau gehende Uhr im Telefon fängt die Anwendung mit
zehn Sekunden Nachsicht ab; ein wirklich abgelaufener Code kommt damit nicht durch.

### Ersatzcodes

Beim Einrichten des Zeitcodes entstehen acht Ersatzcodes. Sie werden **genau einmal**
angezeigt.

Sichern Sie sie an einem Ort, den Sie ohne Telefon erreichen — ausgedruckt, im Safe, im
Passwortspeicher auf einem anderen Gerät. In der Anwendung sind sie danach nicht mehr
lesbar: Dort steht nur noch ihr Hash, so wie bei einem Kennwort.

Jeder Code gilt einmal. Die Zahl der verbleibenden steht im Profil. **Neu erzeugen setzt
alle bisherigen außer Kraft** — auch die, die Sie noch nicht verwendet haben.

Neue Ersatzcodes erzeugen und den Zeitcode oder den E-Mail-Code abschalten geht nur mit dem
aktuellen Kennwort. Eine offen stehende Sitzung allein reicht dafür nicht. Nach fünf falschen
Eingaben ist eine Viertelstunde Pause.

Bei der Anmeldung wird ein Ersatzcode in dasselbe Feld eingegeben wie der Zeitcode. Ob mit
oder ohne Bindestrich, groß oder klein geschrieben, spielt keine Rolle.

### Code per E-Mail

Eine Rückfallebene für den Fall, dass das Telefon fehlt. Sie ist je Konto abschaltbar und
im Auslieferungszustand aus.

**Zwei Dinge dazu, bevor Sie sie einschalten:** Der Versand braucht einen eingerichteten
Mailserver (`MAILER_DSN`, `MAILER_FROM`). Und wer sein Postfach mit demselben Kennwort
schützt wie diese Anwendung, gewinnt mit dieser Rückfallebene nichts — dann hängen beide
Wege am selben Geheimnis.

## Passkeys

Ein Passkey liegt auf Ihrem Gerät und wird von ihm freigegeben: durch Fingerabdruck,
Gesicht oder Gerätekennwort. Er ersetzt Kennwort und zweiten Faktor zugleich, weil das
Gerät beides bereits geprüft hat, bevor es den Schlüssel herausgibt.

### Einen Passkey eintragen

Unter **Profil → Zweiter Faktor verwalten → Passkey eintragen**. Den Rest übernimmt der
Browser: Er fragt, welches Gerät den Schlüssel aufbewahren soll, und verlangt die
Freigabe.

Der neue Passkey erscheint danach in der Liste, zunächst mit dem Datum als Namen. Benennen
Sie ihn um, sobald Sie mehr als einen haben — „Telefon" und „Notebook" sind später leichter
auseinanderzuhalten als zwei gleiche Daten.

### Mit einem Passkey anmelden

Auf der Anmeldeseite **Mit Passkey anmelden** wählen. Es wird kein Kennwort abgefragt und
kein zweiter Faktor.

### Was Sie wissen sollten

- **Ein Passkey gilt für genau einen Gastgebernamen.** Zieht die Anwendung auf eine andere
  Adresse um, bietet der Browser die vorhandenen Passkeys nicht mehr an; sie müssen dann
  neu eingetragen werden.
- **Ohne verschlüsselte Verbindung geht es nicht.** Der Browser gibt einen Passkey über
  eine unverschlüsselte Verbindung nicht heraus.
- **Der letzte Anmeldeweg lässt sich nicht entfernen.** Hat ein Konto kein Kennwort und nur
  noch einen Passkey, weist die Anwendung das Entfernen ab. Andernfalls käme niemand mehr
  an das Konto — auch kein Verwalter.
- **Jeder Passkey gehört genau einem Konto.** Ein Verwalter sieht und verwaltet fremde
  Passkeys nicht.

## Wenn Sie sich ausgesperrt haben

Telefon weg, Ersatzcodes weg: Dann hilft die Konsole.

```bash
php bin/console app:user:2fa:disable ihre@adresse.example
```

Der Befehl schaltet Zeitcode, E-Mail-Code und Ersatzcodes ab. **Das Kennwort bleibt
unangetastet** — der Zugang hängt danach allein an ihm, und der zweite Faktor gehört im
Profil wieder eingeschaltet.

**Kennwort vergessen?** Ein Verweis zum Zurücksetzen per E-Mail gibt es bewusst nicht. Das
neue Kennwort setzt, wer auf die Konsole kommt:

```bash
php bin/console app:user:password ihre@adresse.example
```

Der Befehl fragt das neue Kennwort verdeckt und zweimal ab, mit derselben Mindestlänge wie
im Profil. Bestehende Sitzungen des Kontos enden beim nächsten Aufruf. Ein gesperrtes Konto
bleibt gesperrt, bis es mit `app:user:disable … --enable` freigegeben wird.

**Nach einem Wechsel von `APP_SECRET`** gibt es einen besseren Weg. Die abgelegten
Geheimnisse sind damit verschlüsselt und werden unlesbar; die Anmeldung bricht dann ab,
statt den zweiten Faktor stillschweigend zu überspringen. Statt alle Konten
zurückzusetzen, schlüsseln Sie um:

```bash
php bin/console app:secrets:rekey
```

Der Befehl fragt das **bisherige** `APP_SECRET` verdeckt ab, liest damit und schreibt mit
dem neuen. Er nimmt dabei alles mit, was verschlüsselt abgelegt ist: den zweiten Faktor
der Konten, die Kennwörter der Verbindungen und die Geheimnisse der Versandwege und
Ereignisziele. Was er nicht lesen kann, meldet er einzeln mit Namen — ein Konto braucht dann
doch `app:user:2fa:disable`, eine Verbindung, ein Versandweg oder ein Ereignisziel ein neu
eingetragenes Kennwort in den Einstellungen.

## Konten verwalten

Weitere Konten entstehen auf demselben Weg wie das erste:

```bash
php bin/console app:user:create zweite@adresse.example "Zweiter Name" --role=viewer
php bin/console app:user:promote zweite@adresse.example admin
php bin/console app:user:password zweite@adresse.example
php bin/console app:user:disable zweite@adresse.example
php bin/console app:user:disable zweite@adresse.example --enable
php bin/console app:user:delete zweite@adresse.example
```

`app:user:delete` löscht endgültig und fragt vorher nach. Im Änderungsprotokoll bleibt nur die
Kennung des Kontos. Das letzte freigegebene Verwaltungskonto lässt sich nicht löschen.

Es gibt zwei Rollen:

| Rolle | Darf |
|-------|------|
| **Verwalter** (`admin`) | alles, einschließlich fremder Profile |
| **Betrachter** (`viewer`) | Auswertungen lesen und das eigene Profil pflegen |

Ein Verwalter darf ein fremdes Profil bearbeiten. Zweiter Faktor und Passkeys eines fremden
Kontos bleiben ihm verschlossen: Das sind Anmeldewege, keine Kontodaten. Wer sie ändern
könnte, könnte sich Zugang zu einem fremden Konto verschaffen.

**Ein gesperrtes Konto** bleibt bestehen und behält seine Daten; es kommt nur nicht mehr
hinein, und eine laufende Sitzung endet beim nächsten Aufruf. Freigeben lässt es sich mit
`--enable`.

## Die Übersicht

Die Startseite beantwortet vier Fragen: ob etwas nicht stimmt, wie warm es gerade ist, wie
sich die Räume über einen wählbaren Zeitraum verhalten haben und was das kostet.

**Oben der Augenblick, darunter der Zeitraum.** Die Kacheln zeigen den letzten gemessenen
Stand. Alles darunter bezieht sich auf den Zeitraum, den Sie oben wählen. Beides wird nie in
einer Zahl vermischt.

### Die Kacheln

Je aktivem Raum eine Kachel. Groß steht die gemessene Temperatur — das Mittel der
Thermostate dieses Raums. Darunter:

- **Soll:** je Gerät ein Wert. Halten zwei Thermostate verschiedene Sollwerte, stehen beide
  da und ein Hinweis dazu. Gemittelt wird nicht: Der Raum heizt dann gegen sich selbst, und
  das sollen Sie sehen.
- **Heizt:** Ja oder Nein, dazu die Ventilstellung. Die Angabe kommt aus dem, was das Ventil
  meldet. Ein Gerät ohne Ventilrückmeldung erzeugt hier keine Zeile — geraten wird nicht.
- **Gemessen um:** wann der Wert entstanden ist, dazu seine Herkunft.

**Steht statt der Temperatur „Seit … kein Wert", ist der letzte Messwert zu alt.** Zu alt
heißt: älter als zwei Abfragetakte. Die Zahl von gestern anzuzeigen wäre bequemer und
falsch — sie sähe aus wie eine von jetzt.

Ein Raum ohne zugeordnetes Gerät sagt das ebenso wie einer, der noch nie gemessen hat.

Verwalter kommen über die Kachel zu den Geräten des Raums.

### Was oben steht

Über den Kacheln stehen die Zahl der Räume, die Zahl der aktiven Geräte und der Zeitpunkt
der letzten erfolgreichen Abfrage. Dazu Meldungen, wenn etwas nicht stimmt:

| Meldung | Was zu tun ist |
|---------|----------------|
| Eine Verbindung ist gestört | Unter **Verbindungen** prüfen und freigeben. Bis dahin wird sie nicht mehr abgefragt. |
| Seit … kam kein Wert mehr an | Läuft der Verbraucher der Warteschlange? Ohne ihn misst die Anwendung nicht. |
| Die Batterie von … ist bei … % | Batterie wechseln. Ein leeres Thermostat meldet bald gar nichts mehr. |

Die Schwelle für die Batteriewarnung stellen Sie unter **Einstellungen → Geräte** ein.

### Den Zeitraum wählen

Unter den Meldungen steht dieselbe Auswahl wie in der Auswertung: heute, gestern, die
letzten 7 oder 30 Tage, Monat, Vormonat, Jahr, Abrechnungsjahr — oder zwei Datumsfelder für
einen frei gewählten Zeitraum. Vorgabe sind die letzten sieben Tage.

Die Wahl steht in der Adresszeile. Sie können die Adresse als Lesezeichen ablegen oder
jemandem schicken; er sieht dieselbe Auswertung.

### Die vier Kennzahlen

| Kennzahl | Was sie sagt |
|----------|--------------|
| Innentemperatur im Mittel | Wie warm es im Schnitt über alle Räume war. Räume mit vielen Messpunkten wiegen schwerer als solche mit wenigen. |
| Heizdauer | Wie lange die Heizungen zusammen liefen — aus den erkannten Heizintervallen. Bei FRITZ!-Thermostaten eine Ableitung aus Ist und Soll, eher zu niedrig; der Hinweis darunter sagt es. |
| Heizgradtage | Wie viel Heizbedarf das Wetter erzeugt hat. Heizgrenze und Raumbezug stehen darunter; ohne sie sind zwei Zahlen nicht vergleichbar. |
| Außentemperatur im Mittel | Das Mittel der Tagesmittel aus der Wetterquelle. |

Unter jeder Zahl steht die Veränderung gegenüber dem gleich langen Zeitraum davor, und
daneben eine kleine Verlaufslinie über die Tage.

**Steht dort „Für diesen Zeitraum liegt kein Wert vor", fehlt die Grundlage.** Bei den
beiden Wetterzahlen heißt das meist: Es ist noch keine Wetterquelle eingerichtet
(→ **Wetter**).

### Was auffällt

Zwei Abschnitte, und der Unterschied ist wichtig:

- **Hinweise** stehen oben, noch über der Zeitraumwahl. Hinter jedem steht eine Regel, die
  die Anwendung geprüft hat.
- **Was auffällt** steht darunter. Das sind keine Regelverstöße, sondern Räume, die im
  gewählten Zeitraum aus der Reihe der übrigen fallen.

Ein Raum fällt auf, wenn er weit vom Median der anderen Räume entfernt liegt — bei der
Heizdauer, der Temperatur oder der Abweichung vom Sollwert. Wie weit „weit" ist, steht
daneben: der Abstand in Vielfachen der mittleren Abweichung.

**Es steht dort keine Ursache.** Ein Bad heizt länger, weil es ein Bad ist, oder weil ein
Fenster offen steht — in den Zahlen sieht beides gleich aus. Die Anwendung zeigt Ihnen die
Stelle; hinsehen müssen Sie.

Was Sie nicht dort finden werden:

- **Bei weniger als vier vergleichbaren Räumen erscheint gar nichts.** Aus drei Zahlen lässt
  sich kein Ausreißer bestimmen, sondern nur einer zum Ausreißer erklären.
- **Räume mit halb leerem Zeitraum bleiben außen vor.** Wer die halbe Woche nicht gemessen
  hat, hat die halbe Heizdauer — das ist eine Datenlücke und kein Verhalten.

### Das Raster der Räume

Je Raum eine Kachel mit dem Verlauf, in der Farbe des Raums. Darunter ein Balken je Tag für
die Heizdauer.

**Alle Kacheln haben dieselbe Skala.** Nur so lassen sie sich vergleichen. Der Raum, der
auffällt, steht vorn und trägt das Wort „fällt auf" im Kopf.

**Über dem Raster wählen Sie, was gezeichnet wird:**

| Reihe | Wo sie liegt |
|-------|--------------|
| Gemessen | auf der Temperaturachse, kräftig und in der Farbe des Raums |
| Sollwert | auf der Temperaturachse, gestrichelt |
| Außentemperatur | auf derselben Achse — so sehen Sie den Abstand zwischen drinnen und draußen |
| Ventilstellung | in einem eigenen Band unten, 0 bis 100 Prozent |

Die Ventilstellung steht bewusst nicht auf der Temperaturachse: Bei Werten zwischen 18 und
23 Grad wäre eine Prozentzahl dort eine Linie ohne Bedeutung.

Nach **Übernehmen** gilt die Auswahl für Ihr Konto — nicht für die anderen. Der gewählte
Zeitraum bleibt dabei erhalten.

**Die Kacheln lassen sich ziehen.** Fassen Sie eine an und schieben Sie sie an ihren Platz;
gespeichert wird sofort, ohne Nachfrage. Auch das gilt nur für Ihr Konto. Sobald Sie einmal
selbst geordnet haben, schiebt die Anwendung Ihnen keinen Ausreißer mehr nach vorn.

Unter der Kachel steht die Heizdauer im Zeitraum. Fehlten an einzelnen Tagen die Messungen,
steht das dabei — dann ist die Summe eine Teilsumme.

Ein Klick auf den Namen führt in das Raumdetail, und zwar mit demselben Zeitraum.

### Heizbedarf gegen Heizdauer

Das Streudiagramm trägt jeden Tag als Punkt ein: waagerecht, wie viel Heizbedarf das Wetter
erzeugt hat, senkrecht, wie lange geheizt wurde.

Liegen die Punkte ungefähr auf einer steigenden Linie, folgt die Heizung dem Wetter. Ein
Punkt weit oben bei geringem Heizbedarf ist ein Tag, an dem lange geheizt wurde, obwohl es
draußen mild war. Das ist ein Anlass hinzusehen, keine Diagnose.

Ohne Wetterquelle bleibt das Diagramm leer und sagt, warum.

### Abrechnungsjahr

Der Bereich unter den Kacheln bleibt leer, solange keine Abrechnungsperiode erfasst ist.
Dort steht dann eine Erklärung und keine Null: Eine Zahl ohne Grundlage wäre schlimmer als
gar keine.

### Aktualisieren

**Werte aktualisieren** holt die Kacheln neu, ohne die Seite neu zu laden. Die Anwendung
fragt dabei keine Thermostate ab — sie zeigt, was der laufende Messbetrieb aufgezeichnet
hat. Wer den augenblicklichen Stand eines Geräts sehen will, findet ihn unter **Geräte**.

## Objekte, Einheiten und Räume

Bevor gemessen werden kann, braucht die Anwendung die Orte. Sie sind in vier Ebenen
geordnet, und eine davon dürfen Sie überspringen.

| Ebene | Was das ist |
|-------|-------------|
| **Objekt** | Ihr Haus, Ihre Wohnung, Ihre Ferienwohnung. |
| **Gebäude** | Nur nötig, wenn ein Objekt aus mehreren Häusern besteht. |
| **Einheit** | Die Wohnung, auf die sich eine Abrechnung bezieht. |
| **Raum** | Küche, Bad, Wohnzimmer — dort hängen später die Thermostate. |

**Der übliche Weg** ist Objekt → Einheit → Raum. Das Gebäude bleibt leer, und niemand
fragt danach.

### Das erste Objekt

Unter **Objekte → Objekt anlegen**. Zeitzone und Währung sind bereits mit dem gefüllt, was
in den Einstellungen steht — wer nur ein Objekt führt, muss dort nichts ändern.

Beides gehört zum Ort und nicht zur Installation: Eine Ferienwohnung im Ausland rechnet in
einer anderen Währung ab, und ihre Messwerte gehören in ihre Zeitzone.

### Einheiten und Räume

Unter **Struktur** steht je Einheit eine Kachel: ihr Gebäude, ihre Lage und die Zahl ihrer
Räume. Ein Klick führt auf die Einheit; erst dort stehen die Räume, ihre Reihenfolge und
die Handlungen an Einheit und Räumen.

Die **Gebäude** haben eine eigene Seite, erreichbar über die Reihe unter dem Titel. Diese
Ebene ist überspringbar — wer eine einzelne Wohnung führt, kommt nie dorthin.

Ein Raum bekommt einen Namen, eine Farbe und ein Zeichen. Beides ist eine feste Auswahl —
eine frei gewählte Farbe träfe die Gestaltungslinie nicht und hielte im dunklen
Erscheinungsbild den Kontrast nicht. **Die Farbe ordnet, der Name benennt:** Wer Farben
nicht unterscheiden kann, verliert nichts.

### Reihenfolge

Räume lassen sich mit der Maus in die gewünschte Reihenfolge ziehen. Sie wird sofort
gespeichert; es gibt keine Schaltfläche dafür.

Ohne JavaScript bleibt die Liste in der gespeicherten Reihenfolge stehen und ist
vollständig lesbar — nur eben nicht sortierbar.

### Entfernen und Deaktivieren

**Entfernt werden kann nur, woran nichts hängt.** Sonst sagt die Anwendung, was hängt —
„3 Einheiten, 12 Räume" — und bietet stattdessen **Deaktivieren** an.

Ein deaktivierter Raum:

- verschwindet aus der aktuellen Ansicht,
- bleibt in Auswertungen vergangener Zeiträume vollständig sichtbar,
- lässt sich jederzeit wieder einschalten.

Das ist keine Bequemlichkeit, sondern der Kern: Ein gelöschter Raum machte jede Auswertung
unlesbar, die ihn enthält. Deshalb weist auch die Datenbank selbst das Löschen ab, nicht
nur die Oberfläche.

### Mehrere Objekte

Ab dem zweiten Objekt erscheint oben in der Seitenleiste ein Umschalter. Alles, was Sie
darunter sehen, bezieht sich auf das gewählte Objekt.

Wer genau ein Objekt führt, sieht den Umschalter nie — der Normalfall soll nicht mit einer
Auswahl belastet werden, bei der es nichts zu wählen gibt.

## Verbindungen zu den Anlagen

Zu finden unter **Verbindungen**, nur für Verwalter. Eine Verbindung ist der Zugang zu
einer Anlage im Haus: Adresse, Benutzername, Kennwort.

Mehrere Verbindungen je Objekt sind der Normalfall. Ein Haus mit zwei Anlagen bekommt zwei
Zugänge; Sie brauchen dafür keine zweite Installation.

### Eine Verbindung anlegen

**Verbindung anlegen** öffnet das Formular:

| Feld | Was hineingehört |
|------|------------------|
| Bezeichnung | Ein Name, unter dem Sie die Anlage wiedererkennen — „Box im Keller". |
| Anbieter | Welche Art von Anlage es ist. |
| Adresse | Vollständig mit Verfahren, etwa `http://192.168.178.1`. |
| Benutzername | Das Konto, das Sie auf der Anlage für die Anwendung angelegt haben. |
| Kennwort | Das zugehörige Kennwort. Es wird verschlüsselt abgelegt. |
| Eigenes Abfrageintervall | Nur, wenn diese eine Anlage anders behandelt werden soll als alle übrigen. Leer lassen, damit die Einstellung der Anwendung gilt. |
| Wird abgefragt | Abgeschaltet bleibt die Verbindung stehen, wird aber nicht angesprochen. |

> **Die Anlage gehört nicht ins Internet.** Erreicht wird sie über Ihr Heimnetz. Läuft die
> Anwendung woanders — auf einem Mietserver etwa —, führt der Weg über einen Tunnel und
> nicht über eine Portfreigabe.

Wie das Konto auf einer FRITZ!Box angelegt wird, steht in der
[Referenz](referenz.md#fritz-einrichtung).

### Eine Verbindung prüfen

**Verbindung prüfen** spricht die Anlage sofort an; die Seite bleibt dabei stehen. Die
Antwort ist eine von vieren:

| Antwort | Was zu tun ist |
|---------|----------------|
| Verbunden | Nichts. Dabei stehen die Fassung der Firmware und die Zahl der gefundenen Geräte. |
| Anmeldung abgelehnt | Benutzername oder Kennwort stimmen nicht. |
| Nicht erreichbar | Die Adresse stimmt nicht, oder die Anlage läuft nicht. |
| Zeitüberschreitung | Die Anlage hat zu lange gebraucht. Später noch einmal versuchen. |

Ein pauschales „fehlgeschlagen" bekommen Sie nicht. Sie sollen nicht raten müssen, ob Sie
die Adresse oder das Kennwort korrigieren.

### Kennwort ändern

Beim Bearbeiten ist das Kennwortfeld leer — das gespeicherte Kennwort steht in keiner
Seite. **Leer lassen heißt: unverändert.** Nur was Sie hineinschreiben, ersetzt das alte.

### Wenn eine Verbindung gestört ist

Scheitern mehrere Versuche hintereinander, gilt die Verbindung als **gestört** und wird
nicht weiter abgefragt. Das ist Absicht: Sonst liefe die Anwendung stundenlang gegen eine
ausgeschaltete Anlage und füllte das Protokoll mit Meldungen, die die wichtigen verdecken.

Nachdem Sie die Ursache behoben haben, drücken Sie **Wieder freigeben**. Die Verbindung
steht danach auf *ungeprüft* und nicht auf *in Ordnung* — behauptet würde sonst etwas, das
niemand nachgesehen hat. Mit **Verbindung prüfen** stellen Sie fest, ob es wieder geht.

Wie viele Fehlschläge dafür nötig sind, wie oft wiederholt wird und wie lange dazwischen
gewartet wird, stellen Sie unter **Einstellungen** in der Gruppe *Verbindungen* ein.

## Geräte

Zu finden unter **Geräte**, nur für Verwalter. Hier stehen die Thermostate, Schalter und
Sensoren, die Sie übernommen haben.

### Geräte suchen und übernehmen

An jeder Verbindung führt **Geräte suchen** zu einer Liste dessen, was die Anlage kennt.
Die Suche legt nichts an — sie zeigt nur.

Kreuzen Sie an, was Sie führen wollen, und wählen Sie gleich daneben den Raum. Beides in
einem Schritt: Auf jede Übernahme eine zweite Runde Zuordnung folgen zu lassen, wäre
doppelte Arbeit für dieselbe Entscheidung. **Ausgewählte übernehmen** legt sie an.

Was Sie nicht ankreuzen, bleibt liegen und lässt sich später jederzeit nachholen. Bereits
übernommene Geräte stehen weiter in der Liste, sind aber nicht noch einmal auswählbar —
zweimal suchen erzeugt also keine Dubletten.

Meldet ein Gerät nichts, womit die Anwendung etwas anfangen kann, steht das dabei.
Übernehmen können Sie es trotzdem.

### Umbenennen und zuordnen

**Bearbeiten** gibt einem Gerät einen eigenen Namen, ordnet es einem Raum zu oder schaltet
es ab. Ein hier vergebener Name bleibt stehen, auch wenn das Gerät an der Anlage später
anders heißt.

Ein **Raumwechsel gilt ab jetzt**. Bereits aufgezeichnete Werte bleiben dem Raum zugeordnet,
in dem sie entstanden sind — sonst verschöbe ein Umzug rückwirkend jede Auswertung.

Ein **abgeschaltetes Gerät** wird nicht mehr abgefragt und nicht mehr gesteuert. Seine
Daten bleiben vollständig; einschalten können Sie es jederzeit wieder.

Ein Gerät muss keinem Raum gehören. In der Liste steht dann **Ohne Raum**, und über den
Filter finden Sie alle, die noch niemandem zugeordnet sind.

### Woher die Raumtemperatur kommt

Viele Geräte messen Temperatur, aber nicht gleich gut. Ein Fühler an der Wand misst die
Raumluft, ein Regler am Heizkörper misst nah an der Wärme, eine Steckdose misst, was um sie
herum ist. Unter **Für die Raumtemperatur** steht deshalb an jedem Gerät ein Rang:

| Rang | Bedeutung | Vorgabe für |
|------|-----------|-------------|
| Raumfühler | misst die Raumluft | Sensoren, etwa ein Wandthermostat |
| Heizkörperregler | misst am Heizkörper | Thermostate am Ventil |
| Sonstiges | misst nebenbei | Steckdosen, Schalter und alles andere |
| Nicht verwenden | zählt nie zum Raum | — |

**Es zählt der beste Rang, der im Raum gerade misst.** Mehrere Geräte im selben Rang werden
gemittelt. Fällt der Wandfühler aus, etwa mit leerer Batterie, übernimmt der Regler; die
Raumansicht nennt, woher der Wert gerade kommt. Ohne Auswahl gilt die Vorgabe der Geräteart.
Wer seine Steckdose bewusst als Fühler nutzt, stellt sie auf „Raumfühler".

**Das Gerät misst in jedem Fall weiter.** Der Rang entscheidet nur, ob sein Wert in die
Temperatur des Raums eingeht: in Kacheln, Raumansicht, Verlauf der Übersicht, Tageswerte und
Auswertung. Seine eigene Messreihe bleibt, und die Heizdauer kommt immer vom Regler selbst.

### Abgleichen

**Geräte abgleichen** an der Verbindung vergleicht den Bestand mit dem, was die Anlage
meldet. Der Bericht nennt vier Fälle:

| Fall | Was Sie tun können |
|------|--------------------|
| Neu gefunden | Über die Geräteauswahl übernehmen. |
| Nicht mehr gemeldet | Nachsehen, ob das Gerät noch da ist. Abschalten, wenn nicht. Die Messwerte bleiben in jedem Fall. |
| An der Anlage umbenannt | Den Namen übernehmen — oder den eigenen behalten. |
| Fähigkeiten geändert | Nichts. Das ist bereits übernommen und steht im Protokoll. |

**Gelöscht wird nie.** Ein Gerät, das nicht mehr gemeldet wird, kann leere Batterien haben,
getauscht oder abgemeldet worden sein. Von außen sieht das alles gleich aus, und beim
ersten Fall nähme ein Löschen eine Messreihe mit.

Dasselbe geht auf der Konsole, etwa für einen nächtlichen Lauf:

```bash
php bin/console app:devices:sync
```

### Was ein Gerät gerade meldet

Ein Klick auf den Namen öffnet das Gerät. Dort stehen alle Stammdaten, die Fähigkeiten und
der Zeitpunkt des letzten Kontakts — und eine Schaltfläche **Werte abrufen**.

Der Abruf fragt die Anlage in diesem Augenblick. Er wird nicht gespeichert: Was Sie sehen,
ist eine Momentaufnahme, keine Messung. Deshalb steht an jedem Abruf, wann er stattgefunden
hat.

**Sie sehen nur, was das Gerät wirklich meldet.** Ein Thermostat ohne Ventilrückmeldung hat
keine Zeile für das Ventil — keine Null, keinen Strich. Eine Null hieße „Ventil zu", und
das hat niemand gesagt. Ist die Anlage nicht erreichbar, steht das da; ein alter Wert wird
nicht als aktueller ausgegeben.

### Ein Raum mit mehreren Thermostaten

Über den Raum eines Geräts kommen Sie zur Raumansicht. Sie zeigt jedes Gerät des Raums
einzeln und darüber:

- die **mittlere gemessene Temperatur** des Raums, aus dem besten Rang, der gerade misst, und
  darunter, woher sie kommt (siehe [Woher die Raumtemperatur kommt](#woher-die-raumtemperatur-kommt)),
- die **Sollwerte einzeln** — sie werden nicht gemittelt.

Zwei Thermostate mit 18 und 22 Grad ergeben keinen Raum mit 20 Grad Soll. Sie ergeben einen
Raum, der gegen sich selbst heizt; die Ansicht sagt das ausdrücklich.

## Messwerte

Sobald eine Verbindung steht und Geräte übernommen sind, misst die Anwendung von selbst.
Sie fragt jede Verbindung in ihrem Intervall ab und schreibt, was die Geräte melden.

**Es wird nur geschrieben, was gemeldet wurde.** Fehlt ein Wert, entsteht keine Zeile —
keine Null, keine Wiederholung des letzten Werts. Eine Lücke in einer Auswertung ist eine
ehrliche Auskunft; eine erfundene Zahl ist keine.

**Ein geschriebener Wert bleibt, wie er ist.** Er wird nie geändert und nie überschrieben.

**Ein Umzug ändert die Vergangenheit nicht.** Die Anwendung merkt sich, in welchem Raum ein
Gerät wann hing. Eine Auswertung des letzten Winters bleibt darum richtig, auch wenn das
Thermostat inzwischen woanders hängt.

### Wie oft gemessen wird

Unter **Einstellungen → Verbindungen** wählen Sie das Intervall. Zu jeder Wahl steht dabei,
welche Datenmenge sie im Jahr erzeugt — der Minutentakt schreibt das Sechzigfache des
Stundentakts. Eine einzelne Verbindung darf davon abweichen; das tragen Sie bei der
Verbindung selbst ein.

### Von Hand abfragen

Für den ersten Lauf oder zur Fehlersuche:

```bash
php bin/console app:poll
```

Er fragt die fälligen Verbindungen ab und sagt je Verbindung, wie viele Werte von wie vielen
Geräten geschrieben wurden. Mit `--force` fragt er auch Verbindungen ab, die noch nicht
fällig sind.

Scheitert eine von mehreren Verbindungen, steht das als solches da — „1 von 3" und nicht
„fertig".

## Heizzeiten

Unter **Heizzeiten** steht für jeden Tag und jeden Raum, wann geheizt wurde. Die Zeitleiste
zeigt den Tag von Mitternacht bis Mitternacht; die Marken stehen für 0, 6, 12 und 18 Uhr.
Darunter stehen die Zeiträume einzeln, darüber die Summe des Tages.

### Woher die Zeiträume kommen

Die Anwendung misst Punkte, keine Zeiträume — sie leitet die Zeiträume ab. Wie, hängt davon
ab, was Ihre Geräte melden:

| Erkannt über | Was das heißt |
|--------------|---------------|
| **Gemeldeter Heizzustand** | Das Gerät sagt selbst, dass es heizt. Der stärkste Beleg. |
| **Ventilstellung** | Das Ventil war weiter offen als die eingestellte Schwelle. |
| **Ist und Soll** | Der Regler lag spürbar unter seinem Sollwert und hat deshalb geöffnet, oder er hat vor einem Schaltpunkt vorgeheizt. Eine begründete Annahme, keine Messung, und eher zu wenig: Hält er den Sollwert mit teilweise offenem Ventil, zählt das nicht. |

**Die Stufe steht an jedem Zeitraum.** Ein Zeitraum aus „Ist und Soll" ist schwächer belegt
als einer aus einer Zustandsmeldung — und das soll man sehen, bevor man daraus etwas
schließt.

### Datenlücken

Fällt eine Abfrage aus, fehlen Werte. Kleine Lücken überbrückt die Anwendung; große beenden
den Zeitraum mit dem Vermerk **Datenlücke**. Ein durchgehender Zeitraum über eine
achtstündige Lücke wäre eine Behauptung über eine Zeit, für die nichts vorliegt.

### Was Sie einstellen können

Unter **Einstellungen → Heizintervalle**:

- **Schwelle der Ventilöffnung** — ab wann ein Ventil als offen gilt
- **Hysterese** — wie weit die Temperatur unter dem Sollwert liegen muss
- **Mindestdauer** — kürzere Zeiträume werden verworfen
- **Grenze der Datenlücke** — ab wann ein Zeitraum als unterbrochen endet

Nach einer Änderung stehen die alten Zeiträume noch nach dem alten Verfahren da. Neu
gerechnet wird auf der Konsole:

```bash
php bin/console app:intervals:rebuild --from=2026-01-01 --to=2026-01-31
```

Die Rohdaten bleiben dabei unangetastet; die Zeiträume entstehen aus ihnen neu. Steht oben
auf der Seite eine Warnung über ein älteres Verfahren, ist genau das gemeint.

## Auswertung

Unter **Auswertung** stehen die Kennzahlen aller Räume über einen Zeitraum — und daneben,
wie sie sich gegenüber dem Vorzeitraum verändert haben.

### Den Zeitraum wählen

Oben wählen Sie einen vorgegebenen Zeitraum oder tragen Beginn und Ende selbst ein. Die
Wahl steht danach in der Adresszeile: Sie können den Verweis kopieren und weitergeben, und
er zeigt dasselbe Ergebnis.

Zu jedem Zeitraum gehört ein Vorzeitraum, mit dem verglichen wird. Er ist nicht einfach
„gleich lang davor", sondern fachlich passend: Zum letzten Monat gehört der Monat davor,
zum laufenden Monat dasselbe Stück des Vormonats, zum laufenden Jahr dasselbe Stück des
Vorjahres.

### Die Zahlen lesen

| Spalte | Bedeutung |
|--------|-----------|
| Gemessen | Mittlere gemessene Temperatur des Raums im Zeitraum |
| Soll | Mittlerer eingestellter Sollwert |
| Abweichung | Wie weit die gemessene Temperatur im Mittel unter oder über dem Sollwert lag |
| Heizdauer | Zeit, in der im Raum geheizt wurde, auf den Zeitraum beschnitten; heizen mehrere Geräte gleichzeitig, zählt die Zeit einmal |
| Abdeckung | An wie vielen Tagen des Zeitraums gemessen wurde |

**Achten Sie auf die Abdeckung.** Steht dort **Dünn belegt**, stammt die Zahl aus wenigen
Tagen. Sie ist deshalb nicht falsch — sie beschreibt aber nur die Tage, an denen gemessen
wurde. Fehlende Tage werden nicht ergänzt.

**Steht am Vergleich „Ungleich belegt"**, sind die beiden Zeiträume unterschiedlich gut
belegt. Dann sagt die Prozentzahl wenig: Sie vergleicht einen vollständigen Zeitraum mit
einem lückenhaften.

Unter der Kopfzeile steht die **Datengrundlage**: „Verdichtete Tageskennzahlen" bei ganzen
Tagen, „Rohdaten" bei angebrochenen. Die Zahlen sind dieselben; der Weg dorthin ist ein
anderer.

## Ein einzelner Raum

Ein Klick auf eine Raumkachel der Übersicht führt auf die Seite dieses Raums. Sie hat drei
Teile, zwischen denen die Reihe unter dem Titel wechselt:

| Seite | Was dort steht |
|-------|----------------|
| **Zustand** | wie es gerade ist: Temperatur, Sollwert, laufende Abweichung, Zeitplan und die Geräte |
| **Verlauf und Kennzahlen** | wie es war: Zeitraumwahl, Verlauf, Zahlen und Heizintervalle |
| **Abrechnung** | was der Abrechner für diesen Raum ausweist |

**Der Zustand:** die zuletzt gemessene Temperatur, der Sollwert je Gerät, ob geheizt wird
und wann der Wert entstanden ist. Dazu eine laufende Abweichung, der geltende Zeitplan und
die Geräte des Raums mit Batteriestand, Ventilstellung, Fensterzustand und letztem Kontakt —
je Gerät nur das, was es meldet. Ein Fensterkontakt steht dort als eigenes Gerät mit „offen"
oder „zu" und seiner Batterie. Der Wechsel steht im Verlauf mit dem Zeitpunkt, den die Box
meldet, nicht erst mit der nächsten Abfrage.

**Der Verlauf.** Die durchgezogene Linie ist die gemessene Temperatur, die
zurückgenommene der Sollwert; die hinterlegten Flächen sind die Heizintervalle. So sehen
Sie, wann die Heizung lief und was sie bewirkt hat.

- Hängen mehrere Thermostate im Raum, hat jedes eine eigene Linie mit eigenem Strichmuster.
- **Eine Lücke in der Linie ist eine Lücke in den Daten.** Dort wurde nicht gemessen.
- Unter „Werte des Verlaufs als Tabelle" stehen dieselben Zahlen zum Nachlesen.
- Über der Zeichnung steht, wie fein sie ist: einzelne Messpunkte, stündliche Mittel oder
  Tageswerte. Das hängt am gewählten Zeitraum.

**Darunter die Zahlen** des gewählten Zeitraums und die Liste der Heizintervalle mit Dauer
und Erkennungsstufe.

Die **Zeitraumwahl gilt nur für diese Seite**. Zustand und Abrechnung hängen nicht an einem
Zeitraum und werden beim Wechsel auch nicht neu geladen.

**Der Vorjahresvergleich** stellt denselben Zeitraum ein Jahr zuvor daneben, mit Außentemperatur
und Heizgradtagen, wenn für beide Zeiträume Wetterwerte vorliegen. Die Außentemperatur des
gewählten Zeitraums steht außerdem als eigene Linie im Verlauf.

## Mehrere Räume verstellen

Unter **Steuerung** verstellen Sie mehrere Räume in einem Zug — die Funktion, wegen der es
diese Anwendung gibt.

### So geht es

1. **Auswählen:** Räume ankreuzen oder eine Gruppe wählen.
2. **Aktion einstellen:** um einen Betrag verstellen oder einen gemeinsamen Wert setzen.
   Komfort- und Absenktemperatur sowie Betriebsart wirken nur bei Geräten, die das können —
   FRITZ!-Thermostate gehören nicht dazu.
3. **Vorschau anzeigen.** Dort steht je Gerät, was gerade eingestellt ist und was daraus
   werden soll.
4. **Bestätigen.** Erst dann wird etwas gesendet.

**„Um einen Betrag verstellen" heißt: je Raum.** Stehen Wohnzimmer auf 21, Küche auf 19 und
Bad auf 22, macht „+1" daraus 22, 20 und 23 — und nicht dreimal denselben Wert. Wollen Sie
das, nehmen Sie „Gemeinsame Solltemperatur".

### Was in der Vorschau steht

- **Grenze des Geräts:** Der Wert wäre über das hinausgegangen, was das Thermostat kann. Es
  bleibt beim Höchst- oder Tiefstwert — und Sie sehen es, bevor Sie drücken.
- **Auf die Schrittweite gelegt:** Das Gerät regelt in halben Grad; der Wert wurde auf den
  nächsten Schritt gelegt.
- **Nicht ausgeführt:** Diese Geräte bleiben außen vor. Der Grund steht dabei — etwa, dass
  das Gerät seine Solltemperatur nicht setzen kann oder gerade nicht antwortet.

### Gruppen

Unter **Gruppen** legen Sie eigene Zusammenstellungen an, etwa „Erdgeschoss".

**Ein Raum in der Gruppe folgt dem Raum:** Hängen Sie später ein weiteres Thermostat in
diesen Raum, ist es automatisch dabei. Ein einzeln aufgezähltes Gerät bleibt dagegen, was es
ist.

Diese Gruppen gehören der Anwendung. Mit Gruppen, die Sie in der Oberfläche Ihrer Anlage
angelegt haben, haben sie nichts zu tun.

### Das Ergebnis

Nach dem Bestätigen sehen Sie, was aus jedem Gerät geworden ist — und solange die Aktion
läuft, aktualisiert sich die Anzeige von selbst. **Ist ein Gerät fehlgeschlagen, steht das
dort**, auch wenn die übrigen geklappt haben.

## Verlauf und Rücknahme

Unter **Verlauf** steht jede Steueraktion: wann, wer, was — und was daraus wurde. Ein Klick
auf den Zeitpunkt öffnet die Einzelheiten mit einer Zeile je Gerät: der Wert vorher, der
Wert nachher, das Ergebnis und bei einem Fehlschlag der Grund.

**Der Verlauf lässt sich nicht löschen.** Das ist Absicht: Er beantwortet später die Frage,
warum sich das Heizverhalten verändert hat — etwa, wenn eine Abrechnung höher ausfällt als
erwartet.

### Eine Aktion zurücknehmen

Auf der Seite einer Aktion steht die **Rücknahme**, sofern sie möglich ist. Sie stellt die
Werte wieder her, die vor der Aktion galten.

Möglich ist sie nur:

- **innerhalb von 24 Stunden** (einstellbar unter **Einstellungen → Steuerung**),
- **für Geräte mit gesichertem Vorzustand.** Konnte die Anwendung den Wert vor der Aktion
  nicht lesen, bleibt das Gerät außen vor — mit Angabe des Grundes. Auf einen geratenen Wert
  zurückzustellen wäre schlimmer als gar nicht.

**Steht in der Vorschau eine Warnung**, hat sich der Wert seit der Aktion geändert: Ein
Zeitplan, eine zweite Aktion oder ein Handgriff am Thermostat hat eingegriffen. Die
Rücknahme überschreibt das — entscheiden Sie, ob Sie das wollen.

Die Rücknahme ist eine **eigene Aktion**. Die ursprüngliche bleibt im Verlauf stehen. Eine
Rücknahme selbst lässt sich nicht zurücknehmen; führen Sie stattdessen die ursprüngliche
Aktion erneut aus.

## Urlaub und Auszeit

Unter **Steuerung → Auszeiten** legen Sie fest, dass die Wohnung für eine Weile anders
heizt und danach von selbst zurückkehrt.

- **Urlaub:** Beginn, Ende und eine feste Temperatur. Eigene Zeitpläne des Heizmonitors auf
  den gewählten Geräten ruhen so lange.
- **Vorübergehende Änderung:** beginnt sofort, endet nach einer Dauer, zu einem Zeitpunkt
  oder „morgen früh". Zeitpläne laufen weiter.

Gewählt wird wie in der Steuerung: Zimmer, Gruppen und — aufgeklappt — einzelne Geräte.
Angeboten werden nur Geräte, die eine Temperatur annehmen; eine Steckdose steht dort nicht.

### Der Urlaub in der FRITZ!Box

**Ab FRITZ!OS 8.20 steht der Urlaub als Urlaubszeitraum in der Box**, an jedem Thermostat,
das ihn annimmt. Der eigene Heizplan der Box hält sich dann daran, und in der Oberfläche der
Box ist er als Urlaub zu sehen. Nach dem Ende trägt der Heizmonitor ihn wieder aus.

- **Volle Stunden.** Die Box führt Urlaubszeiträume stundenweise. Der Beginn rückt auf die
  nächste volle Stunde, das Ende auf die volle Stunde davor — wer um 18:30 Uhr zurückkommt,
  findet die Wohnung ab 18 Uhr im Heizplan der Box.
- **Höchstens vier Zeiträume je Thermostat** und **eine Urlaubstemperatur** für alle. Steht
  in der Box schon ein eigener Urlaub mit einer anderen Temperatur, wird nichts überschrieben.
- **Das Recht „FRITZ!Box Einstellungen".** Der Benutzer, mit dem sich der Heizmonitor
  anmeldet, braucht es für Urlaubszeiträume; das Recht „Smart Home" allein reicht nicht. Die
  Abwägung steht in der [FRITZ!-Anleitung](fritzbox.md#das-recht-fritzbox-einstellungen).

Wo der Zeitraum nicht eingetragen werden konnte, steht ein Hinweis an der Auszeit, und der
Grund steht im **Verlauf** bei der Aktion. Fehlt das Recht, steht es dort genau so. Der Urlaub
hält trotzdem, weil der Heizmonitor den Wert nachsetzt.

**Geräte ohne Solltemperatur zählen nicht mit.** Wählen Sie einen Raum, gilt die Auszeit für
alles darin, das eine Temperatur annimmt. Eine Steckdose oder ein Wandthermostat im selben Raum
wird weder verstellt noch als ausgelassen gemeldet. Der Hinweis „Nicht alle gewählten Geräte
wurden verstellt" betrifft nur Geräte, die eigentlich einen Wert annehmen, etwa abgeschaltete
oder nicht erreichbare.

### Der Wert wird gehalten

**Die Box hat einen eigenen Heizplan.** Ohne Urlaubszeitraum setzt sie einen von außen
gesetzten Sollwert am nächsten Schaltpunkt zurück. Der Heizmonitor sieht deshalb während
jeder Auszeit regelmäßig nach — alle zehn Minuten, einstellbar unter **Einstellungen →
Steuerung** — und sendet den Wert erneut, wo er nicht mehr stimmt. Im Verlauf steht das als
Aktion „Nachgesetzt: …".

Das gilt auch für einen Handgriff am Thermostat: Wer während einer Auszeit am Rad dreht,
findet nach spätestens zehn Minuten wieder den Wert der Auszeit. Soll das nicht so sein,
beenden Sie die Auszeit vorher.

### Das Ende

Zum Ende stellt der Heizmonitor die Werte von vorher wieder her. Scheitert das, sendet er
erneut, mit wachsendem Abstand und höchstens fünfmal (einstellbar). Danach steht ein
Hinweis an der Auszeit, bis jemand ihn zur Kenntnis nimmt.

Ein Ende in der Vergangenheit lässt sich nicht eintragen. War der Heizmonitor während des
ganzen Zeitraums nicht in Betrieb, wird die Auszeit nicht nachgeholt: Sie verstellt dann
nichts mehr.

## Bestand, Aufbewahrung und Löschung

Messwerte häufen sich schnell an: zwanzig Geräte im Fünf-Minuten-Takt schreiben im Jahr
etwa zwölf Millionen Zeilen. Damit daraus keine unbeherrschbare Datenbank wird, verdichtet
die Anwendung jede Nacht — und darf alte Rohdaten irgendwann löschen, ohne dass eine
Auswertung verlorengeht.

### Was verdichtet wird

Jede Nacht entstehen für den Vortag Kennzahlen, je Gerät und je Raum: Mittel, Minimum,
Maximum und Median der gemessenen Temperatur, das Mittel des Sollwerts, wie lange es über
und wie lange unter Soll war, die mittlere Ventilöffnung — und aus wie vielen Messpunkten
das alles entstanden ist.

**Diese Zahl gehört dazu.** Ein Tagesmittel aus zwölf Messpunkten ist etwas anderes als
eines aus 288, und ohne die Zahl sähen Sie den Unterschied nie.

Aus den Tageswerten entstehen die Monatswerte. Der Tag beginnt und endet dabei in der
Zeitzone Ihres Objekts, nicht in der Weltzeit — sonst schnitte ein Tageswert im Sommer um
zwei Uhr nachts ab.

### Der Bestand

Unter **Bestand** sehen Sie für das gewählte Objekt:

| Angabe | Bedeutung |
|--------|-----------|
| Messwerte | Wie viele Rohdaten für dieses Objekt vorliegen. |
| Belegter Platz | Was die Messwerttabelle samt Indizes belegt — über alle Objekte zusammen. |
| Ältester und jüngster Messwert | Wie weit der Bestand zurückreicht. |
| Zuletzt verdichtet | Wann der nächtliche Lauf zuletzt etwas geschrieben hat. |
| Nächster Löschlauf | Wann als Nächstes abgelaufene Rohdaten entfernt werden. |

**Steht dort eine Warnung, dass die letzte Verdichtung über einen Tag zurückliegt, sehen
Sie nach.** Meist läuft dann der Verbraucher der Warteschlange nicht. Solange nicht
verdichtet wird, entstehen keine Kennzahlen — und der Löschlauf rührt vorsichtshalber
nichts an.

### Die Aufbewahrungsfrist

Wie lange Rohdaten aufbewahrt werden, steht unter **Einstellungen** und gilt für die ganze
Anwendung. Ein einzelnes Objekt darf davon abweichen: Beim Bearbeiten des Objekts wählen
Sie ein Jahr, zwei, fünf, zehn Jahre oder unbegrenzt.

**Die Frist gilt nur für Messwerte.** Tages- und Monatskennzahlen bleiben, ebenso alles,
was später daraus entsteht. Ein Vergleich über mehrere Jahre ist deshalb auch dann noch
möglich, wenn die Rohdaten von damals längst gelöscht sind.

### Das Löschen

Gelöscht wird nie beim Ansehen einer Seite und nie durch einen Klick, sondern durch einen
eigenen Befehl — nachts von selbst oder von Hand:

```bash
php bin/console app:measurements:prune --dry-run
php bin/console app:measurements:prune
```

Der erste Aufruf nennt nur die Zahl und rührt nichts an. Der zweite löscht.

**Der Befehl weigert sich, wenn für einen Tag im betroffenen Zeitraum die Verdichtung
fehlt.** Er nennt dann, wie viele Tage es sind. Holen Sie die Verdichtung nach, dann läuft
er:

```bash
php bin/console app:aggregate --from=2026-01-01 --to=2026-01-31
```

Ohne Angabe verdichtet der Befehl den Vortag. Ein Zeitraum darf beliebig oft nachgerechnet
werden: Zweimal derselbe Tag ergibt dasselbe Ergebnis und keine zweite Zeile.

## Abrechnungen einlesen

Eine Heizkostenabrechnung kommt als PDF — oder auf Papier. Der Heizmonitor liest sie, legt
sie ab und legt Ihnen jede erkannte Angabe einzeln zur Prüfung vor. **Wirksam wird davon
nichts, bevor Sie es bestätigt haben.**

Der Weg hat drei Schritte, und zwischen ihnen steht ein Halt:

1. **Hochladen.** Das Original wird archiviert und ausgewertet.
2. **Prüfen.** Jede Angabe steht neben der Seite, auf der sie gefunden wurde. Sie
   bestätigen, korrigieren oder verwerfen sie.
3. **Übernehmen.** Erst hier entstehen Kostenposten.

### Hochladen

Unter *Abrechnungsdokumente* wählen Sie die Einheit, zu der die Abrechnung gehört, und die
Datei. Die Abrechnungsperiode können Sie gleich mitwählen oder später nachtragen — für das
Lesen wird sie nicht gebraucht, für die Übernahme schon.

### Eine Abrechnung auf Papier

Fotografieren Sie jede Seite ab und wählen Sie **alle Aufnahmen auf einmal** aus. Sie ergeben
einen Beleg mit einer Seite je Aufnahme, in der Reihenfolge ihrer Dateinamen — eine Kamera
zählt hoch, und diese Reihenfolge ist die Ihrer Abrechnung.

Der Text wird dann nicht gelesen, sondern **erkannt**. Das ist ein Unterschied, den Sie an
jedem Wert sehen: In der Prüfmaske trägt er die Marke *erkannt*. Eine Texterkennung
verwechselt 8 und 6, 1 und 7; prüfen Sie einen erkannten Wert deshalb gegen die Aufnahme,
die daneben steht.

**Was eine brauchbare Aufnahme ausmacht:** das Blatt flach und vollständig im Bild, gutes
Licht ohne Schlagschatten, von oben statt schräg. Liegt der rechte Rand im Schatten einer
Mappe, fehlt die Spalte mit den Beträgen — und was nicht im Bild ist, kann keine Erkennung
finden. Wenn Sie die Wahl haben: Ein Scan mit Texterkennung ist die bessere Vorlage.

**Die Erkennung läuft auf Ihrer eigenen Maschine.** Ihre Abrechnung nennt Namen, Anschrift
und Verbrauch Ihres Haushalts; sie wird an keinen Dienst geschickt.

Was abgewiesen wird, und warum:

| Fall | Grund |
|------|-------|
| Weder PDF noch Aufnahme | Geprüft wird der Inhalt, nicht die Endung. Eine Textdatei mit der Endung `.pdf` ist keine Abrechnung. |
| Zu groß oder zu viele Seiten | Ein übergroßes Dokument würde die Auswertung binden, statt gelesen zu werden. |
| Dieselbe Datei zum zweiten Mal | Zwei Sätze erkannter Werte über denselben Sachverhalt — niemand wüsste, welcher gilt. |
| Kein passender Auswerter | Für die Abrechnung eines anderen Hauses gibt es keinen Leser. Sie wird abgewiesen, statt geraten. |

**Der Name Ihrer Datei wird nicht als Pfad verwendet.** Im Archiv bekommt sie einen neu
vergebenen Namen; der ursprüngliche steht nur noch als Anzeige daneben. Das Archiv liegt
außerhalb des Webverzeichnisses und ist nur über die Anwendung erreichbar.

### Prüfen

**Eine Seite je Seite.** Die erste Seite des Dokuments zeigt seine Angaben, die
Zusammenfassung und die Übernahme; die Reihe unter dem Titel führt auf jede Seite des
Originals, auf der etwas gefunden wurde. Eine Seite ohne Fund steht nicht darin.

Die Prüfmaske selbst ist zweispaltig: links die Seite des Originals, rechts die Angaben, die
auf ihr gefunden wurden. Bestätigen, Korrigieren und Verwerfen führen auf dieselbe Seite
zurück — wer eine Zahl von sechs bestätigt, behält die restlichen fünf vor sich.

Je Angabe sehen Sie

- den **erkannten Wert** in gedeuteter Form (`1.100,75 EUR` wird zu `1100.75`),
- den **Rohtext**, in dem er gefunden wurde, im Wortlaut,
- die **Fundstelle** mit Seite und Zeile.

Drei Möglichkeiten stehen bereit:

- **Bestätigen** — der erkannte Wert gilt.
- **Korrigieren** — Ihr Wert gilt. **Der erkannte Wert wird nicht überschrieben.** Beide
  stehen später nebeneinander, zusammen mit dem Zeitpunkt und Ihrem Konto. Ohne das wäre
  nach zwei Jahren nicht mehr zu sagen, ob eine Zahl auf der Abrechnung steht oder jemand
  sie eingetragen hat.
- **Verwerfen** — die Angabe zählt nicht. Sie verschwindet nicht, sie gilt nur nicht.

Eine Korrektur, die nicht zur Art der Angabe passt, wird abgewiesen: Ein Betrag will eine
Zahl, ein Datum die Form `TT.MM.JJJJ`.

### Was nicht erkannt wurde

**Nicht erkannte Angaben bleiben leer.** Es wird nichts geschätzt, nichts hergeleitet und
nichts aus dem Vorjahr übernommen. „Nicht erkannt" ist eine Auskunft; ein Ersatzwert wäre
eine Behauptung.

Vier Angaben braucht die Anwendung, um eine Abrechnung überhaupt einzuordnen: Beginn und
Ende des Abrechnungszeitraums, Gesamtkosten und Vorauszahlungen. Fehlt eine davon, steht
sie hervorgehoben in der Zusammenfassung und lässt sich von Hand nachtragen. **Eine
nachgetragene Angabe trägt keine Fundstelle** — und das bleibt ihr auch später anzusehen.

Ein Abrechnungsformular ändert sich, ohne dass jemand Bescheid sagt. Deshalb ist
Vollständigkeit nicht das Ziel: Wichtig ist, dass nichts falsch Erkanntes unbemerkt
durchgeht.

### Übernehmen

Vor der Übernahme steht die Zusammenfassung: wie viele Angaben offen, bestätigt, korrigiert
und verworfen sind, und welche Pflichtangabe fehlt. **Übernommen wird erst, wenn über jede
Angabe entschieden ist** und keine Pflichtangabe fehlt. Solange etwas offen ist, bleibt die
Schaltfläche gesperrt und der Grund steht dabei.

Aus den bestätigten Beträgen für Grundkosten und Verbrauchskosten entstehen Kostenposten in
der zugeordneten Periode. Steht für eine der beiden Arten keine Kostenart bereit, entsteht
dieser Posten **nicht** — und das wird gesagt, statt es zu verschweigen. Legen Sie die
Kostenart an und lesen Sie das Dokument erneut.

Aus den Geräteblöcken entstehen zugleich **Erfassungsgeräte und Ablesungen**. Die
Gerätenummer beginnt dabei ein Gerät; was bis zur nächsten Nummer folgt — Raumname,
Heizkörperleistung, Verbrauchseinheiten —, gehört dazu.

Der Rest bleibt am Dokument stehen und ist dort abzulesen. **Aus der Summe der
Vorauszahlungen wird kein Abschlagssatz.** Die Abrechnung nennt eine Jahressumme, die
Anwendung führt den monatlichen Satz; aus dem einen das andere zu rechnen hieße, eine
Zahlung zu erfinden, die auf keinem Kontoauszug steht.

### Verwerfen und erneut lesen

Ein Dokument lässt sich **verworfen** — es gilt dann nicht mehr, bleibt aber archiviert.
**Erneut lesen** wertet das archivierte Original noch einmal aus, etwa wenn der Auswerter
inzwischen einen weiteren Jahrgang kennt; die bisher erkannten Werte werden dabei ersetzt.

Ein bereits übernommenes Dokument lässt sich weder verwerfen noch erneut lesen. An ihm
hängen Posten, denen sonst die Fundstelle unter den Füßen weggezogen würde.

### Von der Zahl zurück zur Seite

An jedem übernommenen Kostenposten steht, aus welcher Datei und von welcher Seite er
stammt, ob korrigiert wurde und von wem. Ein Klick führt zurück zur Prüfmaske und damit zum
Original. Ein Beleg, den man nicht aufschlagen kann, ist keiner.

## Erfassungsgeräte und Ablesungen

Unter **Erfassungsgeräte** stehen die Heizkostenverteiler und Zähler Ihrer Abrechnung,
geordnet nach den Räumen der Anwendung.

### Was ein Erfassungsgerät führt

Gerätenummer, Art, die Bezeichnung laut Abrechnung, Heizkörperleistung, Bewertungsfaktor —
und einen Zeitraum aus Einbau- und Ausbaudatum.

**Der Ausbautag zählt nicht mehr mit.** An ihm zählt bereits das Nachfolgegerät. Steht auf
Ihrer Abrechnung „01.12.2024–13.05.2025" und daneben „13.05.2025–heute", tragen Sie genau
diese Tage ein: Der Wechseltag steht an beiden Geräten und wird trotzdem nur einmal gezählt.

**Beide Enden dürfen leer bleiben.** Ohne Einbaudatum gilt das Gerät als seit jeher
eingebaut, ohne Ausbaudatum als weiterhin in Betrieb. Tragen Sie kein Datum ein, das auf
keiner Abrechnung steht.

### Einen Raum zuordnen

Beim Bearbeiten eines Geräts stehen unter **Passende Räume** Vorschläge nach
Namensähnlichkeit. Sie sind Vorschläge: Erst Ihr Klick setzt die Zuordnung. Das gilt auch
dann, wenn der Name genau übereinstimmt — zwei Bäder heißen beide „Bad".

Ein Gerät **ohne** Raum bleibt gültig. Es zählt weiter und erscheint gesammelt unter „ohne
Raumzuordnung"; es fehlt nur dort, wo Verbrauch und eigene Messung nebeneinanderstehen.

Ein Raum darf mehrere Geräte haben. Zwei Heizkörper sind zwei Geräte und eine Summe.

### Ablesungen

Zu jeder Abrechnungsperiode gehört eine Liste der Ablesungen: je Gerät der Verbrauch, dazu
Anfangs- und Endstand, sofern die Abrechnung sie nennt.

**Ein Schätzwert ist als solcher gekennzeichnet** — in der Zeile, in der Raumsumme und im
Raumdetail. Ein Sprung zwischen zwei Jahren erklärt sich häufig allein daraus.

Der **Verbrauch je Raum** steht nebenan unter **Verbrauch laut Abrechnung**. Wurde mitten in
der Periode getauscht, ist er die Summe beider Geräte, und das steht dabei. Wer nur das
aktuelle Gerät liest, sieht die halbe Wahrheit.

Weichen Anfangs- und Endstand vom ausgewiesenen Verbrauch ab, wird das gemeldet. Der
ausgewiesene Wert bleibt stehen — gegen ihn wird geprüft.

### Gerätewechsel eintragen

Unter **Gerätewechsel** halten Sie fest, welches Gerät welches ersetzt hat, an welchem Tag
und mit welchen Ständen es übergeben wurde. Endstand des alten und Anfangsstand des neuen
Geräts stehen nebeneinander und werden nicht verrechnet: Genau daran sehen Sie einen falsch
übertragenen Stand.

**Die Zeiträume der Geräte werden dabei nicht mitgesetzt.** Passen Ausbau- und Einbautag
nicht aneinander, meldet die Anwendung das als **Lücke** oder als **Überlappung**, mit der
Zahl der betroffenen Tage. Sie entscheidet nicht, welche der beiden Angaben falsch ist —
das können nur Sie mit der Abrechnung in der Hand.

Eine Lücke wird auch dann gemeldet, wenn kein Wechsel eingetragen ist; sie steht dann als
**vermutet** dabei. Eine Überlappung setzt einen eingetragenen Wechsel voraus: Ohne ihn ist
sie nicht von einem zweiten Heizkörper zu unterscheiden.

### Was nicht geschieht

Verbrauchseinheiten werden **nie** in Kilowattstunden oder Kubikmeter umgerechnet. Der
Zählwert eines Heizkostenverteilers ist eine gewichtete Verhältniszahl und keine
Energiemenge; eine Umrechnung müsste Faktoren raten, die die Anwendung nicht kennt.

## Verbrauchsvergleich

Unter **Verbrauchsvergleich** stehen Ihre Räume als Zeilen und Ihre Abrechnungsperioden als
Spalten. Das ist die Ansicht, für die es die Anwendung gibt: Ein Raum, dessen abgerechnete
Einheiten sich von einem Jahr aufs nächste verdoppeln, fällt hier auf.

### Was in der Tabelle steht

Je Zelle der abgerechnete Verbrauch, darunter derselbe Wert je 30 Tage. Rechts daneben der
letzte Wert, die Veränderung zur Vorperiode in Einheiten und in Prozent, das Mittel über
alle gemessenen Perioden und die Richtung.

**Sie können nach jeder Spalte sortieren** — auch nach einer einzelnen Periode. Sortieren
Sie nach Prozent, steht der auffälligste Raum oben. Die gewählte Reihenfolge steht in der
Adresszeile; Sie können den Verweis also weitergeben.

Unter der Tabelle summiert eine Zeile über alle Räume.

### Was die Zeichen bedeuten

- **nicht gemessen** — In dieser Periode war dem Raum kein Erfassungsgerät zugeordnet. Hier
  steht bewusst keine Null: Null hieße „nicht geheizt", und das steht nicht fest.
- **geschätzt** — Der Abrechner hat den Wert geschätzt statt abgelesen. Ein Sprung erklärt
  sich häufig allein daraus.
- **Gerätewechsel** — In dieser Periode wurde getauscht. Der Wert ist die Summe beider
  Geräte; ein Klick führt zur Gerätekette.
- **aus Schätzwert** — In diesen Prozentwert ist eine Schätzung eingegangen. Er sieht
  genauer aus, als seine Grundlage ist.

### Ungleich lange Perioden

Abrechnungsperioden sind selten gleich lang. **Die Länge steht deshalb in jedem
Spaltenkopf**: 313 Einheiten in elf Monaten gegen 643 in zwölf ist kein Vergleich, solange
sie nicht danebensteht.

Überschreitet der Unterschied die eingestellte Schwelle, erscheint über der Tabelle ein
Hinweis. Der Wert **je 30 Tage** steht ohnehin in jeder Zelle — als zweite Angabe und nicht
an Stelle des abgerechneten Werts. Das ist Absicht: Wenn Sie eine Abrechnung anfechten,
argumentieren Sie mit dem Wert, der auf ihr steht, nicht mit einem umgerechneten.

Die Schwelle ändern Sie unter **Einstellungen** bei `billing.period_length_tolerance`.

### Das Diagramm

Standardmäßig zeigt es Balken: je Raum eine Gruppe, je Periode ein Balken. Über die
Schaltflächen darüber schalten Sie auf den **Linienverlauf eines einzelnen Raums** um.

Ein schraffierter Balken beziehungsweise ein offener Punkt ist ein Schätzwert — die
Unterscheidung liegt in der Form und nicht nur in der Farbe. Wo nicht gemessen wurde, steht
kein Balken, und die Linie bricht ab: Eine durchgezogene Linie über eine nicht gemessene
Periode behauptete einen Verlauf, den niemand kennt.

### Was nicht geschieht

Verbrauchseinheiten werden nicht in Kilowattstunden, nicht in Kubikmeter und nicht in Geld
umgerechnet. Und die Anwendung stellt Ihren abgerechneten Verbrauch nicht gegen ihre eigene
Messung — diese Gegenüberstellung kommt mit einem späteren Schritt und wird dann als
Nebeneinander gebaut, nicht als Umrechnung.

## Messung gegen Abrechnung

Das ist die Ansicht, wegen der Sie diese Anwendung wahrscheinlich benutzen. Sie stellt Ihre
eigene Heizaktivität und den abgerechneten Verbrauch nebeneinander.

### Was Sie sehen

Je Raum zwei Zeilen:

```
Wohnzimmer
Heizaktivität       432 h    +8 %    (eigene Messung, Abdeckung 100 %)
Abgerechneter Verbrauch  641,65   +105 %   (Abrechnung 2024/2025)
Abstand der Veränderungsraten: 97 Prozentpunkte
Befund: deutlich abweichend
```

**Jede Reihe wird mit sich selbst verglichen, nie mit der anderen.** Die Aussage lautet
„meine Heizaktivität stieg um 8 %, der abgerechnete Verbrauch um 105 %". Sie lautet
ausdrücklich **nicht** „laut meiner Messung hätten es X Einheiten sein müssen" — eine solche
Zahl gibt es hier nicht, und das ist Absicht: Sie wäre das Erste, was ein Abrechner
angreift.

Der Abstand steht in **Prozentpunkten**. Er ist die Differenz zweier Prozentsätze und trägt
weder Stunden noch Verbrauchseinheiten.

### Was der Befund bedeutet

**unauffällig** — Die beiden Reihen haben sich ähnlich entwickelt. Das bestätigt die
Abrechnung nicht; es widerspricht ihr nur nicht.

**auffällig** und **deutlich abweichend** — Die Reihen laufen auseinander. Zu jedem Befund
stehen die möglichen harmlosen Erklärungen dabei: ein Schätzwert statt einer Ablesung, ein
Gerätewechsel, ein geänderter Verteilerschlüssel, eine andere Periodenlänge, eine
unvollständige eigene Messung oder ein geändertes Heizverhalten anderer Parteien im Haus.
**Fragen Sie zuerst danach.**

Kein Befund behauptet einen Messfehler oder eine falsche Abrechnung. Er sagt, dass sich zwei
unabhängig erhobene Reihen unterschiedlich entwickelt haben — mehr lässt sich daraus nicht
ableiten, und mehr zu behaupten schadete Ihnen im Gespräch.

Die Schwellen ändern Sie unter **Einstellungen** bei `comparison.divergence_noticeable` und
`comparison.divergence_pronounced`.

### Wann kein Vergleich angeboten wird

- **Ihre eigene Messung deckt zu wenig der Periode ab** (Vorgabe: unter 80 %). Eine
  Prozentzahl aus einer halben Messung sieht genauso überzeugend aus wie eine belastbare —
  und hält der ersten Rückfrage nicht stand. Die Schwelle steht unter
  `comparison.minimum_coverage`.
- **Es gibt keine frühere Abrechnungsperiode.** Eine Veränderungsrate braucht zwei Werte.
- **Für den Raum fehlt eine Ablesung oder es fehlen eigene Messwerte** in einer der beiden
  Perioden.

Ein Vergleich mit einem **Schätzwert** wird dagegen angeboten und gekennzeichnet. Wer ihn
deshalb nicht sähe, verlöre gerade die Auskunft, die ihn interessiert.

### Der Bericht

Über **Bericht drucken** bekommen Sie eine Fassung ohne Navigation, gedacht als Anlage zu
einer Rückfrage beim Abrechner. Sie ist so geschrieben, dass sie **ohne diese Anwendung
verständlich ist**: Sie erklärt in normalem Deutsch, wie die Heizaktivität entsteht, nennt
beide Zeiträume und die Datengrundlage, führt jede Einschränkung auf und sagt ausdrücklich,
dass Heizaktivität und Verbrauchseinheiten verschiedene Größen sind.

### Was nicht geschieht

Aus Ihrer Heizaktivität wird nie ein Verbrauchswert gerechnet — nicht in der Anzeige, nicht
im Bericht, nicht als Zwischenwert. Eine Prüfung durchsucht den gesamten Programmbestand
danach und schlägt fehl, sobald jemand es einbaut.

## Hochrechnung

Unter **Hochrechnung** steht, was die laufende Abrechnungsperiode voraussichtlich ergibt.

### Was Sie sehen

Zuerst eine **Spannweite**, zum Beispiel „980 bis 1.140 Einheiten", und daneben das Wort
**Prognose**. Die Spannweite ist die eigentliche Auskunft: Laufen die Verfahren weit
auseinander, ist der weitere Verlauf der Periode noch offen. Eine einzelne Zahl sähe
genauer aus, als sie ist.

Darunter stehen die Verfahren einzeln, jedes mit seinem Wert, seiner Belastbarkeit, der Zahl
der Stützpunkte und der Grundlage in normalem Deutsch. Eine Hochrechnung aus zwei Wochen und
eine aus zehn Monaten sehen sonst gleich aus.

**An jeder Zahl steht „Prognose"** — auch in der Tabelle zum Herunterladen, dort als eigene
Spalte. Wenn Sie eine Zeile in ein Schreiben an den Abrechner übernehmen, reist die
Kennzeichnung mit.

### Die fünf Verfahren

| Verfahren | Was es tut |
|-----------|------------|
| Bisheriger Verlauf | rechnet den Zwischenstand auf die volle Länge der Periode hoch |
| Tagesmittel der Vorperioden | nimmt für die Resttage den Tagesverbrauch der vergangenen Jahre |
| Wie die Vorperiode | schreibt die letzte abgeschlossene Periode fort |
| Nach Heizsaison verteilt | verteilt den Zwischenstand nach Heizgradtagen statt nach Kalendertagen |
| Vorperiode, witterungsbereinigt | korrigiert die Vorperiode um die Witterung dieses Jahres; für die noch kommenden Tage gilt das Wetter ein Jahr zuvor |

**Ein Verfahren, dem etwas fehlt, erfindet nichts.** Es steht dann unter „Verfahren, die
hier nicht anwendbar sind", mit dem Grund daneben. Die beiden letzten brauchen Wetterdaten;
solange keine Wetterquelle eingerichtet ist, werden sie nicht angeboten.

### Damit gerechnet werden kann

Tragen Sie eine **Zwischenablesung mit Stichtag** ein: bei der Ablesung das Feld „Abgelesen
am". Ohne den Stichtag ist nicht zu sagen, welchen Teil der Periode der Wert abdeckt — und
eine Hochrechnung, die „heute" annimmt, während Ihr Stand von vor zwei Monaten ist, liefert
eine Zahl, die niemand nachrechnen kann. Eine Ablesung ohne Stichtag gilt als Wert für die
ganze Periode; so steht sie auf einer Abrechnung.

### Voraussichtliche Kosten

Kosten werden nur hochgerechnet, wenn die Kostenstruktur der Vorperiode **vollständig** ist:
Grundkosten, Verbrauchskosten und zu jeder Kostenart ein Verteilerschlüssel. Fehlt etwas
oder ist eine Position weder als Grund- noch als Verbrauchskosten eingeordnet, steht dort
der Grund statt eines Betrags.

**Grundkosten werden nicht hochgerechnet.** Sie fallen an, ob Sie heizen oder nicht.
Fortgeschrieben wird nur der verbrauchsabhängige Anteil.

### Welches Verfahren bisher am nächsten lag

Die Anwendung schreibt nachts mit, was die Verfahren zum jeweiligen Stand der Periode sagen —
zu Beginn, nach einem Drittel und nach zwei Dritteln. Sobald eine Periode abgeschlossen ist,
vergleicht sie diese Einträge mit dem, was tatsächlich abgerechnet wurde.

**Das beginnt mit der ersten Periode, die Sie mit dieser Anwendung begleiten.** Für frühere
Perioden gibt es keine Bewertung: Der Zwischenstand von damals ist nicht mehr vorhanden, und
ihn nachträglich anzunehmen wäre geraten.

**Es ist eine Beobachtung und keine Empfehlung.** Unter drei Perioden schreibt die Anwendung
dazu, dass die Aussage nichts wert ist — zwei Winter unterscheiden sich stärker voneinander
als zwei Verfahren.

## Kosten

### Die vier Seiten einer Periode

Eine Abrechnungsperiode ist auf vier Seiten verteilt; die Reihe unter dem Titel führt
zwischen ihnen:

| Seite | Was dort steht |
|-------|----------------|
| **Zeitraum und Saldo** | Zeitraum, Kosten, Abschläge, Saldo, Zustand — und die Handlungen an der Periode: bearbeiten, abschließen, entfernen |
| **Erfasste Kosten** | die Kostenposten, das Formular für einen neuen, die Aufteilung nach Kostenart und der Verteilerschlüssel |
| **Verbrauch laut Abrechnung** | was die Erfassungsgeräte für diese Periode gemeldet haben |
| **Hochrechnung** | nur bei einer laufenden Periode — eine abgeschlossene braucht keine |

Unter **Kosten nach Kostenart** stehen Grundkosten, Verbrauchskosten und Sonstiges, darunter
jede erfasste Kostenart mit ihrem Betrag und ihrem Anteil. Der Anteil steht als Balken neben
der Zahl.

Beim Saldo steht ein Wort: **Guthaben**, **Nachzahlung** oder **ausgeglichen**. Ein
Minuszeichen allein wäre zweideutig.

### Aufteilung auf die Räume

Darunter steht, was von den Kosten auf welchen Raum entfällt — **aber nur, wenn alles
vorliegt, was die Rechnung braucht**:

- erfasste Kosten,
- zu jeder Kostenart ein Verteilerschlüssel,
- jede Position als Grund- oder Verbrauchskosten eingeordnet,
- Ablesungen, wenn Verbrauchskosten verteilt werden,
- Wohnflächen der Räume, wenn Grundkosten verteilt werden.

Fehlt etwas, steht dort **welche Angabe fehlt** — bei Wohnflächen mit den Namen der Räume und
einer Schaltfläche zur Struktur, wo Sie sie nachtragen. Geschätzt wird nichts.

Liegt alles vor, steht neben jedem Betrag die Rechnung: der Verbrauch des Raums und sein
Anteil, die Fläche und ihr Anteil. Ergeben die gerundeten Beträge zusammen ein paar Cent mehr
oder weniger als die Ausgangssumme, steht auch das dabei.

### Kostenverlauf

Unter **Kostenverlauf** stehen alle Perioden nebeneinander: Kosten, Abschläge, Saldo und der
**Preis je Verbrauchseinheit**.

Der Preis je Einheit ist die interessanteste Zahl der Seite. Eine gestiegene Gesamtsumme kann
daran liegen, dass Sie mehr geheizt haben; ein gestiegener Preis je Einheit liegt es nicht.
Er rechnet deshalb nur mit den Verbrauchskosten, ohne Grundkosten. Ohne Ablesung oder ohne
erfasste Verbrauchskosten bleibt die Spalte leer — mit der Erklärung daneben.

## Wasser

Wasser steht unter **Wasser** und nirgends sonst. Es hat eine eigene Einheit, einen eigenen
Preis und eine eigene Abrechnung; in einer Wärmekennzahl taucht es nicht auf.

**Warm und kalt stehen getrennt.** Beides sind Kubikmeter, und beides kostet Verschiedenes —
Warmwasser trägt die Erwärmung mit.

Je Periode sehen Sie den Verbrauch, das Mittel je Tag und das Mittel je 30 Tage. **Das sind
Mittelwerte.** Aus einer Ablesung am Periodenende folgt kein Tagesverlauf; die Zahl sagt „so
viel im Schnitt je Tag" und nicht „so viel gestern".

Die Veränderung gegenüber der Vorperiode wird über den **Tageswert** gebildet. Zwei
verschieden lange Perioden roh gegeneinanderzustellen ergäbe einen Rückgang, den es nicht
gab.

### Zählerstände eintragen

Tragen Sie Anfangs- und Endstand bei der Ablesung ein, wenn die Abrechnung sie nennt. Liegt
der Endstand unter dem Anfangsstand, **speichert die Anwendung den Wert trotzdem** und weist
Sie darauf hin. Ein rückläufiger Stand ist meist ein Zählerwechsel — der neue Zähler beginnt
bei null. War es keiner, prüfen Sie die Gerätehistorie.

## Wetter

Unter **Wetter** stehen die Außentemperaturen und die daraus gerechneten Heizgradtage.

**Sie brauchen das nicht.** Ohne Wetterdaten funktioniert die Anwendung vollständig; nur die
wetterabhängigen Auswertungen bleiben leer. Eine erfundene Ersatztemperatur gibt es nicht.

### Einrichten

Tragen Sie am Objekt unter **Objekte → Bearbeiten** den Breiten- und den Längengrad ein, zum
Beispiel 52.52 und 13.405. Sie finden die Werte in jeder Karte im Netz.

**Die Anwendung ermittelt Ihren Standort nicht von selbst** — weder aus der Anschrift noch
aus Ihrer Internetverbindung. Der Standort einer Wohnung ist ein persönliches Datum. Er
erscheint auch in keinem Protokolleintrag.

Von da an holt die Anwendung jede Nacht den Vortag. Ältere Tage lädt ein Verwalter über die
Konsole nach:

```bash
php bin/console app:weather:fetch --from=2025-01-01 --to=2025-12-31
```

Das lohnt sich: Erst mit den Vorjahren lässt sich sagen, ob ein Winter kalt war.

### Was Sie sehen

Ein **Verlauf der Tagesmittel** der letzten Monate, darunter die mittlere Außentemperatur,
die Heizgradtage, der kälteste und der wärmste Tag mit ihrer Spannweite sowie die Abdeckung
des Zeitraums.

**Heizgradtage** sind das Maß dafür, wie viel geheizt werden musste. Ein Tag zählt nur, wenn
das Tagesmittel unter der **Heizgrenze** liegt — an einem milden Tag heizt niemand. Gerechnet
wird gegen die **Raumbezugstemperatur**. Beide Werte stehen in den Einstellungen unter
„Wetter"; die Vorgaben sind 15 °C und 20 °C, die in Deutschland üblichen Werte nach VDI 2067.

**Der Text mit den Grenzwerten steht an jeder Zahl.** Das ist kein Beiwerk: Zwei
Heizgradtagsummen aus verschiedenen Einstellungen lassen sich nicht vergleichen.

### Verbrauch je Heizgradtag

Darunter steht je Raum und Abrechnungsperiode, wie viele Verbrauchseinheiten auf einen
Heizgradtag entfielen. **Das ist die interessanteste Zahl der Seite.** Ein höherer Verbrauch
in einem kälteren Jahr ist keine Auffälligkeit; bleibt der Verbrauch je Heizgradtag gleich,
lag es am Wetter.

Fehlen Tage in der Wetterreihe, steht statt der Zahl ein Hinweis und der Anteil der erfassten
Tage. Eine halbe Reihe sähe aus wie ein milder Winter.

### Wo es sonst auftaucht

- Im **Verlauf eines Raums** läuft die Außentemperatur als eigene Linie mit — auf derselben
  Achse wie die Innentemperatur, damit der Abstand ablesbar bleibt.
- In der **Hochrechnung** werden die beiden witterungsabhängigen Verfahren angeboten, sobald
  die Wetterreihe bis heute reicht; für den Rest der Periode dient das Vorjahr.

## Abrechnungsprüfung

Unter **Abrechnungsprüfung** rechnet die Anwendung nach, ob die Zahlen Ihrer Abrechnung
zueinander passen.

**Sie rechnet, sie urteilt nicht.** Ein Befund sagt zum Beispiel: „Die Summe der
Einzelpositionen weicht um 12,40 € vom ausgewiesenen Gesamtbetrag ab." Er sagt nicht, dass
die Abrechnung falsch ist — das festzustellen ist keine Rechenaufgabe.

### Was geprüft wird

Zwölf Regeln, jede einzeln abschaltbar: die Summe der Posten gegen den Gesamtbetrag, die
Aufteilung in Grund- und Verbrauchskosten, der Verteilerschlüssel, die Vorauszahlungen gegen
Ihre eigenen Abschläge, der Saldo, der Abrechnungszeitraum, die Erfassungsgeräte je Raum,
die Gerätewechsel, der Anteil der Schätzwerte, die Veränderung gegenüber der Vorperiode, die
nicht erkannten Pflichtangaben und Widersprüche im Dokument selbst.

### Die Schweregrade

| Grad | Bedeutung |
|------|-----------|
| unauffällig | geprüft, alles passt zusammen |
| Angabe | eine Zahl zur Einordnung, kein Befund |
| nicht prüfbar | eine Angabe fehlt; die Regel sagt, welche |
| auffällig | die Zahlen weichen weiter ab, als eine Rundung erklärt |
| widersprüchlich | zwei Zahlen, die dieselbe Größe meinen, passen nicht zusammen |

**Kleine Rundungsdifferenzen erzeugen keinen Befund.** Wo die Schwelle liegt, steht in den
Einstellungen unter „Abrechnungsprüfung"; dort stehen auch die Schwellen für Schätzwerte und
Verbrauchssprünge sowie die Liste abgeschalteter Regeln.

**Geprüft wird nur, was bestätigt ist.** Werte aus einem eingelesenen Dokument zählen erst,
wenn Sie sie in der Prüfmaske durchgesehen haben.

### Der Bericht

**Bericht drucken** gibt eine Fassung ohne Navigation aus, gedacht als Anlage zu einer
Rückfrage beim Abrechner. Sie ist so geschrieben, dass sie **ohne diese Anwendung
verständlich ist**: Sie erklärt die Fachbegriffe, nennt zu jeder Zahl ihre Fundstelle im
Dokument und sagt ausdrücklich, dass die Prüfung nicht beurteilt, ob die Abrechnung richtig
ist. Liegt eine Gegenüberstellung mit Ihrer eigenen Messung vor, hängt sie hinten an.

Für ein PDF benutzen Sie den Druckdialog Ihres Browsers und wählen dort „Als PDF sichern".

## Auffälligkeiten

Unter **Auffälligkeiten** steht, was gerade nicht stimmt: eine Heizung, die viel verbraucht,
Zahlen, die nicht zusammenpassen, oder eine Störung an einem Gerät.

**Jeder Hinweis beschreibt eine Beobachtung, keine Ursache.** „Bad wurde ab 08:12 durchgehend
beheizt: 4 h 28 min, Schwelle 4 h" ist eine Beobachtung. „Fenster steht offen" wäre eine
Diagnose — die steht nur da, wenn ein Gerät es meldet: ein Fensterkontakt oder der Regler.

Zu jedem Hinweis gehören der Messwert und die Schwelle. Darunter, unter **Was das erklären
kann**, stehen mögliche Erklärungen — als Möglichkeiten, nicht als Feststellung. Es lohnt
sich, sie zu lesen, bevor Sie den Heizungsbauer rufen: Ein Verbrauchssprung kann auch
schlicht an einem kälteren Winter liegen.

### Was geprüft wird

Dreizehn Regeln:

| Regel | Was sie beobachtet |
|-------|--------------------|
| Temperatur weit vom Sollwert | wie weit die gemessene Temperatur vom Sollwert des Raums abweicht |
| Dauerhaft aktive Heizung | wie lange ununterbrochen geheizt wird |
| Ungewöhnlich lange Heizintervalle | wie lang ein Intervall im Vergleich zum eigenen Mittel dieses Raums ist |
| Gerät nicht erreichbar | wie lange sich ein Gerät nicht gemeldet hat |
| Batterie schwach | der Ladestand |
| Fehlende Messwerte | wie lange kein neuer Messwert im Raum vorliegt |
| Verbrauchssprung | wie stark der abgerechnete Verbrauch sich gegenüber dem Vorzeitraum ändert |
| Schätzwert in der Abrechnung | ein Schätzwert statt einer Ablesung |
| Gerätewechsel innerhalb der Periode | zwei Zählerstände in einer Periode |
| Unbekannte Gerätenummer | eine Nummer aus der Abrechnung, zu der kein erfasstes Gerät gehört |
| Nächtliche Heizaktivität | Heizminuten zwischen 23 und 5 Uhr |
| Heizung läuft bei offenem Fenster | laufende Heizung, während der Kontakt des Raums oder, ohne Kontakt, der Regler „offen" meldet |
| Heizaktivität und Verbrauch weichen ab | wie weit die beiden Veränderungsraten auseinanderliegen |

**Ein Raum wird mit sich selbst verglichen.** Ein Bad heizt anders als ein Schlafzimmer; eine
gemeinsame Schwelle erzeugte im einen täglich Hinweise und im anderen nie einen.

**Hängt im Raum ein Fensterkontakt, zählt der Kontakt.** Er sieht das Fenster selbst. Der
Regler meldet dagegen nur, dass er heruntergeregelt hat: Ist seine Fenster-offen-Erkennung in
der FRITZ!Box auf „intern" gestellt, schließt er das aus einem Temperatursturz. Meldet der
Kontakt „zu", ist von keinem offenen Fenster die Rede, auch wenn der Regler etwas anderes sagt.

**Ohne Meldung ist von keinem Fenster die Rede.** Meldet weder ein Kontakt noch der Regler ein
offenes Fenster, sagt der Hinweis nur, was gemessen wurde: dass die Temperatur während des
Heizens gefallen ist. Ein offenes Fenster steht dann unter den möglichen Erklärungen — neben
einer offenen Tür, einem zugigen Raum oder einem Heizkörper, der die Leistung nicht bringt.

**Heizaktivität und abgerechneter Verbrauch werden nie ineinander umgerechnet.** Die letzte
Regel vergleicht, wie stark sich beide gegenüber dem Vorjahr verändert haben, und nennt den
Abstand in Prozentpunkten.

### Wann geprüft wird

Ein ausgefallenes Gerät merkt man in Minuten, eine Verbrauchsänderung im Jahr. Deshalb prüft
die Anwendung **alle fünf Minuten** die fünf Arten, die sich so schnell ändern können —
Temperatur, dauerhaft aktive Heizung, Erreichbarkeit, Batterie und Fenster —, und **nachts um
fünf** alle dreizehn.

Wollen Sie nach dem Übernehmen einer Abrechnung nicht bis zur Nacht warten, drücken Sie unten
auf der Seite **Jetzt prüfen**.

### Ein Hinweis, der bleibt

Eine Auffälligkeit, die weiterbesteht, bleibt **ein** Eintrag. Der Beginn bleibt stehen, die
Zahlen wachsen mit. Wäre es einer je Prüflauf, stünden bei einem seit drei Tagen ausgefallenen
Gerät viertausend Zeilen in der Liste.

Hört sie auf, wird sie **beendet** — sie verschwindet nicht. Was einmal auffiel, bleibt
nachlesbar; ein Hinweis, der sich von selbst aus der Liste nimmt, war hinterher nie da. Aus
demselben Grund lässt sich eine Auffälligkeit nicht löschen.

Stammt eine Beobachtung aus lückenhaften Daten, steht das dabei. Sie wiegt dann weniger.

### Was Sie damit tun können

| Schaltfläche | Bedeutung |
|--------------|-----------|
| **Zur Kenntnis** | Sie haben es gesehen, konnten aber noch nichts tun. Der Hinweis bleibt offen. |
| **Erledigt** | Es wurde etwas getan. |
| **Verwerfen** | Der Hinweis war für diesen Fall keiner. |

Zu jedem Wechsel können Sie eine Bemerkung schreiben. Sie ist freiwillig — ein Pflichtfeld
brächte nur „ok" ein.

**Verworfen ist nicht erledigt.** Nach dem Verwerfen schweigt dieselbe Art am selben Gerät
oder Raum 30 Tage lang; die Frist steht in den Einstellungen. Ohne sie wäre die Schaltfläche
wirkungslos, weil der nächste Prüflauf den Hinweis sofort wieder brächte.

### Die Übersicht lesen

Oben steht, wie viele Hinweise offen sind, daneben die Verteilung auf die fünf Schweregrade (unauffällig, zur Kenntnis, Hinweis, auffällig, kritisch)
als Balkendiagramm. Darunter zeigt eine Linie, an welchem Tag wie viele neue Auffälligkeiten
begannen — Tage ohne stehen mit Null darin, damit eine ruhige Woche auch ruhig aussieht.

Erst danach kommen die einzelnen Hinweise, die schwersten zuerst. Eingrenzen können Sie nach
Zustand, Schweregrad, Raum und Zeitraum.

Auf der **Startseite** stehen nur die offenen Hinweise ab „auffällig". Eine Startseite, auf
der jeder Hinweis steht, wird nicht gelesen — und dann fällt auch der eine wichtige durch.

### Regelwerk

Über **Regelwerk** kommen Sie zu einer Liste aller dreizehn Arten mit ihrer Schwelle, ihrem
Schweregrad, ihrem Geltungsbereich und ihrem Prüftakt. Die Vorgabewerte sind bewusst
zurückhaltend eingestellt.

Passt eine Vorgabe für Ihre Wohnung nicht, legen Sie eine **Ausnahme** an — für das ganze
Objekt, einen Raum oder ein einzelnes Gerät. Sie kann die Schwelle ändern, den Schweregrad
oder die Regel ganz abschalten.

**Die engste Ausnahme gewinnt.** Eine Regel für ein Gerät schlägt die für seinen Raum, und die
schlägt die für das Objekt. So können Sie das Bad ausnehmen, ohne die Regel für die ganze
Wohnung zu verlieren.

Wenn eine Regel für Sie nicht passt, schalten Sie sie ab. Das ist ehrlicher, als ihre Hinweise
zu überlesen — wer anfängt, Hinweise zu überlesen, überliest irgendwann alle.

## Benachrichtigungen

Unter **Benachrichtigungen** richten Sie ein, dass Auffälligkeiten Sie erreichen, ohne dass
Sie die Anwendung offen haben.

**Von sich aus verschickt die Anwendung nichts.** Erst mit einem Versandweg und einer Regel
geht etwas hinaus. Das ist Absicht: Ein Programm, das nach der Installation ungefragt
Nachrichten schickt, wird abgeschaltet, bevor jemand die erste gelesen hat.

### Schritt 1: einen Weg einrichten

Unter **Versandwege** legen Sie an, wohin eine Nachricht geht. Vier Wege stehen zur Wahl, und
alle vier kosten nichts:

| Weg | Wofür | Was Sie eintragen |
|-----|-------|-------------------|
| **E-Mail** | das Postfach, das Sie ohnehin lesen | die Empfangsadresse |
| **Webhook** | eine Hausautomation oder ein eigenes Skript | die Adresse, wahlweise einen Schlüssel |
| **ntfy** | eine Meldung aufs Telefon, ohne Konto | Server und Thema |
| **Gotify** | dasselbe, mit eigenem Server | Server und Anwendungsschlüssel |

ntfy und Gotify lassen sich auf einem Rechner im eigenen Netz betreiben — dann verlässt die
Nachricht das Haus gar nicht erst.

**Der Schlüssel wird verschlüsselt abgelegt und nie wieder angezeigt.** Auch nicht als
Sternchenkette: Dafür müsste die Anwendung ihn entschlüsseln. Wollen Sie ihn ändern, tragen
Sie einen neuen ein; ein leeres Feld behält den hinterlegten. Zum Löschen gibt es eine eigene
Schaltfläche.

**Probieren Sie den Weg aus.** Über **Testnachricht senden** geht eine Meldung ohne Befund
hinaus. Klappt es nicht, sagt die Anwendung, woran es lag — ein abgelehnter Schlüssel ist
etwas anderes als ein Server, der nicht antwortet.

### Schritt 2: eine Regel anlegen

Unter **Regeln** bestimmen Sie, was worüber hinausgeht. Für den Anfang genügt: alles ab
„auffällig" auf einen Weg.

Wählen Sie mehrere Wege, wenn Ihnen die Meldung wichtig ist. Wer nur eine Adresse führt,
merkt einen ausgefallenen Server erst dann, wenn er ihn braucht.

### Die drei Schrauben gegen zu viele Nachrichten

Das ist die eigentliche Kunst. Ein Thermostat mit schwacher Batterie darf nicht stündlich
melden — nach dem dritten Mal liest niemand mehr hin, und dann geht auch die wichtige
Meldung unter.

| Einstellung | Was sie tut |
|-------------|-------------|
| **Sperrfrist** | So lange kommt dieselbe Meldung nicht noch einmal. Vorgabe: zwölf Stunden. |
| **Sammelfenster** | Mehrere Hinweise in diesem Zeitraum kommen als **eine** Nachricht. Null heißt: jeder einzeln. |
| **Ruhezeit** | In dieser Zeit wird nichts zugestellt — aber auch nichts weggeworfen. Die Nachricht kommt danach. |

Die Ruhezeit darf über Mitternacht laufen; „22 bis 7 Uhr" ist der Normalfall. Ruhezeit und
Tageszusammenfassung gelten in der Zeitzone des Objekts.

Statt einzelner Anlässe können Sie auch eine **Tageszusammenfassung** einstellen: einmal
täglich alles Offene, zu einer Uhrzeit Ihrer Wahl.

**Kritisches kommt immer sofort.** Es wartet auf keine Ruhezeit, wird nicht zusammengefasst
und kennt keine Sperrfrist. Dieselbe kritische Meldung zweimal zu bekommen ist besser, als
sie gar nicht zu bekommen.

### Was in der Nachricht steht

Der Betreff nennt Raum und Sachverhalt, damit Sie am Sperrbildschirm schon wissen, worum es
geht. Im Text stehen die Beobachtung, die Zahlen, der Zeitpunkt, das Objekt und die möglichen
Erklärungen. War die Datengrundlage lückenhaft, steht auch das dabei.

Haben Sie unter **Einstellungen** die öffentliche Adresse der Anwendung eingetragen, steht am
Ende ein Verweis dorthin.

**Was nicht darin steht:** Zugangsdaten, Koordinaten, interne Pfade. Die Nachricht verlässt
das Haus.

### Die Warteschlange

Die Startseite der Benachrichtigungen zeigt, was ansteht, was hinausging und was nicht
ankam. **Das ist der Sinn der Liste:** Eine Nachricht, die nicht ankommt, meldet sich nicht
von selbst.

| Zustand | Bedeutung |
|---------|-----------|
| offen | wartet auf den nächsten Versandlauf — oder auf das Ende der Ruhezeit |
| im Versand | gerade unterwegs |
| zugestellt | die Gegenstelle hat sie angenommen |
| gescheitert | sie kam nicht an; der Grund steht daneben |

Eine gescheiterte Nachricht **bleibt stehen**. Haben Sie den Server repariert, drücken Sie
**Erneut versenden** — Sie müssen sie nicht neu schreiben.

Ein Fehlschlag wird von selbst wiederholt, mit wachsendem Abstand. Nur ein abgelehnter
Schlüssel wird **nicht** wiederholt: Er wird beim zweiten Versuch nicht richtig, und viele
Server sperren nach ein paar Fehlversuchen das Konto.

**Ein kaputter Weg hält die übrigen nicht auf.** Und ein Versandlauf sagt Ihnen, was
tatsächlich geschah — „4 zugestellt, 1 fehlgeschlagen", nie eine pauschale Erfolgsmeldung.

Geplant wird alle fünf Minuten, versendet jede Minute. Wollen Sie nicht warten, gibt es unten
**Jetzt planen** und **Jetzt versenden**.

**Die Liste blättert.** Unter ihr steht, wie viele Nachrichten es insgesamt sind und die
wievielte Seite Sie gerade sehen. Ein gewählter Zustand bleibt beim Blättern erhalten —
sonst blätterten Sie durch einen anderen Bestand als den, den Sie filtern wollten.

## Automationen

Unter **Automationen** bauen Sie eigene Regeln: Wenn das passiert, tue jenes. Zum Beispiel:
Wird das Bad kälter als 18 Grad, stelle es auf 22. Oder: Zwanzig Minuten vor Sonnenuntergang
schalte das Wohnzimmer auf Komfort.

**Hier greift die Anwendung ohne Rückfrage in Ihre Wohnung ein.** Bei einem Handgriff sehen
Sie vorher, was passieren wird, und bestätigen es. Bei einer Automation entfällt das — das ist
ihr Sinn. Deshalb gibt es vier Sicherungen, und alle vier sind Sicherungen und keine
Bequemlichkeiten.

### Schritt 1: den Auslöser wählen

| Auslöser | Wofür |
|----------|-------|
| **Zu einer Uhrzeit** | „Jeden Werktag um 6 Uhr" |
| **Raum wärmer als** | „Wenn das Bad über 24 Grad kommt" |
| **Raum kälter als** | „Wenn das Wohnzimmer unter 18 Grad fällt" |
| **Während eines Urlaubs** | „Solange ich weg bin" |
| **Fenster gemeldet offen** | nur mit Fensterkontakt am Thermostat |
| **Fenster gemeldet geschlossen** | ebenso |
| **Gerät nicht erreichbar** | „Wenn sich das Thermostat eine Stunde nicht meldet" |
| **Bei Sonnenaufgang / Sonnenuntergang** | mit Versatz in Minuten, minus für davor |

**Ein veralteter Messwert löst nichts aus.** Dass es vor drei Stunden kalt war, ist kein Grund,
jetzt zu heizen.

**Ohne Fensterkontakt gibt es keinen Fensterauslöser.** Hat Ihr Thermostat keinen, lässt sich
eine solche Automation gar nicht erst anlegen — sie bliebe sonst für immer stumm, und Sie
suchten den Fehler an der falschen Stelle. Genauso braucht ein Sonnenauslöser den Ort Ihres
Objekts; ohne ihn wäre der Sonnenaufgang im Dezember um anderthalb Stunden daneben.

### Schritt 2: Bedingungen (freiwillig)

Bedingungen grenzen weiter ein — **alle** müssen zutreffen: nur zwischen zwei Uhrzeiten, nur
an bestimmten Wochentagen, nur wenn es draußen kälter ist als ein Wert, nur wenn ein Raum
wärmer oder kälter ist als ein Wert. Ohne Bedingung löst der Auslöser allein aus.

Was sich nicht prüfen lässt, gilt als nicht erfüllt. Liegen keine Wetterdaten vor, ist die
Bedingung „draußen kälter als 5 Grad" nicht erfüllt — die Anwendung greift nicht aufgrund
einer Annahme in Ihre Wohnung.

### Schritt 3: Aktionen

| Aktion | Was sie tut |
|--------|-------------|
| **Solltemperatur setzen** | alle Geräte eines Raums auf einen festen Wert |
| **Solltemperatur verstellen** | dieselben um einen Betrag, ausgehend vom aktuellen Wert |
| **Heizprofil anwenden** | ein Profil auf einen Raum oder das ganze Objekt |
| **Gruppe schalten** | alle Geräte einer Gerätegruppe auf einen festen Wert |
| **Benachrichtigung senden** | eine Nachricht über einen eingerichteten Versandweg |

**Die Reihenfolge zählt.** „Erst das Profil, dann das Bad zwei Grad wärmer" ergibt etwas
anderes als umgekehrt. Für dasselbe Gerät gewinnt die spätere Aktion.

Ohne Aktion tut eine Automation nichts — deshalb lässt sie sich ohne keine speichern.

### Schritt 4: den Probelauf machen

**Das ist die wichtigste Sicherung.** Eine Automation, die Sie nur im Ernstfall erproben, wird
beim ersten Auslösen zum Experiment — mit Ihrer Heizung.

**Probelauf** zeigt Ihnen zweierlei, und führt dabei nachweislich nichts aus:

- **Was jetzt geschähe:** Trifft der Auslöser gerade zu? Steht eine Bedingung im Weg? Welche
  Aktionen liefen, und wie viele Geräte betreffen sie?
- **Der Blick zurück:** Wie oft hätte die Automation in den letzten Tagen ausgelöst? **Eine,
  die vierzigmal geschaltet hätte, ist falsch gebaut.** Die Zahl ist eine Schätzung —
  gerechnet wird gegen den heutigen Zustand der Räume; bei einem Zeitauslöser stimmt sie
  genau.

### Die Sicherungen

**Einmal je Eintreten.** Eine Automation führt aus, wenn ihr Auslöser eintritt, und erst wieder,
wenn er zwischendurch nicht mehr zutraf. Stellen Sie den Wert danach von Hand zurück, bleibt er so,
auch wenn der Raum weiter kalt ist.

**Höchstzahl je Tag.** Ist sie erreicht, schaltet sich die Automation ab und sagt das. Ohne
diese Grenze könnte eine schwankende Bedingung stundenlang hin- und herschalten — und das
merkt man sonst erst an der Abrechnung. Abschalten ist laut, Drosseln wäre leise.

**Urlaub und Auszeit haben Vorrang.** Läuft ein Urlaub, hält sich eine Automation zurück; Sie
haben eine Entscheidung getroffen. Wollen Sie es anders, setzen Sie den Haken **Auch während
Urlaub und Auszeit**. Eine Benachrichtigung geht immer hinaus — sie greift ja nicht in die
Wohnung ein, und wer verreist ist, will erst recht erfahren, was zu Hause geschieht.

**Protokoll.** Sobald der Auslöser zutrifft, entsteht ein Eintrag — auch dann, wenn nichts
geschah, samt der Bedingung, an der es lag. Über **Protokoll** kommen Sie zu ihm, und von dort
zur Steueraktion mit jedem einzelnen Befehl. In der Steuerungshistorie steht sie als
„Automation: <Name>".

**Ein Griff schaltet ab.** In der Liste steht neben jeder Automation ein Schalter. Wenn Ihnen
etwas nicht geheuer ist, ist das der erste Griff — nicht das Formular.

Ausgewertet wird jede Minute; ein Zeitauslöser trifft also auf die Minute genau.

## Simulation

Unter **Simulation** beantwortet die Anwendung die Frage, die am Anfang jeder Sparüberlegung
steht: **Was bringt es, wenn ich ein Grad runtergehe?**

Sie wählen die Räume, den Sollwert, den Sie ausprobieren wollen, und den Zeitraum — die
kommenden 30 Tage, bis zum Ende der laufenden Abrechnungsperiode oder frei gewählt. Die
angenommene Außentemperatur können Sie leer lassen; dann gilt das Mittel desselben Zeitraums
im Vorjahr.

**Der Ausgangswert ist keine Eingabe.** Verglichen wird gegen den Sollwert, unter dem der Raum
bisher tatsächlich gelaufen ist. Zwei frei gewählte Werte gegeneinander wären zwei erfundene
Zustände.

### Woher die Zahlen kommen

Für jeden Tag, an dem geheizt wurde, stehen drei gemessene Größen nebeneinander: der
eingestellte Sollwert, die Heizgradtage des Tages und die Heizdauer im Raum. Daraus entsteht
eine Gerade — **Heizminuten je Heizgradtag über dem Sollwert**. Ihre Steigung sagt, was ein
Grad in diesem Raum ausmacht.

Der Bezug auf Heizgradtage macht kalte und milde Tage vergleichbar. Ohne ihn wäre ein kalter
Januar bei 20 Grad „teurer" als ein milder März bei 22 — und die Rechnung ergäbe das
Gegenteil des Richtigen.

Die Zeichnung unter jedem Raum zeigt die Tage als Punkte und die Gerade dazu. **Liegen die
Punkte weit um sie herum, ist die Aussage entsprechend unscharf** — das sehen Sie im Bild
schneller, als eine Zahl es sagen könnte.

### Wenn keine Aussage möglich ist

Zwei Gründe führen dazu, dass für einen Raum nichts geschätzt wird:

- **Zu wenige Tage.** Eine Gerade durch eine Handvoll Punkte folgt dem Zufall.
- **Zu wenig Streuung.** Wer immer 21 Grad eingestellt hatte, liefert keine Grundlage für die
  Schätzung von 20 Grad.

In beiden Fällen steht der Grund auf der Seite. Eine Faustformel an dieser Stelle sähe aus
wie eine Messung und wäre eine Erfindung. Wie viele Tage und wie viel Streuung es braucht,
steht unter **Einstellungen**.

Mit jedem weiteren Heiztag und mit jeder Änderung am Sollwert wird die Grundlage besser.

### Was Sie sehen

Die erwartete Heizdauer beim heutigen und beim simulierten Sollwert, **jede als Spanne**, dazu
die Änderung in Stunden und in Prozent. **An jeder Zahl steht „Schätzung"** — auch dann, wenn
Sie eine Zeile herauskopieren.

Nichts davon wird gespeichert. Eine Simulation ist keine Messung, und sie taucht in keiner
Auswertung wieder auf.

### Die Kostenangabe

Ein Betrag erscheint nur, wenn eine **abgeschlossene Abrechnungsperiode mit vollständiger
Kostenstruktur** vorliegt. Dann kennt die Anwendung ein gemessenes Paar: so viele Stunden
wurde geheizt, so viel stand an Verbrauchskosten auf der Abrechnung.

Der Betrag erscheint als **Spanne auf volle Euro** und nie auf den Cent. „Zwischen 40 und 90
Euro" ist die ehrliche Auskunft; „62,47 Euro" sähe aus, als hätte es jemand ausgerechnet.

Fehlt diese Grundlage, bleibt es bei der Heizdauer — und die Seite sagt, was fehlt.

### Was die Schätzung nicht weiß

Wetter, Nutzungsverhalten und Bauzustand verschieben das Ergebnis, ohne dass die Rechnung
davon erfährt. Die angegebene Spanne bildet nur die Streuung Ihrer eigenen Tage ab, nicht
diese Unsicherheiten. Der Satz steht auch auf der Seite.

## Liegenschaft

Unter **Liegenschaft** tragen Sie zu einer Abrechnungsperiode die Summen des ganzen Hauses
ein: Heizkosten, Wasserkosten und die Verbrauchseinheiten aller Parteien zusammen. Sie stehen
auf der Hausabrechnung.

Daneben zeigt die Seite Ihren Anteil daran — an den Kosten und am Verbrauch, in Prozent und
über alle Perioden. **Steigt Ihr Anteil, während der Gesamtverbrauch gleich bleibt**, hat
sich etwas verschoben: an Ihrer Wohnung oder an der Verteilung. Welches von beidem, sagt die
Zahl nicht; sie ist der Anlass, nachzufragen.

### Was hier nicht hineingehört

**Ausschließlich Summen.** Namen, Wohnungsnummern und Einzelverbräuche anderer Parteien
werden nicht übernommen und nicht gespeichert — auch dann nicht, wenn sie in der
Hausabrechnung stehen. Das Formular hat dafür kein Feld, nicht einmal eines für Bemerkungen.

## Schnittstelle

Unter **Schnittstelle** geben Sie Zugriffstoken aus. Ein Token ist der Schlüssel, mit dem ein
anderes Programm Ihre Daten lesen darf — eine Auswertung, eine App, eine Hausautomation.

**Legen Sie für jede Gegenstelle ein eigenes an.** Dann lässt sich eines widerrufen, ohne
dass die übrigen stehenbleiben. Der Name ist dafür da: „Token 3“ nützt Ihnen in einem Jahr
nichts.

### Der Schlüssel wird einmal angezeigt

Nach dem Anlegen steht der Schlüssel **genau einmal** auf der Seite. Danach ist er fort —
gespeichert ist nur eine Prüfsumme, aus der sich der Schlüssel nicht zurückrechnen lässt.
Notieren Sie ihn sofort; wer ihn verliert, legt ein neues Token an.

Das ist unbequem und Absicht: Wäre der Schlüssel gespeichert, hätte jeder, der an die
Datenbank kommt, auch alle Zugänge.

### Lesen oder Steuern

- **Lesen** holt Auswertungen ab und verstellt nichts.
- **Steuern** darf Heizungen verstellen.

Vergeben Sie „Steuern“ nur, wenn die Gegenstelle das wirklich braucht. Für ein Dashboard
oder eine Auswertung genügt „Lesen“. Jeder Eingriff über ein Steuertoken steht im
Änderungsprotokoll — mit dem Namen des Tokens, damit Sie die Gegenstelle wiederfinden.

Auch über die Schnittstelle geschieht nichts mit einem Aufruf: Der erste liefert eine
Vorschau, der zweite führt sie aus — dieselbe Sicherung wie in der Oberfläche.

### Widerrufen und entfernen

**Widerrufen** wirkt sofort; der nächste Aufruf wird abgewiesen. Das Token bleibt in der
Liste stehen, damit nachlesbar ist, dass es ihn gab.

**Entfernen** geht nur bei einem Token, das nie benutzt wurde. Ein benutztes bleibt: Sonst
verlöre das Änderungsprotokoll den Namen, auf den es sich beruft.

### Die Endpunkte

Sie stehen auf einer eigenen Seite: **Schnittstelle → Die Endpunkte**, erreichbar über die
Reihe unter dem Titel. Dort sind alle Endpunkte mit ihren Filtern aufgeführt, dazu ein
Beispielaufruf. Dieselbe Liste gibt es maschinenlesbar unter `/api/v1/openapi.json` — die
meisten Werkzeuge lesen sie ein und bauen sich daraus die Aufrufe selbst.

## Ereignisziele

Unter **Ereignisziele** tragen Sie Adressen ein, die bei bestimmten Ereignissen aufgerufen
werden — wenn eine Auffälligkeit erkannt wird, ein Gerät ausfällt, eine Abrechnung
übernommen wird. Das ist der Weg, auf dem eine Hausautomation von sich aus reagieren kann,
ohne ständig nachzufragen.

**Ohne Ziel geschieht nichts**, und das ist der Normalfall. Ereignisziele sind für
Anbindungen an andere Programme gedacht.

### Was Sie eintragen

- **Adresse:** wohin der Aufruf geht, mit `http://` oder `https://`.
- **Geheimnis:** daraus entsteht die Signatur, mit der die Gegenstelle prüfen kann, dass der
  Aufruf wirklich von hier kommt. Optional — aber ohne sie kann jeder, der die Adresse
  kennt, einen Aufruf vortäuschen.
- **Ereignisse:** nur was Sie ankreuzen, löst einen Aufruf aus.

Das Geheimnisfeld ist beim Öffnen immer leer. **Leer lassen behält das hinterlegte** — sonst
würde jedes Speichern der übrigen Angaben die Signatur löschen, und die Aufrufe kämen
ungeprüft an, ohne dass es jemandem auffiele.

### Messwerte kommen gesammelt

Das Ereignis „Neue Messwerte“ wird **einmal je Abfragerunde** geschickt, mit Anzahl und
Zeitraum — nicht einmal je Messwert. Sonst wären es bei einem Fünf-Minuten-Takt weit über
hunderttausend Aufrufe im Jahr.

### Wenn ein Ziel nicht antwortet

Ein gescheiterter Aufruf wird wiederholt, mit wachsender Wartezeit. Was am Ende nicht ankam,
steht unter **Zustellungen** mit seinem Grund und lässt sich von dort erneut verschicken.

**Ein Ziel, das dauerhaft nicht antwortet, wird abgeschaltet** und das gemeldet. Sonst liefe
bei jedem Ereignis ein Aufruf ins Leere, ohne dass jemand etwas davon hätte.

Über **Probe senden** lösen Sie einen Testaufruf aus. Er meldet ehrlich, ob er ankam.

## Export

Zu finden unter **Export**. Hier verlassen Ihre Daten die Anwendung — in der Form, in der Sie
sie weiterverarbeiten können.

Sie wählen dreierlei:

| Auswahl | Möglichkeiten |
|---------|---------------|
| **Was** | Messwerte, Tageswerte, Heizintervalle, Steuerungshistorie, Ablesungen, Kosten, Hinweise |
| **Wie** | CSV für die Tabellenkalkulation, JSON für eigene Programme, Excel als Arbeitsmappe, PDF über die Druckansicht |
| **Wieviel** | ein Zeitraum, ein einzelner Raum, ein einzelnes Gerät oder eine Abrechnungsperiode |

**Der Lauf steht sofort in der Liste, die Datei kommt danach.** Ein Export über zwei Jahre
Messwerte hat Millionen Zeilen; er entsteht im Hintergrund, damit die Anwendung
weiterbedienbar bleibt. Die Liste zeigt Zustand, Zeilenzahl und Größe. Sobald *bereit*
dasteht, laden Sie die Datei herunter.

**Jede Zeile trägt ihre Herkunft als eigene Spalte** — gemessen, hochgerechnet, korrigiert.
Das ist Absicht: In einer Tabellenkalkulation gibt es keine Fußzeile, auf die sich jemand
berufen könnte, und beim ersten Sortieren wäre eine Fußnote ohnehin verloren.

**CSV kommt deutsch heraus.** Semikolon als Spaltentrenner, Komma als Dezimaltrenner, dazu
ein Steuerzeichen am Anfang, damit Umlaute richtig ankommen. Sie können die Datei ohne
Zwischenschritt öffnen.

**PDF nimmt den Weg über die Druckansicht.** Sie zeigt dieselbe Tabelle und öffnet den
Druckdialog Ihres Browsers; dort wählen Sie „Als PDF sichern". Sehr lange Auswertungen
werden dabei gekürzt — die Seite sagt es, wenn sie das tut.

Ein Lauf, den Sie nicht mehr brauchen, wird mit **Entfernen** gelöscht; die Datei
verschwindet mit ihm.

## Sicherung

Zu finden unter **Sicherung**, nur für Verwalter. Eine Sicherung ist der ganze Bestand in
einer Datei: Datenbank, Einstellungen und die archivierten Abrechnungen, dazu eine
Beschreibung mit Zeitpunkt, Umfang, Fassung, Datensatzzahlen je Tabelle und Prüfsummen.

**Zwei Umfänge.** *Vollständig* nimmt alles mit. *Ohne Messwerte* lässt die Messreihe weg —
das ist die Sicherung für den Stand vor einer Aktualisierung, und sie ist in Sekunden statt
in Minuten fertig. Die Tabelle bleibt darin, nur ihre Zeilen fehlen.

**Ein Hinweis, der wichtig ist:** Ihre Zugangsdaten liegen verschlüsselt in der Sicherung,
der Schlüssel dazu **nicht**. Er steht in der Umgebung der Anwendung und muss getrennt
gesichert werden. Ohne ihn sind die Verbindungen zu Ihren Anlagen nach einer
Wiederherstellung unlesbar, und Sie tragen sie neu ein.

**Verschlossene Sicherungen.** Hat Ihr Verwalter einen öffentlichen Schlüssel hinterlegt,
entsteht jede Sicherung verschlossen; in der Liste steht das dann daneben. So darf sie auch
auf einem Netzlaufwerk liegen. Geöffnet wird sie mit dem geheimen Teil des Schlüssels, und
der liegt auf einem anderen Rechner — deshalb wird eine verschlossene Sicherung nicht in der
Oberfläche eingespielt, sondern an der Konsole.

**Eine Sicherung, die auf demselben Rechner liegen bleibt, hilft bei einem Plattenschaden
nicht.** Laden Sie sie herunter und legen Sie sie woandershin.

### Wiederherstellen

**Wiederherstellen** zeigt zuerst eine Vorschau. Darin stehen Zeitpunkt, Umfang, Fassung und
Schemastand der Sicherung — und je Tabelle zwei Zahlen nebeneinander: was heute darin steht
und was danach darin stünde. Eine Sicherung mit weniger Zeilen ist nicht falsch, sie ist
älter; ohne die zweite Zahl merkt man das nicht.

Erst danach kommt die Bestätigung. Das Einspielen überschreibt alles.

Drei Fälle, in denen die Anwendung ablehnt statt zu versuchen:

- **Die Prüfsumme stimmt nicht.** Die Datei ist unterwegs verändert worden oder beschädigt.
- **Die Sicherung stammt aus einer neueren Fassung.** Danach passte das Programm nicht mehr
  zum Datenbestand.
- **Es fehlt der Abzug oder die Beschreibung.** Dann lässt sich nicht sagen, was darin ist.

Eine Sicherung aus einer **älteren** Fassung wird angenommen. Was seither an der Datenbank
geändert wurde, holt die Anwendung danach nach.

**Vor dem Überschreiben legt die Anwendung eine Sicherung des aktuellen Standes an.** Wer
die falsche Datei erwischt hat, kommt zurück.

### Alles löschen

Ganz unten steht die vollständige Löschung. Sie entfernt sämtliche Fachdaten — Objekte,
Räume, Geräte, Messwerte, Abrechnungen samt abgelegten Belegen und fertigen Ausgabedateien —
und hinterlässt den Zustand einer Neuinstallation. Sicherungen bleiben liegen.

Sie verlangt zwei Bestätigungen, und die zweite ist der **Name Ihres Objekts**. Den tippt
man nicht aus Versehen ab, während daneben steht, was verloren geht.

**Ihr Konto und das Änderungsprotokoll bleiben.** Ohne Konto kämen Sie nicht mehr hinein,
und gerade der Eintrag über diese Löschung soll nachlesbar bleiben.

## Betrieb

Zu finden unter **Betrieb**, nur für Verwalter. Hier steht, ob die Anwendung wirklich
arbeitet — und zwar mit Zahlen.

**Die wichtigste Zeile ist die Erfassung.** Sie sagt, wie lange der letzte Messwert her ist.
Steht die Abfrage still, zeigen alle Kacheln weiterhin die zuletzt gespeicherten Werte und
sehen dabei aus wie immer; erst hier fällt auf, dass seit gestern nichts mehr hinzugekommen
ist.

Daneben stehen acht weitere Bereiche: Datenbank, Verbindungen, Verdichtung, Warteschlange,
Steuerung, Benachrichtigung, Sicherung und Platte. Jeder mit seiner Zahl, jeder mit einem
Zustand — und wo etwas nicht stimmt, mit einem Satz dazu, was das bedeutet.

**Der Gesamtzustand oben ist der schlechteste Einzelwert.** Lauter grüne Zeilen und eine rote
ergeben keine grüne Anwendung.

**Die Schwellen stehen in den Einstellungen** unter *Betrieb*. Was auf einem kleinen Rechner
normal ist, wäre auf einem großen ein Befund; deshalb entscheidet das nicht das Programm.

Wenn Sie ein Überwachungswerkzeug einsetzen: Unter *Für eine Überwachung* steht dieselbe
Auskunft als JSON.

## Zum Ausprobieren

Zu finden unter **Einstellungen**, ganz unten. Wenn Sie die Anwendung ansehen möchten, bevor
Sie ein Thermostat besitzen, legen Sie hier einen **Demo-Bestand** an.

Darin steckt eine vollständige Wohnung: sechs Räume, zehn Geräte an zwei Anlagen, zwei Jahre
Messwerte im Viertelstundentakt, drei Abrechnungen mit Kosten, Abschlägen, Ablesungen — und
alles, was die Anwendung daraus macht. Sie können jede Ansicht ausprobieren, ohne etwas
kaputt machen zu können.

**Er entsteht im Hintergrund** und braucht ein paar Minuten. Die Anwendung bleibt
währenddessen bedienbar; die Zahlen füllen sich nach und nach.

**Sie erkennen ihn sofort.** Über jeder Seite steht ein Band: Alle Werte dieses Objekts sind
erfunden, kein Gerät hat sie geliefert. Beim Objekt selbst steht dasselbe noch einmal.

**Er ist absichtlich nicht makellos.** Ein Gerät meldet keine Ventilstellung, eines hat eine
schwache Batterie, eines fällt jeden Monat für drei Tage aus, im Schlafzimmer wird gelüftet
— und ein Raum verbraucht in der letzten Abrechnung deutlich mehr, ohne mehr geheizt worden
zu sein. So sehen Sie, was die Anwendung in solchen Fällen sagt.

**Wieder loswerden** wird man ihn mit derselben Schaltfläche, dann heißt sie *entfernen*.
Danach ist er restlos weg.

**Haben Sie schon eigene Daten**, wird kein Demo-Bestand angelegt. Ein erfundenes Objekt
neben einem echten ließe sich hinterher nur von Hand auseinanderhalten.

## Einstellungen

> **Für Entwickler:** `config/reference.php` liegt nicht im Repository. Sie entsteht beim
> Aufwärmen des Zwischenspeichers und damit bei jedem `composer install`; ihr Inhalt hängt
> an den installierten Paketen. Sie dient der Entwicklungsumgebung als Vorlage für die
> Autovervollständigung und steuert nichts.

Zu finden unter **Einstellungen**, nur für Verwalter. Hier steht, was die Anwendung
annimmt, solange nichts anderes eingetragen ist — Sprache, Zeitzone, Währung, wie lange
Rohdaten aufbewahrt werden, wie oft die Geräte abgefragt werden und wie hartnäckig die
Anwendung eine Anlage anspricht, die gerade nicht antwortet.

### Eine Gruppe, eine Seite

Die erste Seite ist eine **Übersicht**: je Gruppe eine Kachel mit ihrem Zeichen, der Zahl
der Einstellungen darin und dem Hinweis, wie viele davon vom Vorgabewert abweichen. Ein
Klick führt auf die Gruppe; erst dort stehen die Eingabefelder.

Auf einer Gruppenseite steht unter dem Titel eine Reihe mit allen Gruppen. Damit kommen Sie
von jeder Gruppe in jede andere, ohne über die Übersicht zurückzugehen.

**Gespeichert wird immer nur die Gruppe, die Sie gerade vor sich haben.** Die übrigen
bleiben, wie sie waren.

### Was an jeder Einstellung steht

Unter jedem Eintrag steht, ob dort noch der Vorgabewert gilt oder wann ihn zuletzt jemand
geändert hat — und wer. Ein Wert, der zufällig dem Vorgabewert entspricht, ist etwas
anderes als einer, den niemand angefasst hat.

**Zurückstellen** steht als Schaltfläche neben dem geänderten Wert. Sie entfernt den
Eintrag, und es gilt wieder der Vorgabewert. Auch ein künftiger: Ändert sich die Vorgabe mit
einer neuen Fassung, wirkt sie dann sofort.

### Die Schreibweise der Dauern

Zwei Werte werden als **Dauer nach ISO 8601** eingetragen, weil eine Zahl ohne Einheit
mehrdeutig wäre:

| Eingabe | Bedeutung |
|---------|-----------|
| `PT5M` | fünf Minuten |
| `PT1H` | eine Stunde |
| `P30D` | dreißig Tage |
| `P10Y` | zehn Jahre |

Ein Wert, der nicht zu seiner Art passt, wird nicht übernommen; die übrigen werden
gespeichert. Die Meldung sagt das.

## Änderungsprotokoll

Zu finden unter **Protokoll**, ebenfalls nur für Verwalter. Es hält fest, wer wann was von
welchem auf welchen Wert geändert hat.

Es entsteht von selbst — niemand muss daran denken, etwas einzutragen. Filtern lässt es
sich nach Zeitraum, Konto und Gegenstand.

Drei Dinge, die dabei auffallen können:

- **Kennwörter und Geheimnisse stehen als geändert darin, aber ohne Wert.** Dass jemand ein
  Kennwort gewechselt hat, ist die Auskunft; welcher Hash dabei herauskam, ist keine.
- **Anmeldungen erzeugen keinen Eintrag.** Der Zeitpunkt der letzten Anmeldung schreibt
  sich bei jeder Anmeldung fort; ein Eintrag je Anmeldung ersäufte die Einträge, auf die es
  ankommt.
- **Der Eintrag nennt das Konto, wie es damals hieß.** Wird das Konto später gelöscht,
  bleibt die Spur trotzdem stehen.

**Das Protokoll lässt sich nicht ändern und nicht löschen.** Es gibt dafür keine Schaltfläche
und auch keine Adresse — ein Protokoll, das sich bereinigen lässt, belegt nichts.

## Woher ein Wert kommt

Jeder angezeigte Wert führt seine Herkunft mit. Sie steht dezent daneben und beantwortet
fünf Fragen, ohne dass man sie stellen muss:

| Angabe | Bedeutung |
|--------|-----------|
| **gemessen** | Vom Gerät geliefert, unverändert übernommen. |
| **abgeleitet** | Aus gemessenen Werten errechnet. |
| **importiert** | Aus einem fremden Dokument übernommen — Abrechnung, Zählerstand. |
| **hochgerechnet** | Auf einen Zeitraum fortgeschrieben, für den noch keine Werte vorliegen. |
| **eingetragen** | Von Hand erfasst. |

Eine **Hochrechnung** trägt zusätzlich eine Marke. Sie ist eine Aussage über die Zukunft
und wird nie wie eine Messung dargestellt — in der Oberfläche nicht und in keinem Export.

Ein **korrigierter** Wert zeigt seinen ursprünglichen Wert weiterhin an. Er wird nicht
überschrieben, sonst ließe sich die Korrektur später nicht mehr nachvollziehen.
