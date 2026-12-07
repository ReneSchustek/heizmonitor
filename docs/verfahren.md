# Die Verfahren

Diese Anwendung leitet aus Messwerten Aussagen ab: wann geheizt wurde, wie viel das Wetter
dazu beigetragen hat, was eine Abrechnungsperiode voraussichtlich kostet, welcher Raum aus
der Reihe fällt. **Jede dieser Aussagen ist eine Rechnung, und jede Rechnung steht hier.**

Der Grund ist einfach: Eine Zahl, deren Herkunft niemand nachvollziehen kann, ist im
Gespräch mit einem Abrechnungsunternehmen nichts wert. Wer eine Auswertung dieser Anwendung
vorlegt, soll erklären können, wie sie entstanden ist — ohne in den Quelltext zu sehen.

Alle Schwellen, die hier vorkommen, sind Einstellungen und stehen unter **Einstellungen** in
der Anwendung. Die genannten Werte sind die Vorgaben.

## Inhalt

- [Was gemessen wird](#was-gemessen-wird)
- [Heizintervalle](#heizintervalle)
- [Verdichtung](#verdichtung)
- [Heizgradtage](#heizgradtage)
- [Die fünf Hochrechnungsverfahren](#die-fünf-hochrechnungsverfahren)
- [Ausreißer](#ausreißer)
- [Warum Heizaktivität nicht in Verbrauch umgerechnet wird](#warum-heizaktivität-nicht-in-verbrauch-umgerechnet-wird)

## Was gemessen wird

Die Anwendung fragt die angebundenen Thermostate in einem festen Takt ab — in der Vorgabe
alle fünf Minuten — und speichert, was sie melden: gemessene Temperatur, eingestellter
Sollwert, Ventilstellung, Batteriestand, gemeldeter Heizzustand, Fensterkontakt,
Betriebsart.

**Gespeichert wird nur, was ein Gerät tatsächlich liefert.** Meldet ein Thermostat keine
Ventilstellung, entsteht dafür keine Zeile — kein Nullwert und kein fortgeschriebener
Vorwert. Alles Weitere in diesem Dokument setzt darauf auf: Eine Ableitung ist höchstens so
gut wie die Messreihe, aus der sie stammt, und eine Lücke bleibt eine Lücke.

Jeder Wert trägt mit, von welchem Gerät er stammt und wann er gemessen wurde.

## Heizintervalle

Ein Thermostat meldet Zustände, keine Zeiträume. Aus einer Folge von Messpunkten muss die
Anwendung ableiten, **von wann bis wann geheizt wurde**. Das ist die Grundlage jeder Aussage
über Heizdauer — und ein systematischer Fehler an dieser Stelle verfälscht alles Spätere,
ohne aufzufallen.

### Drei Stufen, weil nicht jedes Gerät dasselbe meldet

Die Anwendung wählt für jede Messreihe **eine** Stufe und hält sie durch:

| Stufe | Woran erkannt | Belegkraft |
|-------|---------------|------------|
| 1 | **Gemeldeter Heizzustand.** Das Gerät sagt selbst, ob es Wärme anfordert. Ein Intervall beginnt mit dem Wechsel auf „heizt" und endet mit dem Wechsel zurück. | am stärksten |
| 2 | **Ventilstellung.** Überschreitet die Öffnung die Schwelle (Vorgabe 10 %), läuft ein Intervall; unterschreitet sie sie, endet es. | mittel |
| 3 | **Ist und Soll.** Liegt die gemessene Temperatur eines Reglers um mehr als die Hysterese (Vorgabe 0,3 K) unter seinem Sollwert, wird geheizt. Ein Steigen wird nicht verlangt: Der Regler öffnet unter seinem Sollwert, und er misst in halben Grad. Meldet er, dass er vor einem Schaltpunkt vorheizt, zählt auch das; bis zum Schaltpunkt steht dabei noch der alte Sollwert da. | am schwächsten |

**Warum die Stufe für die ganze Reihe gilt und nicht je Messpunkt:** Ein Gerät, das
innerhalb eines Tages zwischen zwei Stufen hin und her wechselte, ergäbe Intervalle, die
sich nicht mehr miteinander vergleichen lassen — mal exakt gemeldet, mal aus dem
Temperaturverlauf geraten. Welche Stufe verwendet wurde, steht an jedem Intervall und an
jeder Auswertung, die es benutzt.

### Was kein Intervall ist

- **Kurze Ausschläge.** Was die Mindestdauer nicht erreicht (Vorgabe 10 Minuten), wird
  verworfen. Ein Ventil, das eine Minute lang zuckt, ist kein Heizvorgang.
- **Zeit ohne Messwerte.** Reißt die Messreihe länger ab als die Lückengrenze (Vorgabe
  30 Minuten), endet das Intervall dort. Es durchlaufen zu lassen wäre eine Behauptung über
  eine Zeit, für die keine Werte vorliegen. Ein so beendetes Intervall trägt den Vermerk —
  in der Auswertung ist es dann als abgebrochen erkennbar und nicht als kurz.

### Wiederholbar

Die Erkennung lässt sich jederzeit neu über die Rohdaten laufen lassen. Ändert sich das
Verfahren, ändern sich die Intervalle — solange die Rohdaten noch da sind. Jedes Intervall
führt die Fassung des Verfahrens mit, aus dem es entstanden ist; eine Auswertung über zwei
Fassungen sagt das.

## Verdichtung

Fünf-Minuten-Werte über zehn Jahre sind mehr als eine Million Zeilen je Gerät. Für eine
Jahresauswertung sind sie unbrauchbar — nicht wegen des Platzes, sondern wegen der Zeit, die
das Lesen kostet.

Ein nächtlicher Lauf verdichtet deshalb zu **Tageskennzahlen** und daraus zu
**Monatskennzahlen**:

| Kennzahl | Wie sie entsteht |
|----------|------------------|
| Mittelwert | Nach der Zahl der Messpunkte gewichtet |
| Kleinster und größter Wert | Aus den Rohwerten des Zeitraums |
| Median | Der Median der Messpunkte des Tages; über längere Zeiträume der Median der Tagesmediane |
| Minuten über und unter Sollwert | Aus den Abständen zwischen den Messpunkten, nicht aus ihrer Anzahl |
| Zahl der Messpunkte | **Steht immer dabei** |

**Warum die Zahl der Messpunkte dazugehört:** Ein Tagesmittel aus zwölf Punkten ist etwas
anderes als eines aus 288. Ohne die Zahl daneben sieht man den Unterschied nie — und hält
einen halb ausgefallenen Tag für einen gemessenen.

**Die Tagesgrenze folgt der Zeitzone des Objekts.** In UTC gerechnet schnitte ein Tageswert
in Deutschland im Sommer um zwei Uhr nachts ab und enthielte zwei Nächte halb.

**Der Lauf ist wiederholbar.** Zweimal derselbe Tag ergibt dasselbe Ergebnis und keine
zweite Zeile. Nur so lässt sich ein Rechenfehler später beheben, solange die Rohdaten noch
da sind.

**Die Aggregate überleben die Rohdaten.** Nach Ablauf der Aufbewahrungsfrist (Vorgabe zehn
Jahre) werden die Rohwerte gelöscht; Tages- und Monatskennzahlen bleiben. Auswertungen über
lange Zeiträume rechnen ohnehin aus ihnen — und an jeder Auswertung steht, ob sie aus
Rohdaten oder aus Aggregaten entstanden ist.

## Heizgradtage

„Es war kälter" ist keine Zahl. Heizgradtage machen eine daraus, nach dem in Deutschland
üblichen Verfahren (VDI 2067).

**Die Rechnung für einen Tag:**

1. Liegt das Tagesmittel der Außentemperatur **unter der Heizgrenze** (Vorgabe 15 °C), zählt
   der Tag. Sonst zählt er null.
2. Gezählt wird die Differenz zwischen **Raumbezugstemperatur** (Vorgabe 20 °C) und dem
   Tagesmittel.

Ein Tag mit 5 °C Tagesmittel zählt also 15 Kelvintage (Kd). Ein Tag mit 16 °C zählt nichts —
über der Heizgrenze wird nicht geheizt, und ein Grad Abstand zur Raumtemperatur ist dann
kein Heizbedarf. Ein Tag genau auf der Heizgrenze zählt ebenfalls nichts: „unter" heißt
unter.

Negative Werte gibt es nicht. Sie hießen gekühlt, und das tut hier niemand.

**Beide Grenzwerte stehen an jeder Auswertung, die Heizgradtage benutzt.** Zwei Summen aus
verschiedenen Heizgrenzen sind nicht vergleichbar; wer das nicht dazuschreibt, stellt
hinterher Äpfel gegen Birnen.

**Die Abdeckung gehört zur Summe.** Heizgradtage aus 200 von 365 Tagen sehen aus wie eine
Jahressumme und sind keine. Fehlen Tage, steht das dabei.

Wozu das Ganze: Ein milder Winter senkt den Verbrauch, ohne dass jemand sein Verhalten
geändert hätte. Erst der Verbrauch **je Heizgradtag** macht zwei Jahre vergleichbar.

## Die fünf Hochrechnungsverfahren

Mitten in einer Abrechnungsperiode ist die Frage: Was wird das Jahr kosten? Die Anwendung
beantwortet sie mit **fünf Verfahren nebeneinander** statt mit einer Zahl — und zeigt die
Spannweite.

**Warum fünf und nicht das beste:** Welches Verfahren am nächsten liegt, weiß man erst
hinterher. Nebeneinander gestellt zeigen sie, wie sicher die Sache ist: Liegen alle fünf
dicht beieinander, ist die Erwartung belastbar. Laufen sie weit auseinander, ist sie es
nicht — und genau das soll man sehen.

**Jedes Verfahren sagt selbst, ob es kann.** Fehlen ihm die Voraussetzungen, wird es nicht
angeboten und nennt den Grund. Es liefert dann **keinen** Ersatzwert.

### 1. Lineare Hochrechnung

Der bisherige Verbrauch, auf die Länge der Periode hochgerechnet.

*Braucht:* einen Zwischenstand mit Stichtag — sonst nichts.

Das Verfahren mit den wenigsten Annahmen: Es unterstellt, dass der Rest der Periode so
weitergeht wie der bisherige Teil. Für ein Abrechnungsjahr, das im Dezember beginnt, ist das
im Februar eine schlechte Annahme — die Heizsaison ist nicht repräsentativ für den Sommer.
Dafür ist es oft das einzige Verfahren, das im ersten Abrechnungsjahr überhaupt etwas sagen
kann.

### 2. Tagesmittel abgeschlossener Perioden

Der bisherige Verbrauch plus das, was die Resttage erfahrungsgemäß kosten.

*Braucht:* einen Zwischenstand **und** mindestens eine abgeschlossene Periode.

Klingt wie das lineare Verfahren, ist aber etwas anderes: Die lineare Hochrechnung schreibt
den Verlauf **dieser** Periode fort, dieses Verfahren nimmt für die Resttage den mittleren
Tagesverbrauch der **vergangenen** Perioden. Wer im Februar steht, bekommt damit nicht die
Heizsaison auf das ganze Jahr hochgerechnet.

### 3. Saisonale Hochrechnung

Der Zwischenstand, verteilt über die Heizsaison statt über den Kalender.

*Braucht:* einen Zwischenstand und eine eingerichtete Wetterquelle.

Ein Abrechnungsjahr verbraucht sich nicht gleichmäßig. Wer am 1. Dezember beginnt und Ende
Februar ein Viertel des Jahres hinter sich hat, hat weit mehr als ein Viertel des
Jahresverbrauchs hinter sich — die kalten Monate liegen am Anfang.

Dieses Verfahren rechnet deshalb nicht mit dem Anteil der **Tage**, sondern mit dem Anteil
der **Heizgradtage**: Sind bis zum Stichtag 60 % der Heizgradtage der Periode angefallen,
entsprechen die abgelesenen Einheiten 60 % des zu erwartenden Verbrauchs.

**Der Anteil kommt aus Wetterdaten, nicht aus der eigenen Heizaktivität.** Die eigene
Heizaktivität zur Verteilung des Verbrauchs heranzuziehen hieße, den Verbrauch von der
eigenen Messung abhängig zu machen — genau die Ableitung, die diese Anwendung nicht macht
(siehe unten).

### 4. Vorjahreswert

Die Erwartung „so viel wie im Vorjahr", auf die Länge dieser Periode gerechnet.

*Braucht:* eine abgeschlossene Vorperiode — **keinen** Zwischenstand.

Das einzige Verfahren, das schon am ersten Tag einer Periode etwas sagen kann. Was es sagt,
ist bescheiden: dass es wird wie zuletzt. Bei einem unveränderten Haushalt ist das oft die
beste verfügbare Aussage. Unterschiedliche Periodenlängen werden umgerechnet — ein Vorjahr
mit 366 Tagen gegen ein laufendes mit 365 ergäbe sonst eine Erwartung, die um einen Tag
danebenliegt.

### 5. Witterungsbereinigter Vorjahreswert

Der Vorjahreswert, um die Witterung dieses Jahres bereinigt.

*Braucht:* eine abgeschlossene Vorperiode und eine eingerichtete Wetterquelle.

Ein milder Winter senkt den Verbrauch, ohne dass jemand sein Verhalten geändert hätte. Wer
das Vorjahr ohne Bereinigung fortschreibt, erwartet in einem milden Jahr zu viel und in
einem strengen zu wenig — und hält den Unterschied hinterher für eine Verhaltens- oder
Abrechnungsfrage. Das Verfahren skaliert den Vorjahresverbrauch deshalb mit dem Verhältnis
der Heizgradtage. Für die noch kommenden Tage der laufenden Periode gilt dabei das Wetter ein
Jahr zuvor.

### Was danach steht

Nach Abschluss einer Periode hält die Anwendung fest, **welches Verfahren am nächsten lag**.
Über mehrere Jahre entsteht daraus eine Erfahrung, die niemand vorher haben konnte. Sie
ersetzt keine Auswahl — angeboten werden weiter alle Verfahren, die können.

**Jede Hochrechnung ist als Prognose gekennzeichnet** — in der Oberfläche und in jedem
Export.

## Ausreißer

Auf der Startseite steht ein Abschnitt „Was auffällt". Er nennt Räume, die im gewählten
Zeitraum aus der Reihe der übrigen fallen — bei der Heizdauer, der mittleren Temperatur oder
dem Abstand zwischen Ist und Soll.

**Die Rechnung:**

1. Über die Räume wird der **Median** der jeweiligen Kennzahl gebildet.
2. Dazu die **mittlere absolute Abweichung**: der Median der Abstände zum Median.
3. Auffällig ist ein Raum, dessen Abstand zum Median **mehr als das Dreifache** dieser
   Abweichung beträgt.

**Warum Median und nicht Mittelwert:** Mittelwert und Standardabweichung zieht genau der
Ausreißer mit, den sie finden sollen. Ein Raum mit der zehnfachen Heizdauer hebt den
Mittelwert so weit an, dass er selbst nicht mehr auffällt — und schiebt dafür die
unauffälligen Räume an den Rand.

**Sonderfall:** Ist die mittlere absolute Abweichung null — der häufige Fall, wenn fünf von
sechs Räumen gar nicht heizen —, tritt die mittlere Abweichung an ihre Stelle. Sonst bliebe
der eine heizende Raum unerkannt. Sind alle Zahlen gleich, gibt es keinen Ausreißer.

**Was nicht verglichen wird:**

- **Weniger als vier vergleichbare Räume.** Ein Median aus drei Zahlen findet keinen
  Ausreißer, er erklärt einen zum Ausreißer.
- **Räume mit halb leerem Zeitraum.** Wer die halbe Woche nichts gemeldet hat, hat die halbe
  Heizdauer — das ist eine Datenlücke und kein Verhalten.

**Ein Ausreißer wird beschrieben, nicht erklärt.** Dort steht, was verglichen wurde, wie weit
der Raum entfernt liegt und wie er sich gegenüber seinem eigenen Vorzeitraum verhalten hat —
kein Satz über eine Ursache. Ein Bad heizt länger, weil es ein Bad ist, oder weil ein Fenster
offen steht; in den Zahlen sieht beides gleich aus.

Der Vergleich mit dem eigenen Vorzeitraum **löst nie einen Ausreißer aus**. In einer kalten
Woche verdoppeln alle Räume ihre Heizdauer, und wer daraus einen Ausreißer machte, meldete
das Wetter.

## Warum Heizaktivität nicht in Verbrauch umgerechnet wird

Das ist die wichtigste Aussage dieses Dokuments.

Die Anwendung kennt zwei Größen, die beide „wie viel geheizt wurde" beschreiben:

- **Heizaktivität** — aus den eigenen Messungen abgeleitete Heizdauer, in Stunden.
- **Verbrauch** — die Einheiten, die das Abrechnungsunternehmen abgelesen hat.

**Sie werden nie ineinander umgerechnet.** Es gibt keinen Faktor, mit dem sich Heizstunden in
Verbrauchseinheiten überführen ließen, und jeder, den man ansetzte, wäre erfunden. Ein
Heizkostenverteiler misst nicht Zeit, sondern die Temperatur am Heizkörper; wie viel eine
Stunde Heizen anzeigt, hängt an Vorlauftemperatur, Heizkörpergröße, Raumtemperatur und der
Bauart des Verteilers.

**Was stattdessen geschieht:** Beide Reihen werden **mit sich selbst** verglichen, nie
miteinander. Verglichen werden die **Veränderungsraten** — wie viel Prozent mehr oder weniger
Heizaktivität gegenüber der Vorperiode, und wie viel Prozent mehr oder weniger Verbrauch. Der
Abstand zwischen beiden steht in **Prozentpunkten**.

Ein Beispiel: Die Heizaktivität ist um 5 % gestiegen, der abgerechnete Verbrauch um 40 %. Die
Anwendung meldet einen Abstand von 35 Prozentpunkten und nennt ihn auffällig. Sie behauptet
**nicht**, dass die Abrechnung falsch ist — der Abstand kann auch von einem
Verteilerwechsel, einer veränderten Vorlauftemperatur oder einer geänderten Verteilung im
Haus kommen. Er ist ein Anlass zur Rückfrage, mehr nicht.

**Ohne tragfähige Grundlage gibt es keinen Vergleich.** Deckt die eigene Messung zu wenig der
Periode ab, wird keine Prozentzahl ausgegeben — sie sähe genauso überzeugend aus wie eine
belastbare. Ebenso wenig ohne Vorperiode: Eine Veränderungsrate braucht zwei Werte.

**Der Grund für diese Zurückhaltung ist praktisch, nicht theoretisch.** Eine erfundene
Umrechnung wäre das Erste, was ein Abrechnungsunternehmen angreift — und mit ihr fiele die
ganze Auswertung. Was hier steht, soll einer Rückfrage standhalten.
