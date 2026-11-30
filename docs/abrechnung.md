# Abrechnung

Der Weg von der Jahresabrechnung im Briefkasten bis zu einem Prüfbericht, den man dem
Abrechnungsunternehmen vorlegen kann.

Was die Anwendung dabei **nicht** tut: Sie rechnet nicht ab, sie ersetzt keine
Rechtsberatung, und sie sagt nie, dass eine Abrechnung falsch ist. Sie rechnet nach und
benennt, was nicht zusammenpasst.

## Inhalt

- [Die Abrechnungsperiode](#die-abrechnungsperiode)
- [Kosten und Abschläge](#kosten-und-abschläge)
- [Erfassungsgeräte und Ablesungen](#erfassungsgeräte-und-ablesungen)
- [Ein Dokument einlesen](#ein-dokument-einlesen)
- [Werte prüfen und übernehmen](#werte-prüfen-und-übernehmen)
- [Nachrechnen](#nachrechnen)
- [Messung gegen Abrechnung](#messung-gegen-abrechnung)
- [Den Bericht erzeugen](#den-bericht-erzeugen)

## Die Abrechnungsperiode

**Abrechnung → Periode anlegen.** Eine Periode gehört zu einer Einheit und hat Beginn, Ende
und einen Namen.

**Beide Randtage gehören dazu** — der 30. November ist der letzte Tag der Abrechnung, nicht
der erste danach. Das ist die häufigste Fehlerquelle beim Anlegen und der Grund, warum es
hier ausdrücklich steht.

- **Überschneidungen werden abgewiesen.** Zwei Perioden über denselben Tag hießen, denselben
  Abschlag zweimal zu zählen.
- **Lücken sind erlaubt und werden angezeigt.** Ein Zeitraum ohne Abrechnung kommt vor; ihn
  zu verschweigen behauptete Vollständigkeit.
- Beim Anlegen steht die Folgeperiode als **Vorschlag** bereit: gleiche Länge, direkt
  anschließend.
- Die laufende Periode ist die, in die der heutige Tag fällt — nicht die zuletzt angelegte.

**Eine abgeschlossene Periode ist gegen Änderungen gesperrt.** Wer sie wieder öffnet, tut das
absichtlich, und beide Wechsel stehen im Änderungsprotokoll. Eine Abrechnung, an der sich
nach dem Abschluss unbemerkt etwas ändern lässt, belegt nichts.

## Kosten und Abschläge

An der Periode hängen die **Kostenarten** — Heizung, Warmwasser, Betriebskosten und was die
Abrechnung sonst ausweist — mit Betrag und, wo sinnvoll, mit der Verteilung.

Die **Abschläge** sind das, was Sie monatlich gezahlt haben. Fehlt für einen Monat ein Satz,
sagt die Anwendung das; sie schreibt den Vormonat **nicht** fort. Ein erfundener Abschlag
verschiebt am Ende die Guthabenrechnung.

Aus Kosten und Abschlägen entsteht die Gegenüberstellung: Was ist angefallen, was ist
gezahlt, was bleibt.

## Erfassungsgeräte und Ablesungen

Ein **Erfassungsgerät** ist ein Heizkostenverteiler oder Zähler an einem Heizkörper. Es hat
eine Nummer, einen Typ, eine Zuordnung zu einem Raum und eine Reihe von **Ablesungen**.

**Erfassungsgerät und Thermostat sind zwei verschiedene Dinge** am selben Heizkörper: Das
eine misst für die Abrechnung, das andere regelt und meldet an die Anwendung. Sie werden
getrennt geführt und nie miteinander verrechnet.

**Ein Gerätewechsel wird eingetragen, nicht überschrieben.** Wird ein Verteiler getauscht,
endet die Reihe des alten Geräts und die des neuen beginnt — mit dem Endstand des alten und
dem Anfangsstand des neuen. Ohne diesen Eintrag sähe der Jahresverbrauch aus wie ein Sturz
auf null.

## Ein Dokument einlesen

**Abrechnungsdokumente → Dokument hochladen.** Sie wählen die Einheit und die Datei; die
Periode können Sie gleich mitwählen oder nachtragen — zum Lesen wird sie nicht gebraucht, zur
Übernahme schon.

**Eine Abrechnung auf Papier fotografieren Sie ab.** Wählen Sie alle Aufnahmen auf einmal
aus: Sie ergeben **einen** Beleg, eine Aufnahme je Seite, in der Reihenfolge ihrer
Dateinamen. Der Text wird dann nicht gelesen, sondern erkannt — und jeder Wert, der so
entsteht, steht in der Prüfmaske als **erkannt** da. Prüfen Sie ihn gegen die Aufnahme
daneben: Eine Texterkennung verwechselt 8 und 6, 1 und 7.

**Was eine brauchbare Aufnahme ausmacht:** das Blatt flach und vollständig im Bild, gutes
Licht ohne Schlagschatten, von oben statt schräg. An einem Foto, auf dem der rechte Rand im
Schatten einer Mappe liegt, fehlt die Spalte mit den Beträgen — und was nicht im Bild ist,
kann keine Erkennung finden. Ein Scan mit Texterkennung ist immer die bessere Vorlage.

Was abgewiesen wird, und warum:

| Fall | Grund |
|------|-------|
| Weder PDF noch Aufnahme | Geprüft wird der Inhalt, nicht die Endung. Eine Textdatei mit der Endung `.pdf` ist keine Abrechnung. |
| Zu groß oder zu viele Seiten | Ein übergroßes Dokument bände die Auswertung, statt gelesen zu werden. |
| Dieselbe Datei zum zweiten Mal | Zwei Sätze erkannter Werte über denselben Sachverhalt — niemand wüsste, welcher gilt. |
| Kein passender Auswerter | Für die Abrechnung eines unbekannten Anbieters gibt es keinen Leser. Sie wird abgewiesen, statt geraten. |

**Zwei Absender, zwei Auswerter.** Im selben Umschlag liegen oft zwei Dokumente: die
Jahresrechnung des Wärme- und Wasserlieferanten und die Heizkostenabrechnung des
Abrechners. Das erste rechnet ab, was das Haus bezogen hat; das zweite verteilt dieselben
Kosten auf die Wohnungen. Reichen Sie sie als **zwei Belege** ein — jeder wird von dem
Auswerter gelesen, der ihn versteht.

**Die Zahlen des Hauses stehen neben Ihren.** „Gesamtkosten Heizungsanlage 40.000,00 EUR"
ist der Bezug der ganzen Liegenschaft, „Ihr Anteil an den Gesamtkosten 650,00 EUR" Ihrer.
Beide werden erkannt und getrennt geführt: Die Zahlen des Hauses erzeugen keinen
Kostenposten — sie sind die Grundlage, an der sich Ihre Verteilung nachrechnen lässt, und
dieselben, die unter *Liegenschaft* einzutragen sind.

**Der Name Ihrer Datei wird nicht als Pfad verwendet.** Im Archiv bekommt sie einen neu
vergebenen Namen; der ursprüngliche steht nur noch als Anzeige daneben. Das Archiv liegt
außerhalb des Webverzeichnisses und ist nur über die Anwendung erreichbar.

Ohne Oberfläche geht es auch:

```bash
php bin/console app:billing:import abrechnung.pdf 1
php bin/console app:billing:import abrechnung.pdf 1 --adopt
```

## Werte prüfen und übernehmen

Nach dem Lesen steht **jeder erkannte Wert einzeln** da — mit Seite, dem Originaltext, wie er
im Dokument steht, und dem, was die Anwendung daraus gelesen hat.

Zu jedem Wert entscheiden Sie:

| Entscheidung | Wirkung |
|--------------|---------|
| **Gilt** | Der Wert wird so übernommen |
| **Korrigieren** | Sie tragen den richtigen Wert ein; der Originalwert bleibt daneben stehen |
| **Verwerfen** | Der Wert wird nicht übernommen |

**Was nicht erkannt wurde, steht als nicht erkannt da.** Die Anwendung rät nicht und füllt
keine Lücke — eine geratene Zahl in einer Abrechnungssache ist das Erste, was jemand
angreift.

Erst **Übernehmen** schreibt die Werte in den Bestand. Bis dahin ändert das Dokument nichts.
Ein Dokument lässt sich verwerfen und erneut lesen, wenn der Auswerter inzwischen besser
geworden ist.

**Kein importierter Wert ohne Quelle:** Zu jeder übernommenen Zahl bleiben Datei, Seite,
Originalwert und Korrekturstatus abrufbar. Von jeder Zahl in einer Auswertung führt ein Weg
zurück auf die Seite im Dokument, aus der sie stammt.

## Nachrechnen

**Abrechnung → Nachrechnen.** Zwölf Regeln prüfen, ob die Zahlen der Abrechnung zueinander
passen — Summen gegen Einzelpositionen, Verteilungsschlüssel, Periodenlängen,
Verbrauchssprünge, geschätzte Ablesungen, Gerätewechsel im Zeitraum.

**Die Anwendung rechnet, sie bewertet nicht.** Ein Befund lautet „Die Summe der
Einzelpositionen weicht um 12,40 € vom ausgewiesenen Gesamtbetrag ab" — nicht „Die Abrechnung
ist falsch". Ob eine Abrechnung richtig oder rechtmäßig ist, festzustellen ist keine
Rechenaufgabe.

Jeder Befund nennt seinen Schweregrad, die betroffenen Werte und die Regel dahinter.

## Messung gegen Abrechnung

**Abrechnung → Messvergleich.** Hier steht die eigene Heizaktivität neben dem abgerechneten
Verbrauch — **nebeneinander, nie ineinander umgerechnet**.

Verglichen werden die Veränderungsraten: um wie viel Prozent sich die Heizaktivität
gegenüber der Vorperiode verändert hat und um wie viel Prozent der Verbrauch. Der Abstand
steht in Prozentpunkten.

Warum das so und nicht anders gerechnet wird, steht ausführlich in
[Die Verfahren](verfahren.md#warum-heizaktivität-nicht-in-verbrauch-umgerechnet-wird).

**Kein Vergleich ohne tragfähige Grundlage:** Deckt die eigene Messung zu wenig der Periode
ab oder fehlt die Vorperiode, gibt es keine Prozentzahl — sie sähe genauso überzeugend aus
wie eine belastbare.

## Den Bericht erzeugen

Sowohl das Nachrechnen als auch der Messvergleich führen zu einem **druckbaren Bericht**.

Er ist für ein Gespräch mit dem Abrechnungsunternehmen gemacht: Er nennt die Periode, die
geprüften Werte mit ihrer Herkunft, die Befunde mit ihrer Regel und die Grenzen der Aussage.
**Jede Prognose ist als Prognose gekennzeichnet**, und wo die Grundlage nicht reicht, steht
das statt einer Zahl.

Beim Drucken fallen Schaltflächen und Umschalter weg, und gedruckt wird auf Weiß — eine Karte
bleibt dabei zusammen. Ein Raum, dessen Befund auf der nächsten Seite steht, ist im Gespräch
genau die Stelle, an der jemand blättern muss.
