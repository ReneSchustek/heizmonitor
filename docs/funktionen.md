# Funktionen im Einzelnen

Was die Anwendung tut, wie sie sich verhält und warum. Die Bedienung Schritt für Schritt
steht im [Handbuch](handbuch.md), die Einrichtung unter [Installation](installation.md),
Konfiguration und Befehle in der [Referenz](referenz.md).

## Architektur

Klassische Symfony-Schichtung: `Controller / Command / MessageHandler → Service →
Repository → Entity`.

Alles, was die Anwendung verlässt, liegt hinter einem Interface:

| Port | Erste Umsetzung |
|------|-----------------|
| `SmartHomeProviderInterface` | FRITZ! über die AHA-HTTP-Schnittstelle |
| `WeatherProviderInterface` | offener Wetterdienst, ohne Schlüssel |
| `BillingDocumentParserInterface` | Auswerter für deutsche Heizkostenabrechnungen |
| `NotificationProviderInterface` | E-Mail, Webhook, ntfy, Gotify |

Kein Herstellerbegriff verlässt seinen Anbindungsordner. Weitere Anbieter (Home Assistant,
Tado, Netatmo) sind damit eine neue Klasse, kein Umbau. Dasselbe gilt für weitere
Abrechner und für spätere Erweiterungen um Strom, Gas, Wärmepumpe oder Photovoltaik.

## Oberfläche

Ruhig, klar, benutzbar: kleine Ecken, keine Schlagschatten, Flächen trennen sich über Farbe
und Haarlinie. Seitenleiste links, darüber ein Kopf mit Titel und einer Zeile, die sagt, was
man hier tut.

**Eine Seite trägt einen Zweck.** Wo mehreres zusammenkäme, führt eine Übersicht aus Kacheln
auf Unterseiten, und unter dem Seitenkopf steht eine Reihe, die zwischen ihnen wechselt —
Verweise, keine Reiter: Jede Unterseite hat ihre eigene Adresse, steht im Verlauf und lässt
sich weitergeben. So sind die Einstellungen gegliedert (eine Gruppe, eine Seite), die
Schnittstelle (Token und Endpunktverzeichnis), die Abrechnungsperiode (Saldo, Kosten,
Verbrauch, Hochrechnung), der Raum (Zustand, Verlauf, Abrechnung), die Struktur
(Einheiten, eine Einheit mit ihren Räumen, Gebäude), die Auszeit (Angaben, Geräte) und die
Prüfmaske eines Abrechnungsdokuments, die eine Seite des Originals je Seite zeigt.

**Wo eine Seite eine Seite bleibt, liegen die Abschnitte auf Reitern:** Hilfe, zweiter
Faktor, Auffälligkeiten. Ein Reiter ist ein Verweis auf eine Sprungmarke, das Blatt dahinter
steht über `:target` offen: kein JavaScript, die Adresse bleibt weitergebbar, und ohne CSS
stehen alle Blätter untereinander da. Die Reiterreihe steht in jedem Blatt, damit der offene
Reiter ohne eine Regel je Thema markiert ist. Kein `role="tab"`: Das verspräche eine
Bedienung mit den Pfeiltasten, die ohne Skript nicht kommt.

Startseite und Betriebsseite bekommen **keine** Reiter. Sie sind Tafeln, die man überfliegt:
Was hinter einem Reiter liegt, sieht niemand, und eine Störung, die niemand sieht, ist der
Fehler, den diese Seiten verhindern sollen.

**Hell und dunkel sind gleichwertig belegt.** Ohne Entscheidung bleibt die Anwendung
hell; wer sich festlegt, bekommt ein Cookie, ohne eine Zeile JavaScript. Beide
Belegungen führen denselben Satz Farbrollen, und ein Test hält das: Ein Name, der nur in
einer Belegung steht, bricht die Seite genau dort, und das fällt sonst erst beim Benutzer auf.

**Nichts wird von fremden Servern geladen.** Roboto Flex und Roboto Mono liegen als
Schriftdateien im Repository (`assets/fonts/`, SIL Open Font License), ebenso der
Importmap-Polyfill. Eine Seite, die eine fremde Adresse aufruft, meldet ihren Besucher dort
an, auch wenn sie nur eine Schrift holt.

**Die Zeichen liegen als SVG im Repository** (`assets/icons/`, Font Awesome Free 6, Icons
unter CC BY 4.0) und werden in die Seite eingebettet. Keine Zeichenschrift: Sie lüde hundert
Zeichen, um zwanzig zu zeigen, und ein Zeichen, das als Buchstabe kommt, liest eine
Sprachausgabe mit. Eingebettet erbt es die Schriftfarbe und passt damit in beide
Belegungen.

**Barrierefreiheit ist eingebaut, nicht nachgereicht:** Sprunglink zum Inhalt, gezeichneter
Fokus auf jedem Bedienelement, Statusangaben nie allein über die Farbe, Rückmeldungen in
einem Bereich, den eine Sprachausgabe ankündigt.

**Die Anwendung spricht Deutsch und Englisch.** Die Sprache hängt am Konto und wird im
Profil gewählt; sie wirkt sofort, ohne neue Anmeldung. Wer noch kein Konto hat, bekommt den
Vorschlag seines Browsers; angeboten wird nur, wofür ein Katalog vorliegt. In der Adresse
steht keine Sprachkennung: Ein `/en/anmelden` wäre eine zweite Adresse für dieselbe Seite.

**Auch die Konsole spricht die Sprache der Installation.** Sie hat keinen angemeldeten
Benutzer und folgt deshalb der Einstellung `general.locale`, derselben, die ein neues Konto
bekommt. Was eine Maschine liest, bleibt davon unberührt: `app:health --json` gibt weiter
JSON aus, und der Rückgabewert eines Befehls ändert sich nicht.

Zahlen- und Datumsformate folgen der Sprache, **die Einheit bleibt °C**; eine Umrechnung
nach Fahrenheit wäre eine Entscheidung mit Folgen für jede gespeicherte Zahl. Und die
Formularbezeichnungen deutscher Abrechnungen bleiben deutsch, mit englischer Erläuterung
daneben: Sie stehen so auf dem Papier, das der Benutzer vor sich hat.

**Jeder sichtbare Text steht in einem Übersetzungskatalog** (`translations/`). Vier Tests
sorgen dafür, dass das so bleibt: Zwei schlagen fehl, sobald eine Vorlage einen festen
Farbwert oder einen deutschen Satz enthält; die beiden anderen halten die Kataloge Schlüssel
für Schlüssel gegeneinander und melden jeden Schlüssel, den eine Vorlage benutzt, ohne dass
er irgendwo steht.

**Das Zeichen der Anwendung steht auf einem hellen Plättchen**, in der hellen wie in der
dunklen Belegung demselben. Es ist dunkelblau auf hell gezeichnet; auf dunklem Grund stünde
sonst entweder ein weißer Kasten oder ein dunkles Zeichen, das niemand sieht.

### Hilfe

Eine Seite **Hilfe** führt die zwölf Themen der Anwendung auf, je eines mit einer knappen
Antwort: Übersicht, Struktur, Verbindungen und Geräte, Messwerte und Heizzeiten, Auswertung,
Steuerung, Abrechnung, Hochrechnung, Wetter, Hinweise, Betrieb, Konto.

**Im Seitenkopf steht ein Fragezeichen**, das auf das Thema der jeweiligen Seite springt:
dort, wo jemand gerade liest, und nicht am Fuß der Seite. Es trägt eine Beschriftung für die
Sprachausgabe; ein Fragezeichen allein ist für sie nichts.

Die Hilfe ersetzt das Handbuch nicht, sie greift vor: Hier stehen Absätze, dort Kapitel. Am
Ende der Seite steht der Weg zum Handbuch, als Verweis, sobald eine Quelltextadresse
eingetragen ist, sonst als Pfad im Auslieferungsstand.

### Fußzeile

Unter jeder Seite stehen Name und Fassung, die Lizenz und die Verweise auf Impressum und
Datenschutzerklärung. **Ein Verweis steht nur da, wenn es sein Ziel gibt:** ohne
eingetragenen Betreiber kein Impressum, ohne eingetragene Adresse kein Verweis auf den
Quelltext.

### Impressum und Datenschutzerklärung

Beide Seiten sind **ohne Anmeldung erreichbar**: Wer wissen will, wer eine Anwendung
betreibt und was sie mit seinen Daten tut, soll sich dafür nicht erst anmelden müssen.

Die Angaben des Betreibers (Name, Firma, Anschrift, E-Mail) stehen unter **Einstellungen →
Rechtliches** und **nicht im Quelltext**. Der Grund ist einfach: Diese Anwendung wird als
offener Quelltext ausgeliefert, und jede Installation hat einen anderen Betreiber. Eine
mitgelieferte Anschrift trüge jeder Fremdnutzer als seine eigene aus.

Die Datenschutzerklärung beschreibt, was diese Anwendung führt (Konten, Messwerte, Geräte,
Abrechnungen, Protokoll), wie lange sie es hält, wie gelöscht wird — und was den Server
verlässt: im Regelbetrieb nichts. Wetterabruf und Benachrichtigungen sind die beiden
einschaltbaren Wege nach außen, beide abschaltbar.

## Anmeldung und Rollen

**Keine Seite ohne Anmeldung.** Gesperrt ist die Vorgabe; öffentlich sind nur die
Anmeldeseite, der Gesundheitsendpunkt und die Umschaltung des Erscheinungsbildes. Wer eine
Adresse errät, kommt genauso wenig hinein wie jemand ohne Verweis. Geprüft wird an jedem
Endpunkt, nicht in der Menüführung.

Zwei Rollen genügen:

| Rolle | Darf |
|-------|------|
| `ROLE_ADMIN` | alles, einschließlich fremder Konten |
| `ROLE_VIEWER` | Auswertungen lesen und das eigene Profil pflegen |

**Das erste Konto entsteht auf der Konsole**, nicht über einen Einrichtungsassistenten. Ein
offener Assistent im Netz gehört dem, der die Adresse zuerst aufruft:

```bash
php bin/console app:user:create ihre@adresse.example "Ihr Name" --role=admin
php bin/console app:user:promote ihre@adresse.example viewer
php bin/console app:user:password ihre@adresse.example
php bin/console app:user:disable ihre@adresse.example
php bin/console app:user:disable ihre@adresse.example --enable
php bin/console app:user:2fa:disable ihre@adresse.example
php bin/console app:secrets:rekey
```

**Ein Wechsel von `APP_SECRET`** macht alle abgelegten Geheimnisse unlesbar: Der Schlüssel
wird daraus abgeleitet. Das sind der zweite Faktor der Konten, die Kennwörter der
Verbindungen und die Geheimnisse der Versandwege und Ereignisziele. Der Weg ist: neues
Geheimnis eintragen, `app:secrets:rekey` aufrufen, das bisherige verdeckt eingeben. Der
Befehl liest mit dem alten und schreibt mit dem neuen. Ohne ihn wäre `APP_SECRET` ein Wert,
den man nie wieder anfassen kann.

**Was die Anmeldung nicht verrät.** Ein falsches Kennwort und eine unbekannte Adresse
erzeugen dieselbe Antwort. Ein gesperrtes Konto wird erst *nach* der Kennwortprüfung
abgewiesen; sonst antwortete die Anwendung für gesperrte Konten messbar früher, und wer die
Zeiten misst, fände heraus, welche Adressen es gibt.

**Gegen Durchprobieren** zählen zwei Zähler getrennt: fünf Fehlversuche je Konto und
fünfundzwanzig je Absenderadresse, jeweils in einer Viertelstunde. Danach antwortet die
Anmeldung mit 429. Die Zähler stehen unter einem Streuwert, nicht unter der Adresse selbst.

### Zweiter Faktor

Ein gestohlenes Kennwort allein genügt nicht. Jedes Konto schaltet im Profil selbst ein,
was es zusätzlich verlangt:

| Verfahren | Wofür |
|-----------|-------|
| **Zeitcode** | Eine Authenticator-App erzeugt alle 30 Sekunden einen sechsstelligen Code. Der QR-Code zur Einrichtung entsteht in der Anwendung selbst — das gemeinsame Geheimnis verlässt den Rechner nie. |
| **Ersatzcodes** | Acht Codes für den Fall, dass das Telefon fehlt. Jeder gilt genau einmal; sie werden einmal angezeigt und danach nur noch gehasht abgelegt. |
| **Code per E-Mail** | Rückfallebene, je Konto abschaltbar. Der Versand läuft über die Warteschlange und hält die Anmeldung nicht auf. |

Die abgelegten Geheimnisse sind verschlüsselt; der Schlüssel wird aus `APP_SECRET`
abgeleitet. **Wer `APP_SECRET` wechselt, macht sie damit unlesbar**. Die Anmeldung bricht
dann ab, statt den zweiten Faktor stillschweigend zu überspringen. Der Weg zurück ist der
Konsolenbefehl `app:user:2fa:disable`.

### Passkey

Ein Passkey ersetzt Kennwort und zweiten Faktor zugleich: Das Gerät gibt ihn erst frei,
wenn es den Benutzer selbst geprüft hat: durch Fingerabdruck, Gesicht oder
Gerätekennwort.

Mehrere Passkeys je Konto sind möglich, jeder mit Namen, Zeitpunkt der Anlage und letzter
Verwendung. Sie werden im Profil eingetragen, umbenannt und einzeln entfernt. **Der letzte
Anmeldeweg eines Kontos lässt sich nicht entfernen**: Ein Konto ohne Kennwort und ohne
Passkey wäre für niemanden mehr erreichbar, auch nicht für einen Verwalter.

Ein Passkey gehört zu genau einem Gastgebernamen. Er steht in `WEBAUTHN_RP_ID` und kommt
nie aus der Anfrage; nach einem Wechsel des Namens müssen alle Passkeys neu eingetragen
werden. Der Browser gibt einen Passkey ausschließlich über eine verschlüsselte Verbindung
heraus.

## Einstellungen, Protokoll und Herkunft

Drei Querschnittsmechanismen, die vor dem ersten Fachdatensatz stehen — sie lassen sich
nicht nachrüsten, ohne jede bereits entstandene Zeile erneut anzufassen.

**Einstellungen.** Kein Fachwert steht als Konstante im Code. Die Vorgabewerte liegen in
`config/packages/app_settings.yaml`, nicht in der Datenbank: Eine frische Installation ist
damit sofort lauffähig, und ein Wert, den niemand angefasst hat, braucht keine Zeile in der
Tabelle. Gelesen wird getippt: `getInt()`, `getBool()`, `getDuration()`, `getDecimal()`,
`getText()`. Ein `get()` mit gemischtem Rückgabetyp gibt es nicht.

In der Oberfläche steht jede Gruppe auf einer eigenen Seite; die Übersicht nennt je Gruppe,
wie viele Werte dort vom Vorgabewert abweichen. Auch die Gruppen sind beschrieben und nicht
bloß benannt; Reihenfolge und Zeichen stehen in derselben Datei. Eine Einstellung, deren
Gruppe dort fehlt, bricht beim Aufbau des Verzeichnisses; sie bekäme sonst eine Seite ohne
Titel und ohne Weg dorthin.

**Änderungsprotokoll.** Wer hat wann was von welchem auf welchen Wert geändert. Es entsteht
über einen Doctrine-Listener und nicht über Aufrufe an dreißig Stellen im Code: Ein
Protokoll, das jede Schreibstelle selbst füllt, ist so vollständig wie die Aufmerksamkeit
der unaufmerksamsten Stelle. Eintragspflichtig ist, was ein `#[Auditable]` trägt. Messwerte
tragen es nicht: Sie ändern sich nie.

Das Protokoll ist über die Oberfläche lesbar und filterbar, **nicht änderbar und nicht
löschbar**. Es führt keinen Fremdschlüssel auf das Konto: Wer ein Konto löscht, löschte
sonst die Spur, die von ihm übrig ist. Kennwörter und Geheimnisse erscheinen als geändert,
aber ohne Wert.

**Herkunft.** Jeder Wert führt mit, wie er zustande kam: gemessen, abgeleitet, importiert,
hochgerechnet oder eingetragen, dazu die Herkunftsangabe, der Zeitpunkt, der Originalwert
und der Korrekturstatus. Eine Korrektur überschreibt den ursprünglichen Wert nicht.
**Ein angezeigter Wert ohne Herkunft ist ein Befund.**

## Objekte, Einheiten und Räume

Vier Ebenen, von denen eine überspringbar ist:

| Ebene | Wofür |
|-------|-------|
| **Objekt** | Haus, Wohnung, Ferienwohnung. Trägt Zeitzone und Währung selbst und schlägt damit die globale Einstellung. |
| **Gebäude** | Fasst mehrere Einheiten zusammen. **Optional** — eine einzelne Wohnung erzwingt kein Gebäude. |
| **Einheit** | Die Wohnung, auf die sich eine Abrechnung bezieht. |
| **Raum** | Der Ort, an dem gemessen und geheizt wird. Mit Farbe, Zeichen und selbst gewählter Reihenfolge. |

**Gelöscht wird nur, was nichts trägt.** Sobald etwas daran hängt, weist die Anwendung das
Entfernen ab, nennt Art und Anzahl und bietet stattdessen Deaktivieren an. Ein deaktivierter
Raum verschwindet aus der aktuellen Ansicht und bleibt in Auswertungen vergangener Zeiträume
vollständig sichtbar; ein gelöschter machte jede Auswertung unlesbar, die ihn enthält.

Durchgesetzt wird das nicht nur im Programm: Die Fremdschlüssel stehen auf `ON DELETE
RESTRICT`. Eine Regel, die nur im Code steht, hält so lange, wie niemand daran
vorbeischreibt.

**Mehrere Objekte** sind von Anfang an möglich: Eine zweite Immobilie ist kein Sonderfall,
sondern derselbe Fall zweimal. Wer genau ein Objekt führt, sieht davon nichts: Der
Umschalter erscheint erst ab dem zweiten.

## Verbindungen

Eine **Verbindung** ist der Zugang zu einer Anlage im Haus: Adresse, Benutzername,
Kennwort und die Frage, wie oft abgefragt wird. Mehrere je Objekt sind der Normalfall: Ein
Haus mit zwei Anlagen braucht zwei Zugänge, und eine Anwendung, die nur eine kennt, zwingt
zu einer zweiten Installation.

**Die Anlage gehört nicht ins Internet.** Erreicht wird sie über das Heimnetz; läuft die
Anwendung woanders, führt der Weg über einen Tunnel und nicht über eine Portfreigabe. Der
Hinweis steht in der Oberfläche unmittelbar bei dem Feld, in das die Adresse eingetragen
wird. In der Dokumentation läse ihn niemand, der gerade eine Adresse eintippt.

**Das Kennwort liegt verschlüsselt.** In der Spalte steht der Geheimtext, im Arbeitsspeicher
der Klartext; entschlüsselt wird beim Laden, verschlüsselt an genau einer Stelle. Ein leeres
Kennwortfeld beim Bearbeiten heißt „unverändert" und nicht „gelöscht".

**Der Verbindungstest sagt, was nicht ging.** Vier Ausgänge lassen sich unterscheiden:

| Ergebnis | Was zu tun ist |
|----------|----------------|
| Verbunden | Nichts. Angezeigt werden zusätzlich die Fassung der Firmware und die Zahl der gefundenen Geräte. |
| Anmeldung abgelehnt | Benutzername oder Kennwort prüfen. |
| Nicht erreichbar | Adresse prüfen, und ob die Anlage überhaupt läuft. |
| Zeitüberschreitung | Später erneut versuchen; die Anlage war zu langsam. |

Eine pauschale Meldung „Verbindung fehlgeschlagen" gibt es nicht. Sie ließe den Benutzer
raten, ob er die Adresse oder das Kennwort korrigieren muss.

**Wiederholt wird nur, was Aussicht hat.** Eine Zeitüberschreitung führt zu einer begrenzten
Zahl weiterer Versuche mit wachsendem Abstand; ein abgelehntes Kennwort führt zu keinem
einzigen: Es wird beim zweiten Mal nicht richtig, und die Anlage sperrt nach einigen
Fehlversuchen für Minuten.

**Nach mehreren Fehlschlägen hintereinander gilt eine Verbindung als gestört** und wird
nicht weiter abgefragt, bis jemand sie in der Oberfläche wieder freigibt. Sie steht danach
auf „ungeprüft" und nicht auf „in Ordnung": Behauptet würde sonst etwas, das niemand
nachgesehen hat. Ohne diese Bremse liefe die Anwendung stundenlang gegen eine
ausgeschaltete Anlage und füllte das Protokoll mit Meldungen, die die wichtigen verdecken.

Jeder Fehlschlag wird protokolliert: Zeitpunkt, Verbindung, Art des Fehlers. **Niemals das
Kennwort und niemals die Sitzungskennung**; ein Test belegt das.

## Geräte

Ein **Gerät** ist ein Thermostat, ein Schalter oder ein Sensor hinter einer Verbindung.

**Gefunden ist nicht übernommen.** „Geräte suchen" fragt die Anlage und legt von sich aus
nichts an; angelegt wird, was jemand ankreuzt, mit dem Raum in derselben Maske. Eine
Anlage kennt oft Geräte, die niemanden interessieren: die Steckdose der Waschmaschine, ein
Zwischenstecker im Keller. Wer alles übernimmt, füllt die Messwerte mit Zahlen, die keiner
ansieht, und die Räume mit Einträgen, die keiner wollte.

**Die Kennung der Anlage gilt je Verbindung, nicht global.** Zwei Anlagen dürfen dieselbe
Kennung führen; sie vergeben sie unabhängig voneinander.

**Zweimal suchen erzeugt keine Dubletten.** Bereits übernommene Geräte stehen in der Liste,
sind aber nicht erneut auswählbar: Wer sucht, will sehen, was da ist, nicht nur, was fehlt.

**Der Typ wird aus den Fähigkeiten abgeleitet**, nicht aus dem Modellnamen. Ein Modellname
ändert sich mit jeder Baureihe; was ein Gerät kann, meldet es dagegen selbst. Ein Gerät ohne
bekannte Fähigkeit wird trotzdem angeboten, mit dem Hinweis, dass die Anwendung damit
nichts anfangen kann.

### Abgleich

`app:devices:sync` und eine Schaltfläche an der Verbindung gleichen ab, was die Anlage
meldet. Vier Fälle werden unterschieden:

| Fall | Was geschieht |
|------|---------------|
| Neues Gerät gefunden | Es wird als Kandidat angeboten. Angelegt wird es nicht. |
| Gerät nicht mehr gemeldet | Es wird als solches gekennzeichnet und zum Abschalten vorgeschlagen. **Die Messwerte bleiben vollständig.** |
| An der Anlage umbenannt | Der neue Name wird vorgeschlagen. Ein hier vergebener Name hat Vorrang und wird nicht angetastet. |
| Fähigkeiten geändert | Sie werden übernommen und stehen im Änderungsprotokoll. Was ein Gerät kann, bestimmt das Gerät. |

### Augenblicklicher Stand

Gerätedetail und Raumansicht holen die Werte **auf Abruf**. Es gibt keinen Hintergrundtakt,
der die Anlage befragt, während niemand hinsieht. Was dabei entsteht, ist eine
Momentaufnahme und keine Messung: Sie wird angezeigt und nicht gespeichert.

**Angezeigt wird ausschließlich, was das Gerät liefert.** Ein Gerät ohne Ventilrückmeldung
hat keine Ventilzeile: nicht 0 %, nicht „–", sondern die Zeile gar nicht. Eine Null wäre
die Aussage, das Ventil sei geschlossen, und die hat niemand gemacht. Ein nicht
erreichbares Gerät zeigt keinen alten Wert, sondern dass nichts zu holen war. **An jedem
Wert steht der Zeitpunkt der Abfrage**: Ein Wert ohne Zeitangabe ist wertlos.

Ein Raum darf beliebig viele Thermostate haben. Über die **gemessenen** Temperaturen wird
gemittelt, über die **Sollwerte nicht**: Zwei Thermostate mit 18 und 22 Grad ergeben keinen
Raum mit 20 Grad Soll, sondern einen Widerspruch, und der bleibt sichtbar.

**Ein Raumwechsel gilt ab jetzt.** Bereits aufgezeichnete Werte bleiben dem Raum zugeordnet,
in dem sie entstanden sind; sonst verschöbe ein Umzug rückwirkend jede Auswertung.

**Ein Gerät wird nie selbsttätig gelöscht.** Es kann leere Batterien haben, getauscht oder
abgemeldet worden sein; von außen sehen alle drei Fälle gleich aus. Wer daraus löscht,
zerstört beim ersten davon eine Messreihe.

## Messwerte

Ab hier wächst der Bestand, der alles Weitere trägt.

**Der Schnitt folgt der Größenordnung.** Fünf-Minuten-Takt, zwanzig Geräte, sechs Metriken
sind rund zwölf Millionen Zeilen im Jahr. Ein Messwert trägt deshalb Gerät, Zeitpunkt,
Metrik, Wert, Einheit und Herkunft, und sonst nichts.

**Ein Messwert wird nie verändert und nie überschrieben.** Es gibt dafür keinen Weg in der
Anwendung. Fehlt ein Wert in der Antwort der Anlage, entsteht keine Zeile: kein Nullwert,
keine Wiederholung des letzten Werts. Der Zeitpunkt ist der **Messzeitpunkt**, nicht der
Schreibzeitpunkt.

**Doppelte Zustellung ändert nichts.** Gerät, Metrik und Zeitpunkt bilden einen eindeutigen
Schlüssel; dieselbe Nachricht zweimal verarbeitet erzeugt genau einen Wert.

**Der Raum steht nicht am Messwert.** Er hängt am Gerät, und ein Gerät kann umziehen. Welcher
Raum es damals war, steht in einer schmalen Tabelle mit Zeiträumen. Damit bleibt eine
Auswertung des letzten Winters richtig, auch wenn das Thermostat inzwischen im Bad hängt.

### Der Abfrage-Kreislauf

| Schritt | Was geschieht |
|---------|---------------|
| Takt | Ein Zeitplan stößt jede Minute an — das kürzeste wählbare Intervall. |
| Auswahl | Fällig ist, was aktiv, nicht gestört und dessen Termin erreicht ist. |
| Auftrag | Je fällige Verbindung eine Nachricht. Eine Anlage, die nicht antwortet, hält die übrigen nicht auf. |
| Abfrage | Sperre je Verbindung, ein Aufruf für alle Geräte, ein Schreibvorgang für alle Werte. |
| Termin | Der nächste Termin wird gesetzt — **auch nach einem Fehlschlag.** Sonst bliebe eine ausgefallene Anlage dauerhaft fällig. |

Das Intervall ist wählbar zwischen einer Minute und einer Stunde, global und je Verbindung.
Die Auswahl nennt zu jedem Wert die Datenmenge, die er im Jahr erzeugt: Wer den Minutentakt
wählt, soll wissen, dass er das Sechzigfache des Stundentakts schreibt.

## Startseite

Wer die Anwendung öffnet, sieht in fünf Sekunden, wie warm es ist, was eingestellt ist und
ob etwas nicht stimmt — und darunter, ohne die Seite zu wechseln, wie sich die Räume über
einen wählbaren Zeitraum verhalten haben. Die Reihenfolge folgt der Dringlichkeit: erst der
Zustand der Anlage, dann was auffällt, dann die Räume, zuletzt das Abrechnungsjahr.

**Sie befragt keine Anlage.** Angezeigt wird, was aufgezeichnet ist. Ein Abruf an der Box
machte die meistbesuchte Seite von deren Erreichbarkeit abhängig, und eine ausgeschaltete
Box sähe dann aus wie ein Fehler der Anwendung.

**Augenblick und Zeitraum bleiben getrennt.** Die Kacheln zeigen den letzten gemessenen
Stand, alles Übrige den gewählten Zeitraum. „Gerade 21,4 °C" und „im Mittel 20,8 °C über
sieben Tage" sind zwei verschiedene Auskünfte und werden nie in einer Zahl vermischt.

### Zeitraum

Über den Kennzahlen steht dieselbe Auswahl wie in der Auswertung: heute, gestern, die
letzten 7 oder 30 Tage, Monat, Jahr, Abrechnungsjahr oder frei gewählt. Sie steht in der
Adresszeile: Ein Bild, das sich nicht weitergeben lässt, ist die halbe Übersicht. Die
Vorgabe sind die letzten sieben Tage.

### Kennzahlen

Vier Zahlen über den Zeitraum, jede mit ihrer Veränderung gegenüber dem Vorzeitraum und
einer Verlaufslinie:

| Kennzahl | Woher sie kommt |
|----------|-----------------|
| Innentemperatur im Mittel | Nach Messpunkten gewichtetes Mittel über alle Räume |
| Heizdauer | Zeit, in der laut Heizintervallen im Raum geheizt wurde; gleichzeitige Geräte zählen einmal |
| Heizgradtage | Nach VDI 2067, mit Heizgrenze und Raumbezug in der Fußzeile |
| Außentemperatur im Mittel | Aus den Tageswerten der Wetterquelle |

Die Veränderung steht als Wort da: „mehr" und „weniger" liest auch, wer die Farbe nicht
unterscheidet. Fehlt die Grundlage, steht dort **keine Null**, sondern die Auskunft, dass
kein Wert vorliegt.

### Was auffällt

Zwei Abschnitte, sichtbar getrennt, weil es zweierlei ist:

**Befunde** aus der Regelprüfung stehen oben. Hinter jedem steht eine Regel.

**Ausreißer** stehen darunter. Ein Raum gilt als Ausreißer, wenn sein Abstand zum Median
der übrigen Räume mehr als das Dreifache der mittleren absoluten Abweichung beträgt,
gemessen an Heizdauer, mittlerer Temperatur und Abweichung vom Sollwert.

- **Median statt Mittelwert, mittlere absolute Abweichung statt Standardabweichung.** Beide
  letzteren zieht genau der Ausreißer mit, den sie finden sollen: Ein Raum mit der zehnfachen
  Heizdauer hebt den Mittelwert so weit an, dass er selbst unauffällig wird, und schiebt
  dafür die unauffälligen Räume an den Rand.
- **Unter vier vergleichbaren Räumen wird nicht verglichen.** Ein Median aus drei Zahlen
  findet keinen Ausreißer, er erklärt einen zum Ausreißer.
- **Ein halb leerer Zeitraum zählt nicht mit.** Ein Raum, dessen Thermostat die halbe Woche
  nichts gemeldet hat, hat die halbe Heizdauer. Das ist eine Datenlücke und kein Verhalten.
- **Beschrieben, nicht erklärt.** Dort steht, was verglichen wurde und wie weit der Raum
  entfernt liegt. Warum, sagt die Anwendung nicht: Ein Bad heizt länger, weil es ein Bad ist,
  oder weil ein Fenster offen steht, und beides sieht in den Zahlen gleich aus.

Der Vergleich des Raums mit seinem eigenen Vorzeitraum steht als Zusatz dabei, löst aber
nie einen Ausreißer aus: In einer kalten Woche verdoppeln alle Räume ihre Heizdauer, und wer
daraus einen Ausreißer machte, meldete das Wetter.

### Raster der Räume

Je Raum eine Kachel mit dem Verlauf und den Heizstunden je Tag als Balken, in der Farbe des
Raums. **Alle Kacheln teilen sich eine Skala.** Das ist ihr Zweck: Zwölf Zeichnungen mit je
eigener Achse sähen alle gleich aus. Ein Raum ohne Werte sagt das; Lücken bleiben Lücken.

**Welche Reihen gezeichnet werden, entscheidet jedes Konto selbst:**

| Reihe | Achse |
|-------|-------|
| Gemessene Temperatur | Temperaturachse, in der Farbe des Raums |
| Sollwert | Temperaturachse, gestrichelt und zurückgenommen |
| Außentemperatur | **dieselbe** Temperaturachse — der Abstand zwischen drinnen und draußen ist genau das, was man sehen will |
| Ventilstellung | **eigenes Band am unteren Rand**, 0 bis 100 Prozent |

**Die Ventilstellung teilt sich keine Achse mit einer Temperatur.** Auf einer Achse von 18
bis 23 Grad gezeichnet wäre sie eine Linie ohne Bedeutung.

**Die Kacheln lassen sich ziehen.** Die Reihenfolge wird sofort gespeichert, je Konto. Wer
selbst geordnet hat, bekommt keinen Ausreißer mehr nach vorn geschoben: Eine Reihenfolge,
die sich hinter dem Rücken ändert, ist keine. Ohne JavaScript bleibt das Raster ein Raster in
der gespeicherten Reihenfolge, nur eben nicht sortierbar. Ein Raum, den eine gespeicherte
Reihenfolge nicht kennt, steht hinten und fehlt nicht.

Auswahl und Reihenfolge stehen **je Konto und Objekt** in der Datenbank; wer nichts
eingestellt hat, bekommt die Vorgabe und keine leere Zeichnung.

### Heizbedarf gegen Heizdauer

Ein Streudiagramm über die Tage des Zeitraums: Heizgradtage waagerecht, Heizdauer senkrecht.
Liegen die Tage auf einer steigenden Linie, folgt die Heizung dem Wetter; ein Punkt weit
oben bei geringem Heizbedarf ist ein Tag, an dem lange geheizt wurde, ohne dass es kalt war.
Ein Tag ohne Wetterwert erscheint nicht. Bei null eingezeichnet behauptete er ein mildes
Wetter, das nie gemessen wurde.

**Gezeichnet wird auf dem Server als SVG**, wie überall in dieser Anwendung: keine
Diagrammbibliothek, kein Skript zur Laufzeit, kein Abruf bei einem fremden Verteilnetz.

### Raumkacheln

| Angabe | Woher sie kommt |
|--------|-----------------|
| Gemessene Temperatur | Mittel der Thermostate des Raums — sie beschreiben denselben Raum |
| Sollwert | **Je Gerät einzeln.** Zwei Vorgaben ergeben keinen Mittelwert, sondern einen Widerspruch, und der bleibt sichtbar |
| Heizzustand | Aus der gemeldeten Ventilstellung. Meldet kein Gerät eine, steht dort nichts |
| Zeitpunkt | Der Messzeitpunkt des jüngsten Werts, mit Herkunftsangabe |

**Ein zu alter Wert wird nicht gezeigt.** Statt der Zahl steht, seit wann keine mehr kommt.
Zu alt ist ein Wert nach zwei Takten der Verbindung: Wer alle fünf Minuten misst, hat nach
einer Viertelstunde ein Problem; wer stündlich misst, noch lange nicht.

**Der Heizzustand steht als Wort da.** Eine Farbe allein sagt nichts, wenn jemand sie nicht
unterscheiden kann.

Ein Raum ohne Gerät sagt das, ein Raum mit Gerät und ohne Messwert ebenfalls. Das sind zwei
verschiedene Auskünfte und keine leere Fläche.

### Zustand der Anlage

Über den Kacheln stehen Räume, aktive Geräte und der Zeitpunkt der letzten erfolgreichen
Abfrage. Deutlich gemeldet wird:

- eine Verbindung im Fehlerzustand (sie wird nicht weiter abgefragt, bis jemand hinsieht);
- eine Abfrage, die über zwei Takte hinweg nichts geliefert hat. **Das ist der Fall, für den
  es diese Zeile gibt:** Die Kacheln sehen dann weiter plausibel aus, sie zeigen eben den
  letzten Stand;
- eine Batterie unter der eingestellten Schwelle. Ein leeres Thermostat meldet bald gar
  nichts mehr.

### Abrechnungsjahr

Läuft eine Abrechnungsperiode, stehen hier ihr Name, ihr Zeitraum, die bisher erfassten
Kosten und die im Zeitraum fälligen Abschläge. Fehlt für einen Monat ein Abschlagssatz,
steht das dabei.

Darunter steht die Hochrechnung auf das Periodenende, als Spannweite und mit der
Kennzeichnung „Prognose" neben der Zahl.

Solange keine Periode erfasst ist, bleibt der Bereich leer, mit einer Erklärung statt einer
Null. Eine erfundene Zahl an der sichtbarsten Stelle der Anwendung wäre der teuerste Platz
für den billigsten Fehler. Fehlt der Hochrechnung die Grundlage, gilt dasselbe für sie.

### Aktualisieren

Eine Schaltfläche holt die Kacheln nach, ohne die Seite neu zu laden. **Kein Dauerintervall
im Browser:** Gemessen wird ohnehin nur alle paar Minuten, ein Sekundentakt erzeugte Last
ohne jede Erkenntnis.

## Raumdetail

Ein Raum, eine Seite: Zustand, Verlauf, Zahlen, Heizintervalle — und die Bereiche, die
später dazukommen.

**Der Verlauf ist der Kern.** Gemessene Temperatur, Sollwert und Heizintervalle stehen in
**einer** Darstellung, weil erst der Zusammenhang die Aussage ergibt: wann die Heizung lief
und was sie bewirkt hat. Drei Bilder nebeneinander beantworten die Frage nicht.

**Die Zeichnung entsteht auf dem Server.** Keine Diagrammbibliothek, kein Skript im
Browser, kein Netzabruf zur Laufzeit: Der Verlauf ist ein SVG, das der Server ausrechnet.
Damit ist die Seite auch ohne JavaScript vollständig, und es gibt keine Abhängigkeit, die
gepflegt werden müsste. Unter der Zeichnung stehen dieselben Werte als Tabelle, damit auch
eine Sprachausgabe sie erfassen kann.

**Lücken bleiben Lücken.** Übersteigt der Abstand zweier Messpunkte das Erwartbare, endet
die Linie und beginnt neu. Eine durchgezogene Linie über acht fehlende Stunden behauptet
Messwerte, die es nicht gibt.

**Mehrere Geräte, mehrere Linien**, unterscheidbar auch ohne Farbe: Jede Linie trägt ein
eigenes Strichmuster, und alle stehen mit Namen in der Liste darunter.

**Die Auflösung folgt dem Zeitraum** und wird benannt: jeder Messpunkt bis zu einem Tag,
stündliche Mittel bis zu einer Woche, danach Tageswerte aus der Verdichtung.

Der Bereich **Abrechnung** zeigt die Erfassungsgeräte des Raums als Kette, seine Entwicklung
über die Abrechnungsjahre (letzter Wert, Veränderung, Mittel, Richtung und der Verlauf als
Linie) und je Periode den Verbrauch, über einen Gerätewechsel hinweg summiert und mit dem
Hinweis darauf. Was die Abrechnung ausweist, steht neben der eigenen Messung und wird nicht
mit ihr verrechnet.

Der **Vorjahresvergleich** im Verlauf stellt denselben Zeitraum ein Jahr zuvor daneben:
Temperatur, Sollwert, Heizdauer und Abdeckung, dazu Außentemperatur und Heizgradtage, wenn für
beide Zeiträume Wetterwerte vorliegen. Ohne Messwerte aus dem Vorjahr steht dort der Grund.

## Auswertung: Zeiträume und Vergleiche

Jede Auswertung benutzt dieselbe Zeitraumauswahl und dieselben Kennzahlen. Einmal richtig
gebaut ist billiger als dreimal ähnlich gebaut — und verhindert, dass zwei Ansichten
derselben Anwendung verschiedene Zahlen für denselben Zeitraum zeigen.

### Der Zeitraum

Zur Wahl stehen Heute, Gestern, die letzten 24 Stunden, 7 Tage, 30 Tage, der aktuelle und
der letzte Monat, das aktuelle Jahr und die freie Wahl von Beginn und Ende. Dazu das
aktuelle und das vorherige **Abrechnungsjahr**, sobald für das Objekt eine
Abrechnungsperiode erfasst ist; ohne sie bleiben beide ausgeblendet.

**Der Vorzeitraum gehört zum Zeitraum** und wird nicht in der Ansicht gerechnet. Er ist
fachlich bestimmt und nicht bloß gleich lang:

| Zeitraum | Vorzeitraum |
|----------|-------------|
| Letzter Monat | der Monat davor — nicht „28 Tage davor", was mitten im Januar begänne |
| Aktueller Monat | dasselbe Stück des Vormonats; sonst stünden am 3. März drei Tage gegen einen ganzen Februar |
| Aktuelles Jahr | dasselbe Stück des Vorjahres |
| Freie Wahl | der gleich lange Zeitraum unmittelbar davor |

Der Tag beginnt in der Zeitzone des Objekts. Ein Tag mit Zeitumstellung hat 23 oder 25
Stunden, und beide gehören ganz dazu.

**Die Auswahl steht in der Adresszeile.** Ein Ergebnis, das sich nicht weitergeben lässt,
ist die halbe Auswertung.

### Die Kennzahlen

Je Raum: Mittel, Minimum, Maximum und Median der gemessenen Temperatur, der mittlere
Sollwert, die Abweichung, die Zeit über und unter Soll sowie die Heizdauer aus den
Intervallen.

**Der Weg hängt am Zeitraum.** Liegt er auf ganzen Tagen, tragen die verdichteten
Tageskennzahlen die Auswertung: Ein Jahresvergleich liest dann 730 Zeilen statt Millionen.
Ist ein Tag angebrochen, wird über die Rohdaten gerechnet, mit derselben Rechnung, die auch
die nächtliche Verdichtung benutzt. **Welcher Weg es war, steht am Ergebnis.**

**Jede Zahl trägt ihre Abdeckung:** an wie vielen Tagen des Zeitraums überhaupt gemessen
wurde. Ein Monatsmittel aus vier Tagen ist kein Monatsmittel — und ohne die Zahl daneben
sieht man den Unterschied nie. **Lücken werden benannt, nicht gefüllt.**

### Der Vergleich

Jeder Raum steht mit seiner Veränderung gegenüber dem Vorzeitraum da, absolut und in
Prozent. **Ein Prozentsatz braucht eine Bezugsgröße:** War der Vorwert null oder fehlt er,
steht dort keiner; „plus unendlich" ist keine Auskunft.

**Sind die beiden Zeiträume unterschiedlich gut belegt, steht eine Warnung dabei.** Wer
100 Prozent gegen 30 Prozent vergleicht, vergleicht nichts und bekommt trotzdem eine Zahl,
die überzeugend aussieht.

## Heizintervalle

Aus einzelnen Messpunkten werden Zeiträume: „Wohnzimmer, 08:12–10:47, 2 h 35 min, Soll
21 °C". Sie sind die Grundlage der Heizaktivität und tragen später den ganzen Vergleich mit
der Abrechnung: Ein Fehler hier verfälscht alles Nachfolgende, ohne aufzufallen. Deshalb
steht das Verfahren hier und nicht nur im Quelltext.

### Das Verfahren

**Es arbeitet gestuft**, weil nicht jedes Gerät dasselbe meldet. Genommen wird die stärkste
Stufe, für die eine Reihe Werte hat:

| Stufe | Grundlage | Regel |
|------:|-----------|-------|
| 1 | Gemeldeter Heizzustand | Das Gerät sagt selbst, dass es Wärme anfordert. Das Intervall beginnt mit dem Wechsel auf „heizt" und endet mit dem Wechsel zurück. |
| 2 | Ventilstellung | Überschreitet die Öffnung die eingestellte Schwelle, läuft ein Intervall; unterschreitet sie sie, endet es. |
| 3 | Ist und Soll | Liegt die gemessene Temperatur um mehr als die Hysterese unter dem Sollwert oder heizt der Regler vor einem Schaltpunkt vor, wird geheizt. |

**Die dritte Stufe braucht ein Gerät, das selbst misst und regelt.** Meldet es Ist und Soll
zugleich, öffnet es unter seinem Sollwert das Ventil; mehr ist nicht verlangt. Ein Steigen von
Abfrage zu Abfrage zu fordern, zerlegte jedes Heizen in Ausschläge, denn Regler messen in
halben Grad. Die Heizdauer fällt eher zu niedrig aus: Hält der Regler seinen Sollwert mit
teilweise offenem Ventil, liegt Ist nicht darunter. Und weil das eine begründete Annahme
bleibt und keine Messung, steht die Stufe an jedem Intervall: **ein Intervall aus Stufe 3 ist schwächer
belegt als eines aus Stufe 1.**

**Die Stufe gilt für die ganze Reihe eines Geräts**, nicht je Messpunkt. Ein Gerät, das
innerhalb eines Tages zwischen zwei Stufen wechselte, ergäbe Intervalle, die sich nicht
mehr miteinander vergleichen lassen.

**Kurze Ausschläge sind keine Intervalle.** Was die eingestellte Mindestdauer nicht erreicht,
wird verworfen.

**Eine Datenlücke beendet ein Intervall** und setzt den Vermerk „unterbrochen". Ein
durchgehendes Intervall über eine achtstündige Lücke wäre eine Behauptung über eine Zeit,
für die keine Werte vorliegen. Kleine Lücken (unter der eingestellten Grenze) teilen ein
Intervall dagegen nicht.

**Jedes Intervall trägt die Fassung des Verfahrens.** Ändert sich eine Regel, sind die alten
Intervalle als nach altem Verfahren erkannt erkennbar, und die Oberfläche sagt es.

Schwelle, Hysterese, Mindestdauer und Lückengrenze sind Einstellungen und keine Konstanten:
Ein Stellantrieb, der schon bei fünf Prozent Wärme durchlässt, und einer, der erst bei
zwanzig anfängt, sind beide üblich.

### Läufe

Nach jeder Abfrage werden die Intervalle des zurückliegenden Tages fortgeschrieben, in
eigener Nachricht, damit ein Fehler dabei die eben geschriebene Messreihe nicht gefährdet.
Für alles Weitere gibt es den Befehl:

```bash
php bin/console app:intervals:rebuild --from=2026-01-01 --to=2026-01-31
```

**Die Neuberechnung ist verlustfrei wiederholbar:** Derselbe Zeitraum ergibt dieselben
Intervalle. Die Rohdaten bleiben dabei unangetastet; Intervalle sind abgeleitet und
jederzeit neu bildbar, solange die Messwerte da sind.

**Ein laufendes Intervall hat kein Ende.** Es wird beim nächsten Lauf fortgeschrieben; ein
Ende „bis jetzt" wäre eine Aussage über eine Zeit, die noch nicht vorbei ist.

### Anzeige

Unter **Heizzeiten** steht je Raum ein Tag: eine Zeitleiste, die Liste der Intervalle mit
Beginn, Ende, Dauer, Sollwert, Gerät und Erkennungsstufe, dazu die Tagessumme. Die Summe
zählt den Anteil am Tag: Ein Intervall über Mitternacht gehört beiden Tagen anteilig.

## Verdichtung, Aufbewahrung und Löschung

Aus Millionen Messpunkten entstehen laufend kleine, dauerhafte Kennzahlen, und Rohdaten
dürfen ablaufen, ohne dass eine Auswertung verlorengeht.

**Verdichtet wird laufend, nicht erst beim Löschen.** Jede Nacht entstehen für den Vortag
Tageskennzahlen je Gerät und je Raum: Mittel, Minimum, Maximum und Median der gemessenen
Temperatur, das Mittel des Sollwerts, die Zeit über und unter Soll, die mittlere
Ventilöffnung — und die Zahl der Messpunkte, aus denen all das entstanden ist. Ein
Tagesmittel aus zwölf Punkten ist etwas anderes als eines aus 288; ohne diese Zahl sieht
man den Unterschied nie.

Die Monatswerte entstehen aus den Tageswerten und nicht ein zweites Mal aus den Rohdaten:
Zwei Wege zur selben Zahl driften auseinander, sobald einer geändert wird.

**Jeder Satz trägt die Fassung des Verfahrens.** Ändert sich eine Formel, sind die älteren
Sätze als nach altem Verfahren gerechnet erkennbar, statt unbemerkt neben den neuen zu
stehen.

**Der Lauf ist wiederholbar.** Zweimal derselbe Tag ergibt dasselbe Ergebnis und keine
zweite Zeile, die Voraussetzung dafür, einen Rechenfehler später zu beheben, solange die
Rohdaten noch da sind.

**Ein abgebrochener Lauf hinterlässt keinen halben Tag.** Geräte- und Raumwerte eines Tages
entstehen in einem Zug. Bricht der Lauf dazwischen ab (ein `SIGTERM` beim Neustart genügt),
gilt der Tag als unverdichtet, und der Löschlauf rührt seine Rohdaten nicht an.

**Die Tagesgrenze folgt der Zeitzone des Objekts.** In UTC gerechnet schnitte ein Tageswert
im Sommer um zwei Uhr nachts ab und enthielte zwei Nächte halb.

### Aufbewahrungsfrist

Die Frist steht in den Einstellungen und lässt sich je Objekt überschreiben: ein, zwei,
fünf, zehn Jahre oder unbegrenzt. Der Vorgabewert der Anwendung sind zehn Jahre: Eine
Heizkostenabrechnung lässt sich noch lange nach ihrer Erstellung anfechten, und die
Rohdaten sind dann das Einzige, womit sich etwas belegen lässt.

**Die Frist gilt ausschließlich für Messwerte.** Tages- und Monatskennzahlen, Heizintervalle
und Auffälligkeiten sind ausgenommen. Ein Jahresvergleich bleibt deshalb möglich, auch wenn
die Rohdaten von damals längst gelöscht sind.

### Löschung

Gelöscht wird nur über einen eigenen Befehl, nächtlich oder von Hand. Er

- **weigert sich**, wenn für einen Tag im betroffenen Zeitraum die Verdichtung fehlt. Ohne
  diese Sicherung wäre die Frist ein Datenverlust mit Ankündigung: Was gelöscht ist, lässt
  sich nicht nachverdichten;
- löscht **in Stapeln**, damit die Tabelle nicht für Minuten gesperrt ist und in dieser Zeit
  keine Abfrage schreiben kann;
- schreibt jeden Lauf ins Protokoll (Zeitraum, Anzahl, Dauer);
- nennt mit `--dry-run` nur die Zahl und rührt nichts an.

Der nächtliche Zeitplan verdichtet um 02:15 und löscht um 03:45. Die Reihenfolge ist keine
Höflichkeit: Liefe das Löschen zuerst, verweigerte es jede Nacht die Arbeit.

### Bestandsseite

Unter **Bestand** steht, wie viele Messwerte für das gewählte Objekt vorliegen, wie weit sie
zurückreichen, wie viel Platz die Messwerttabelle belegt, wann zuletzt verdichtet wurde und
wann der nächste Löschlauf ansteht.

**Liegt die letzte Verdichtung über einen Tag zurück, warnt die Seite.** Das ist ihr
eigentlicher Zweck: Ein stehengebliebener Verbraucher fällt sonst erst auf, wenn Monate
später ein Diagramm Lücken hat — und dann sind die Rohdaten unter Umständen abgelaufen.

## Abrechnung

Eine Heizkostenabrechnung deckt einen Zeitraum ab, und dieser Zeitraum ist selten ein
Kalenderjahr. Der Anlassfall läuft vom 1. Dezember bis zum 30. November. Deshalb führt die
Anwendung **Perioden mit Namen** und keine Jahreszahlen.

### Abrechnungsperioden

Eine Periode gehört zu einer Einheit und hat Beginn, Ende und einen Namen. **Beide Randtage
gehören dazu**: Der 30. November ist der letzte Tag der Abrechnung, nicht der erste danach.

- **Überschneidungen werden abgewiesen.** Zwei Perioden über denselben Tag hießen, denselben
  Abschlag zweimal zu zählen.
- **Lücken sind erlaubt und werden angezeigt.** Ein Zeitraum ohne Abrechnung kommt vor; ihn
  zu verschweigen behauptete Vollständigkeit.
- Beim Anlegen steht die Folgeperiode als **Vorschlag** bereit: gleiche Länge, direkt
  anschließend. Wer andere Termine hat, überschreibt sie.
- Die laufende Periode ist die, in die der heutige Tag fällt, nicht die zuletzt angelegte.

**Eine abgeschlossene Periode ist gegen Änderungen gesperrt.** Wer sie wieder öffnet, tut das
absichtlich, und beide Wechsel stehen im Änderungsprotokoll. Eine Abrechnung, an der sich
nach dem Abschluss unbemerkt etwas ändern lässt, belegt nichts.

Gesperrt ist, was zur Periode selbst gehört: ihre Daten, Posten, Ablesungen, die Summen der
Liegenschaft und die Übernahme aus Belegen. **Abschläge gehören zur Einheit** und bleiben
änderbar; wer einen früheren Satz ändert, ändert auch den Saldo abgeschlossener Perioden.

### Kostenarten

Nahwärme, Wasser, Wartung, Gerätemiete: **Nichts davon steht im Programm.** Es gibt sechs
mitgelieferte Vorschläge; wer einen braucht, legt ihn an und kann ihn danach ändern oder
abschalten. Jede Abrechnung führt andere Positionen, und eine fest verdrahtete Liste wäre am
Tag der ersten fremden Rechnung falsch.

Je Kostenart steht die Art (**Grundkosten** fallen an, ohne dass jemand heizt,
**Verbrauchskosten** hängen an der abgelesenen Menge) und der Verteilerschlüssel im
Wortlaut der Abrechnung. Er wird notiert und nicht nachgerechnet.

Eine Kostenart, an der Posten hängen, lässt sich abschalten, aber nicht löschen: Sonst
verlören erfasste Posten ihre Einordnung.

### Abschläge

Ein Abschlag gilt **ab einem Tag**, nicht überhaupt. Eine Änderung beendet den bisherigen
Satz am Tag davor und legt einen neuen an. Wer stattdessen den Betrag änderte, machte die
Vergangenheit falsch: Die Summe des letzten Jahres wäre danach eine andere, ohne dass sich
an der Vergangenheit etwas geändert hätte.

Genannte Anteile für Wasser und Heizung werden übernommen und mitsummiert. Was sie nicht
abdecken, steht als **Rest** daneben und wird nicht verteilt: Eine Aufteilung, die auf
keinem Kontoauszug steht, wäre erfunden.

**Die Summe über einen Zeitraum lässt sich von Hand nachrechnen:** Für jeden Monatsersten im
Zeitraum zählt der Satz, der an diesem Tag galt. Eine Änderung mitten im Monat wirkt ab dem
nächsten Ersten; so wird sie auch abgebucht. **Ein Monatserster ohne gültigen Satz zählt
nicht mit und wird genannt.** Eine Summe, die aussieht wie ein Ergebnis, aber Monate
auslässt, ist schlimmer als keine.

### Beträge

Geld wird **niemals als Gleitkommazahl gerechnet**. Beträge liegen als `numeric(12, 2)` in
der Datenbank und werden als Zeichenkette addiert; eine Zahl entsteht erst bei der Anzeige.
`0.1 + 0.2` ist in Gleitkomma nicht `0.3`. Bei einer Temperatur fällt das niemandem auf,
bei zwölf Monatsabschlägen summiert es sich zu Cents, die niemand erklären kann.

Zwei Währungen werden nicht addiert: Es gibt keinen Kurs in dieser Anwendung, und einen zu
erfinden wäre schlimmer, als die Rechnung abzulehnen. Die Währung kommt vom Objekt.

### Abrechnungsdokumente einlesen

Eine Heizkostenabrechnung kommt als PDF oder auf Papier. Sie wird hochgeladen,
archiviert, maschinell gelesen — und **jede erkannte Angabe einzeln zur Prüfung vorgelegt**.
Der Import läuft in drei Schritten mit einem Halt dazwischen: einlesen, prüfen, übernehmen.

**Eine abfotografierte Abrechnung geht genauso.** Alle Aufnahmen auf einmal ausgewählt
ergeben einen Beleg mit einer Seite je Aufnahme; die Texterkennung läuft offline auf
derselben Maschine wie die Anwendung; eine Abrechnung nennt Namen, Anschrift und Verbrauch
eines Haushalts und verlässt diesen Rechner nicht. **Erkannt ist dabei nicht gelesen:** Ein
so entstandener Wert ist eine Vermutung mit Fundstelle und steht in der Prüfmaske als
erkannt da.

**Kein Wert wird ohne Bestätigung wirksam.** Nach dem Hochladen liegen erkannte Werte vor
und sonst nichts: kein Kostenposten, keine Zahlung. Erst „Übernehmen" erzeugt etwas, und
das geht nur, wenn über jede Angabe entschieden ist und keine Pflichtangabe fehlt.

**Jede Angabe trägt ihre Fundstelle.** Datei, Seite, Zeile und der Rohtext, in dem sie
gefunden wurde. Ein Wert ohne Seitenangabe entsteht gar nicht erst: Er ließe sich nach zwei
Jahren nicht mehr gegen das Original halten, und damit wäre der Beleg genau dann wertlos,
wenn er gebraucht wird.

**Eine Korrektur überschreibt nichts.** Der erkannte Wert bleibt stehen; daneben tritt der
korrigierte, mit Zeitpunkt und Konto. Beide sind später sichtbar.

**Nicht erkannte Angaben bleiben leer.** Es wird nichts geschätzt, nichts hergeleitet und
nichts aus dem Vorjahr übernommen. Fehlende Pflichtangaben werden hervorgehoben und lassen
sich von Hand nachtragen, ohne Fundstelle, und das bleibt ihnen anzusehen.

**Ein fremdes Dokument wird abgewiesen, statt geraten.** Der Auswerter prüft den Inhalt und
nicht den Dateinamen; findet sich keiner, der zuständig ist, entsteht kein Dokument.

**Zwei Absender, zwei Auswerter.** Im selben Umschlag liegen oft zwei Dokumente: die
Jahresrechnung des Wärme- und Wasserlieferanten und die Heizkostenabrechnung des
Abrechners. Das erste rechnet ab, was das Haus bezogen hat, das zweite verteilt dieselben
Kosten auf die Wohnungen. Beide werden gelesen, jedes von dem Auswerter, der es versteht,
und in beiden stehen die Zahlen des Hauses neben den eigenen. Sie werden getrennt geführt:
Aus den Zahlen des Hauses entsteht kein Kostenposten, sie sind die Grundlage, an der sich
die eigene Verteilung nachrechnen lässt.

Zur Sicherheit des Uploads: Der eingereichte Dateiname wird verworfen und neu vergeben, das
Archiv liegt außerhalb des Webverzeichnisses und ist nur über einen geschützten Endpunkt
erreichbar, und die Auswertung arbeitet mit Grenzen für Dateigröße, Seitenzahl und Zeit.
Gelesen wird der Text; eingebettete Inhalte eines Dokuments werden nicht ausgeführt, und
eine verschlüsselte Datei wird abgewiesen statt aufgebrochen.

Ein Dokument lässt sich verwerfen; es bleibt archiviert und ist erneut auswertbar. An jedem
übernommenen Kostenposten steht, aus welcher Datei und von welcher Seite er stammt; von dort
führt ein Weg zurück bis zur Seite im Original.

### Erfassungsgeräte und Ablesungen

Ein **Erfassungsgerät** ist ein Heizkostenverteiler oder ein Zähler des Abrechners. Es trägt
seine Gerätenummer, die Bezeichnung laut Abrechnung, seine Art, Heizkörperleistung und
Bewertungsfaktor — und einen Zeitraum.

**Der Zeitraum ist halboffen.** Das Ausbaudatum ist der Tag des Ausbaus, und an diesem Tag
zählt bereits das Nachfolgegerät. Ein Wechsel am 13. Mai steht damit an beiden Geräten und
erzeugt trotzdem keinen Tag doppelten Verbrauch. Beide Enden dürfen offen bleiben: ohne
Einbaudatum gilt das Gerät als seit jeher eingebaut, ohne Ausbaudatum als weiterhin in
Betrieb. Ein Datum, das auf keiner Abrechnung steht, wird nicht erfunden.

**Der Verbrauch eines Raums ist die Summe über alle dort aktiven Geräte.** Wurde mitten in
der Periode getauscht, zählen beide. Wer nur das aktuelle Gerät liest, sieht die halbe
Wahrheit und schließt daraus auf einen Rückgang, den es nicht gab. Die Summe entsteht an
einer einzigen Stelle im Programm; jede Ansicht fragt dort.

**Verbrauchseinheiten werden nie umgerechnet.** Der Zählwert eines Heizkostenverteilers ist
dimensionslos und keine Energiemenge. Kubikmeter eines Wasserzählers und Kilowattstunden
eines Wärmemengenzählers stehen daneben, nicht darin.

**Ein Schätzwert ist kein abgelesener Wert.** Er trägt seine Marke in jeder Ansicht: in der
Ablesungsliste, in der Raumsumme und im Raumdetail. Ein Sprung zwischen zwei Perioden
erklärt sich häufig allein daraus; wer die Marke unterschlägt, sucht die Ursache anderswo.

### Die Zuordnung zu Räumen

Welcher Raum der Anwendung zu einem Erfassungsgerät gehört, entscheidet der Benutzer.

- **Vorgeschlagen wird nach Namensähnlichkeit, gesetzt wird nie automatisch.** „Bad" und
  „Badezimmer" sind wahrscheinlich dasselbe, und wahrscheinlich genügt für eine Zahl nicht,
  die später eine Abrechnung stützen soll. Auch ein genauer Namenstreffer bleibt ein
  Vorschlag: Zwei Bäder heißen beide „Bad".
- **Ein Gerät ohne Raum bleibt gültig.** Es zählt weiter und erscheint gesammelt unter „ohne
  Raumzuordnung"; es fehlt nur dort, wo Verbrauch und eigene Messung nebeneinanderstehen.
- **Ein Raum darf mehrere Geräte haben.** Zwei Heizkörper sind zwei Geräte und eine Summe.

### Gerätewechsel

Der Tausch eines Geräts wird als **Tauschprotokoll** festgehalten: welches Gerät welches
ersetzt hat, an welchem Tag, und mit welchen Ständen es übergeben wurde. Endstand des alten
und Anfangsstand des neuen Geräts stehen nebeneinander und werden nicht verrechnet; genau
daran zeigt sich ein falsch übertragener Stand.

**Widersprüche werden gemeldet und nicht geglättet.** Passen Ausbau- und Einbautag nicht
aneinander, steht das als Lücke oder als Überlappung auf der Seite, mit der Zahl der
betroffenen Tage. Welche der beiden Angaben falsch ist, weiß nur, wer die Abrechnung vor
sich hat.

Eine Lücke wird auch dann gemeldet, wenn niemand den Wechsel eingetragen hat; sie ist dann
als **vermutet** gekennzeichnet. Eine Überlappung dagegen setzt ein Tauschprotokoll voraus:
Ohne es ist sie nicht von einem zweiten Heizkörper zu unterscheiden, und jeder Raum mit zwei
Heizkörpern bekäme sonst einen Fehler bescheinigt.

### Was aus einer Abrechnung entsteht

Beim Übernehmen entstehen aus den geprüften Angaben **Kostenposten, Erfassungsgeräte und
Ablesungen**. Die Gerätenummer beginnt dabei einen Geräteblock; was bis zur nächsten Nummer
folgt, gehört dazu.

- **Der Raumname der Abrechnung wird zur Bezeichnung, nicht zur Zuordnung.**
- **Ein bekanntes Gerät entsteht nicht zweimal.** Es bekommt eine Ablesung dazu; was jemand
  von Hand berichtigt hat, überschreibt der nächste Import nicht.
- **Eine vorhandene Ablesung wird nicht ersetzt.** Zwei Abrechnungen über denselben Zeitraum
  und dasselbe Gerät sind ein Fall für die Prüfung: Die zweite wird gezählt und gemeldet.
- **Ein- und Ausbaudatum entstehen nicht.** Die Abrechnung nennt keine.

## Verbrauchsvergleich über die Abrechnungsjahre

Der Anlass des Projekts war eine Abrechnung, die für einen Raum die Verbrauchseinheiten
verdoppelte, ohne dass sich am Heizen etwas geändert hätte. Genau diese Ansicht macht so
etwas sichtbar: Räume als Zeilen, Abrechnungsperioden als Spalten.

Je Zelle steht der abgerechnete Verbrauch, daneben die absolute und die prozentuale
Veränderung, das Mittel und die Richtung. Sortiert wird nach jeder Spalte (auch nach einer
einzelnen Periode), damit der auffälligste Raum oben steht. Unter der Tabelle summiert eine
Zeile über alle Räume.

**Die Darstellung ist einfach; die Sorgfalt steckt in dem, was daneben steht.**

- **Die Länge der Periode gehört zur Zahl.** 313 Einheiten in elf Monaten gegen 643 in zwölf
  ist kein Vergleich, solange die Dauer nicht danebensteht. Sie steht in jedem Spaltenkopf.
- **Leer ist nicht null.** Ein Raum ohne Erfassungsgerät bekommt keinen Wert, sondern ein
  Zeichen mit Erklärung. Null bedeutet „nicht geheizt", leer bedeutet „nicht gemessen".
- **Ein Schätzwert ist gekennzeichnet**: in der Tabelle, in der Summe und im Diagramm.
- **Ein Gerätewechsel in der Periode ist gekennzeichnet** und verweist auf die Gerätekette.
  Der Wert ist dann die Summe beider Geräte.
- **Ein Prozentwert aus einer Schätzung trägt seine Marke.** Er sieht sonst genauer aus, als
  seine Grundlage ist.

**Die Normierung ist eine zweite Spalte, keine Ersetzung.** Sind die Perioden unterschiedlich
lang, sagt die Anwendung das und stellt den Wert je 30 Tage **neben** den abgerechneten. Der
Rohwert bleibt sichtbar: Wer eine Abrechnung anficht, argumentiert mit dem Wert, der auf ihr
steht. Ab welcher Abweichung der Hinweis erscheint, ist einstellbar.

**Das Diagramm zeigt Balken je Raum und Periode** und lässt sich auf den Linienverlauf eines
einzelnen Raums umschalten. Schätzwerte tragen dort eine Schraffur beziehungsweise einen
offenen Punkt, nicht bloß eine andere Farbe. Wo nicht gemessen wurde, steht kein Balken und
bricht die Linie ab.

**Gerechnet wird nicht zweimal.** Die Summe je Raum und Periode kommt aus derselben Stelle
wie die Ablesungsliste und das Raumdetail. Und umgerechnet wird nichts: Verbrauchseinheiten
bleiben Verbrauchseinheiten (`ADR-005`).

## Messung gegen Abrechnung

**Das ist die Ansicht, wegen der es das Projekt gibt.** Sie stellt die eigene Heizaktivität
und den abgerechneten Verbrauch nebeneinander und rechnet sie nicht ineinander um.

**Verglichen werden Veränderungsraten, nicht Absolutwerte.** Jede Reihe wird mit sich selbst
verglichen, nie mit der anderen. Die Aussage lautet „meine Heizaktivität stieg um 8 %, der
abgerechnete Verbrauch um 105 %" — sie lautet nicht „laut meiner Messung hätten es X
Einheiten sein müssen". Der Abstand der beiden Raten steht in **Prozentpunkten** und trägt
weder Stunden noch Verbrauchseinheiten.

Diese Zurückhaltung ist keine Schwäche des Berichts, sondern seine Stärke: Eine erfundene
Umrechnung wäre das Erste, was ein Abrechner angreift (`ADR-005`).

### Die Kennzahl Heizaktivität

Sie entsteht aus den Heizintervallen: Gesamtdauer, Anteil an der Periode, mittlere
Ventilöffnung. Dazu trägt sie zwei Angaben, ohne die sie nichts wert wäre:

- **Die Datenabdeckung.** Eine Heizaktivität aus 40 % Abdeckung ist keine Jahreskennzahl.
- **Die Fassung des Erkennungsverfahrens.** Ändert sie sich, ist ein alter Vergleich nach
  altem Verfahren entstanden, und das steht dann daneben.

### Der Befund

Die Einstufung des Abstands ist konfigurierbar: unauffällig, auffällig, deutlich abweichend.
**Kein Befund behauptet einen Messfehler oder eine falsche Abrechnung.** Jeder nennt
stattdessen die möglichen harmlosen Erklärungen: Schätzwert, Gerätewechsel, geänderter
Verteilerschlüssel, andere Periodenlänge, unvollständige eigene Messung, geändertes
Heizverhalten anderer Parteien.

Auch „unauffällig" bekommt kein grünes Häkchen: Der Vergleich bestätigt die Abrechnung
nicht, er widerspricht ihr nur nicht.

### Wann kein Vergleich angeboten wird

- **Unter der eingestellten Datenabdeckung** (Vorgabe 80 %). Eine Prozentzahl aus einer
  halben Messung sieht genauso überzeugend aus wie eine belastbare.
- **Ohne Vorperiode:** eine Veränderungsrate braucht zwei Werte.
- **Ohne Ablesung oder ohne eigene Messwerte** in einer der beiden Perioden.

Ein Vergleich mit einem **Schätzwert** wird dagegen angeboten und gekennzeichnet: Wer ihn
deshalb nicht sähe, verlöre die Auskunft, die ihn gerade interessiert.

### Der Bericht

Eine druckbare Fassung je Abrechnungsperiode, gedacht als Grundlage für eine Rückfrage beim
Abrechner. Sie muss ohne die Anwendung lesbar sein: Sie nennt das Verfahren der
Heizaktivität in verständlichem Deutsch, beide Zeiträume, die Datengrundlage, jede
Einschränkung, den Befund — und ausdrücklich, dass Heizaktivität und Verbrauchseinheiten
verschiedene Größen sind.

**Eine Prüfung hält die Regel.** Sie durchsucht den gesamten Bestand (Quelltext und
Vorlagen) nach jeder Rechnung, aus der ein Verbrauchswert von der Heizaktivität abgeleitet
würde, und schlägt bei einem Treffer fehl. Und sie ist selbst geprüft, damit sie nicht
stillschweigend nichts mehr findet.

### Was hier noch nicht steht

Der Saldo einer Periode ist eine **Zwischenzahl**: Er stellt gegenüber, was bisher an Kosten
erfasst ist und was an Abschlägen fällig war, nicht, was am Ende nachzuzahlen ist. Die
Oberfläche sagt das an jeder Stelle, an der die Zahl steht.

## Hochrechnung

Was die laufende Abrechnungsperiode voraussichtlich ergibt — unter „Hochrechnung".

**Angezeigt wird eine Spannweite, kein Einzelwert.** Wenn ein Verfahren 1.140 und ein
anderes 980 Einheiten erwartet, ist der Unterschied die eigentliche Auskunft: Der weitere
Verlauf der Periode ist dann noch offen. Eine einzelne Zahl täuschte eine Genauigkeit vor,
die es nicht gibt.

**Jede Zahl trägt die Kennzeichnung „Prognose" unmittelbar neben sich**: in der Oberfläche
als Wort und nicht als Farbe, in der Tabelle zum Herunterladen als eigene Spalte. Nicht als
Fußnote: Eine Fußnote reist nicht mit, wenn jemand eine Zeile in ein Schreiben an den
Abrechner kopiert. Eine Prüfung durchsucht sämtliche Vorlagen nach einem hochgerechneten
Wert ohne Kennzeichnung und schlägt bei einem Treffer fehl; eine zweite prüft dasselbe an
der fertig gerenderten Seite und an der Tabelle.

### Die Verfahren

| Verfahren | Grundlage | Braucht |
|-----------|-----------|---------|
| Bisheriger Verlauf | Zwischenstand, auf die volle Periodenlänge gerechnet | Zwischenablesung mit Stichtag |
| Tagesmittel der Vorperioden | Zwischenstand plus Tagesmittel der Vergangenheit für die Resttage | Zwischenablesung und eine abgeschlossene Periode |
| Wie die Vorperiode | Verbrauch der letzten abgeschlossenen Periode, auf diese Länge gerechnet | eine abgeschlossene Periode |
| Nach Heizsaison verteilt | Zwischenstand, verteilt nach Heizgradtagen statt nach Kalendertagen | Zwischenablesung und Wetterdaten |
| Vorperiode, witterungsbereinigt | Verbrauch der letzten gemessenen Periode, umgerechnet auf die Heizgradtage dieser; für die noch kommenden Tage gilt das Wetter ein Jahr zuvor | eine abgeschlossene Periode und Wetterdaten |

**Ein Verfahren ohne Voraussetzungen liefert keinen Ersatzwert.** Es wird nicht angeboten
und nennt daneben, was ihm fehlt. Wer es beschafft, bekommt beim nächsten Aufruf eine Zahl
mehr. Die beiden witterungsabhängigen Verfahren sind gebaut und geprüft; angeboten werden
sie, sobald eine Wetterquelle Heizgradtage liefert; ein geschätzter Gradtaganteil wäre eine
erfundene Grundlage.

Neben jedem Wert stehen die Selbsteinschätzung des Verfahrens, die Zahl der Stützpunkte und
seine Grundlage in verständlichem Deutsch. Eine Hochrechnung aus zwei Wochen und eine aus
zehn Monaten sehen sonst gleich aus.

**Keine Hochrechnung stützt sich auf die eigene Heizaktivität.** Grundlage ist ausschließlich
abgerechneter Verbrauch. Den Verbrauch über die eigene Messung zu verteilen wäre genau die
Ableitung, die die Anwendung an keiner Stelle vornimmt.

### Der Stichtag der Ablesung

Eine Zwischenablesung braucht den Tag, auf den sie sich bezieht. Ohne ihn ist nicht zu sagen,
welchen Teil der Periode der Wert abdeckt, und eine Hochrechnung, die „heute" unterstellt,
während der Stand von vor zwei Monaten ist, liefert eine Zahl, die niemand nachrechnen kann.
Eine Ablesung ohne Stichtag deckt die ganze Periode ab; so kommt sie aus einer Abrechnung.

### Kosten

Die Kostenprognose entsteht **nur bei vollständiger Kostenstruktur der Vorperiode**. Fehlen
die Grundkosten, fehlt einer Kostenart ihr Verteilerschlüssel oder steht eine Position weder
als Grund- noch als Verbrauchskosten da, entfällt sie mit Angabe des Grundes.

**Grundkosten werden nicht hochgerechnet.** Sie fallen an, ob geheizt wird oder nicht; nur
der verbrauchsabhängige Anteil wird im Verhältnis der Verbrauchsprognose fortgeschrieben.

### Welches Verfahren bisher am nächsten lag

Die Anwendung schreibt jede Nacht mit, was die Verfahren zum erreichten Stand der laufenden
Periode sagen: zu Beginn, nach einem Drittel und nach zwei Dritteln. Ist die Periode
abgeschlossen, vergleicht sie die Einträge mit dem eingetretenen Wert und nennt das Verfahren
mit der geringsten mittleren Abweichung.

**Bewertet wird nur, was festgehalten wurde.** Beim Abschluss einer Periode ersetzt der
abgerechnete Wert den Zwischenstand; rückwirkend nachzurechnen, was ein Verfahren damals
gesagt hätte, hieße die Grundlage von damals zu erfinden. Eine Periode, die abgeschlossen
wurde, bevor die Anwendung mitschrieb, taucht deshalb nicht auf.

**Es ist eine Beobachtung und keine Empfehlung.** Unter drei geprüften Perioden sagt sie
nichts, und die Anwendung schreibt das dazu: Zwei Winter unterscheiden sich stärker
voneinander als zwei Verfahren.

## Kosten

### Was eine Periode gekostet hat

Auf der Seite einer Abrechnungsperiode stehen die Kosten nach Kostenart aufgeschlüsselt, die
im Zeitraum fälligen Abschläge und der Saldo. **Der Saldo bekommt ein Wort und nicht nur ein
Vorzeichen**: „Guthaben", „Nachzahlung" oder „ausgeglichen". „−184,25 €" liest sich je nach
Vorzeichenkonvention als beides, und wer sich vertut, plant mit dem falschen Betrag.

Die Anteile stehen als **Balken, nicht als Kreis**: Balken nebeneinander lassen sich
vergleichen, Kreissegmente nicht, und ein Kreis lügt bei kleinen Anteilen über die Fläche.

### Aufteilung auf die Räume

**Aus Verbrauchseinheiten allein folgt kein Betrag.** Die Aufteilung entsteht nur, wenn alles
vorliegt, was sie braucht: erfasste Kosten, jede Kostenart mit ihrem Verteilerschlüssel, jede
Position als Grund- oder Verbrauchskosten eingeordnet, Ablesungen für die Verbrauchskosten
und Wohnflächen für die Grundkosten. Fehlt eine Angabe, entfällt die Rechnung und die
Anwendung sagt, **welche**, bei fehlenden Wohnflächen mit den Namen der Räume und dem Weg,
sie nachzutragen.

**Zwei Bezugsgrößen, weil es zwei Kostenarten gibt.** Verbrauchskosten folgen den abgelesenen
Einheiten, Grundkosten der Wohnfläche. Grundkosten nach Verbrauch zu verteilen hieße, sie zu
Verbrauchskosten zu erklären.

**Die Rechnung steht dabei, nicht nur ihr Ergebnis:** welcher Betrag, welcher Anteil, welche
Bezugsgröße. Auch die Rundungsdifferenz steht offen da: Gerundete Raumbeträge ergeben in der
Summe selten genau den Ausgangsbetrag, und sie stillschweigend auf den größten Raum zu buchen
wäre die verbreitete Art, eine Abweichung verschwinden zu lassen, die jemand nachrechnet.

**Verteilt wird der Betrag dieser Wohnung.** Was der Abrechner zwischen den Parteien des
Hauses verteilt hat, steht auf seiner Abrechnung und wird hier nicht nachgebaut.

### Verlauf

Unter „Kostenverlauf" stehen Kosten, Abschläge, Saldo und der **Preis je Verbrauchseinheit**
über alle Perioden. Der Preis je Einheit ist die Zahl, an der ein steigender Preis sichtbar
wird, unabhängig vom eigenen Verbrauch: Eine gestiegene Gesamtsumme kann am eigenen Verhalten
liegen, ein gestiegener Preis je Einheit liegt es nicht. Gerechnet wird er nur aus den
Verbrauchskosten, ohne Grundkosten.

Ohne Ablesung oder ohne erfasste Kosten bleibt die Zelle leer, mit der Erklärung daneben und
ohne Null.

## Wasser

Wasser hat eine eigene Seite, weil es eine eigene Größe ist: eigene Einheit, eigener Preis,
eigene Abrechnung. **Es taucht in keiner Wärmekennzahl auf, und keine Wärmekennzahl geht hier
ein.**

**Warm und kalt bleiben getrennte Reihen.** Beides sind Kubikmeter, und beides kostet
Verschiedenes: Warmwasser trägt die Erwärmung mit. In eine Zahl gezogen wäre der Vergleich
mit der Vorperiode wertlos, sobald sich das Verhältnis verschiebt.

Je Periode stehen der Verbrauch, das Mittel je Tag und das Mittel je 30 Tage. **Die Tages-
und Monatswerte sind Mittel und heißen auch so:** Aus einer Periodenablesung folgt kein
Tagesverlauf. Verglichen wird mit der Vorperiode über den Tageswert; zwei verschieden lange
Perioden roh gegeneinanderzustellen ergäbe eine Veränderung, die nur die Länge abbildet.

### Ein rückläufiger Zählerstand

Liegt der Endstand unter dem Anfangsstand, wird der Wert **gespeichert und hinterfragt, nicht
abgewiesen**. Ein rückläufiger Stand ist meist ein Zählerwechsel: Der neue Zähler beginnt bei
null. Die Eingabe zurückzuweisen hieße, einen richtigen Sachverhalt für einen Fehler zu
halten. Die Ablesungsliste und die Wasserseite kennzeichnen ihn.

## Abrechnungsprüfung

Unter „Abrechnungsprüfung" rechnet die Anwendung nach, ob die Zahlen einer Abrechnung
zueinander passen.

**Sie rechnet, sie bewertet nicht.** Ein Befund lautet „Die Summe der Einzelpositionen weicht
um 12,40 € vom ausgewiesenen Gesamtbetrag ab" — nicht „Die Abrechnung ist falsch". Ob eine
Abrechnung richtig oder rechtmäßig ist, festzustellen ist keine Rechenaufgabe und nicht
Sache eines Programms.

### Die zwölf Regeln

| Regel | Was sie nachrechnet |
|-------|---------------------|
| Summe der Einzelpositionen | die erfassten Posten gegen den ausgewiesenen Gesamtbetrag |
| Aufteilung | Grundkosten plus Verbrauchskosten gegen die Gesamtkosten |
| Verteilerschlüssel | ob der ausgewiesene Schlüssel zu den Beträgen passt |
| Vorauszahlungen | die ausgewiesene Summe gegen die eigene Abschlagshistorie |
| Saldo | Kosten minus Vorauszahlungen gegen Nachzahlung oder Erstattung |
| Abrechnungszeitraum | den Zeitraum des Dokuments gegen die angelegte Periode, taggenau |
| Erfassungsgeräte | ob jeder Raum eine Ablesung hat und jedes Gerät bekannt ist |
| Gerätewechsel | ob die Zeiträume der Geräte lückenlos aneinanderpassen |
| Schätzwerte | wie viele Ablesungen geschätzt sind |
| Verbrauchsveränderung | die Veränderung gegenüber der Vorperiode |
| Pflichtangaben | welche Angaben der Auswerter im Dokument nicht gefunden hat |
| Widersprüche | dieselbe Angabe an zwei Stellen des Dokuments, verschieden ausgewiesen |

Jede Regel ist eine eigene Klasse hinter einer gemeinsamen Schnittstelle, ohne Datenbank
prüfbar und **einzeln abschaltbar**. Wer eine Regel nicht braucht, schaltet sie in den
Einstellungen ab, statt ihre Befunde zu überlesen. Überlesene Befunde sind der Anfang davon,
alle zu überlesen.

### Was ein Befund enthält

Regel, Schweregrad, Erwartung, tatsächlicher Wert, Differenz und die Fundstelle im Dokument
mit Seitenzahl. Ein Befund ohne Zahlen zwingt den Leser, die Rechnung selbst zu suchen; ein
Beleg, den man nicht aufschlagen kann, ist keiner.

Fünf Schweregrade: **unauffällig**, **Angabe**, **nicht prüfbar**, **auffällig**,
**widersprüchlich**. Ohne die unteren Stufen landet jeder Hinweis bei „auffällig", und ein
Bericht, in dem alles auffällig ist, wird nicht gelesen.

**Rundungsdifferenzen unter einer einstellbaren Schwelle sind kein Befund.** Ein Bericht mit
vierzig Ein-Cent-Befunden wird nicht gelesen, und die drei Zahlen, auf die es ankommt, gehen
darin unter.

**Was sich nicht prüfen lässt, steht als solches da.** Fehlt eine Angabe, sagt die Regel das
mit ihrem Grund, nicht die stille Auskunft „in Ordnung".

**Nur bestätigte Werte gehen ein.** Ein erkannter Wert aus der Prüfmaske zählt erst, wenn
jemand ihn durchgesehen hat.

### Der Bericht

Eine druckbare Fassung je Periode, gedacht als Anlage zu einer Rückfrage beim Abrechner. Sie
nennt Wohnung, Periode, Dokument und Prüfzeitpunkt, zählt die Befunde je Schweregrad, führt
sie einzeln mit ihren Fundstellen auf, erklärt die Fachbegriffe und trägt die
Gegenüberstellung mit der eigenen Messung als Anhang, sofern es eine gibt.

Sie muss **ohne die Anwendung verständlich sein**: Wer sie in die Hand bekommt, kennt das
Programm nicht. Für ein PDF genügt der Druckdialog des Browsers; ein eigener PDF-Erzeuger
wäre ein Systempaket im Docker-Bild und für Fremdnutzer eine weitere Voraussetzung.

## Liegenschaft

Unter „Liegenschaft" stehen die Summen des ganzen Hauses je Abrechnungsperiode und der
Anteil, den die eigene Wohnung daran ausmacht.

**Ausschließlich Summen.** Aus einer Hausabrechnung werden keine Namen, keine
Wohnungskennungen und keine Einzelverbräuche fremder Parteien übernommen, auch dann nicht,
wenn sie im Dokument stehen. Das Datenmodell hat dafür kein Feld, nicht einmal eines für
Bemerkungen; eine Prüfung sieht in die Klasse und schlägt fehl, sobald jemand eines ergänzt.

**Die Zahlen werden eingetragen, nicht errechnet.** Sie stehen auf der Hausabrechnung; sie
aus den eigenen Werten hochzurechnen ergäbe eine Liegenschaftssumme, die niemand abgerechnet
hat.

**Der eigene Anteil in Prozent ist die Auskunft.** Steigt er, während der Gesamtverbrauch
gleich bleibt, hat sich etwas verschoben: an der eigenen Wohnung oder an der Verteilung.
Welches von beidem, sagt die Zahl nicht.

## Wetter und Heizgradtage

Unter „Wetter" steht die Außentemperatur und, daraus gerechnet, die Kennzahl, mit der sich
sagen lässt, ob ein höherer Verbrauch am Wetter lag.

**Wetter ist optional.** Keine Kernfunktion hängt davon ab. Ohne Wetterquelle funktioniert
die Anwendung vollständig; die wetterabhängigen Anzeigen zeigen dann einen Leerzustand mit
dem Weg zur Einrichtung — **keinen Ersatzwert, keine Vorgabe-Außentemperatur und keine
Herleitung aus Innentemperaturen.** Die eigenen Messwerte zeigen die Wirkung des Heizens und
nicht das Wetter draußen.

### Der Ort

Die Koordinaten stehen am Objekt und werden **von Hand eingetragen**. Die Anwendung ermittelt
sie nie von selbst, auch nicht aus der Anschrift: Der Standort einer Wohnung ist ein
persönliches Datum. Er erscheint in keinem Protokolleintrag und in keiner Fehlermeldung; ein
Protokoll mit den Koordinaten einer Wohnung ist eine Anschrift.

### Die Quelle

Open-Meteo: kein Schlüssel, kein Konto, keine Kosten, freie Lizenz
und ein Archiv mit historischen Tagen. Die Anbindung liegt in `src/Integration/Weather/`;
**kein Anbietername verlässt diesen Ordner.** Ein zweiter Dienst tauscht eine Zeile in der
Dienstkonfiguration aus und die Klasse dahinter.

Ein nächtlicher Lauf holt jeweils den Vortag. Ältere Tage lädt

```bash
php bin/console app:weather:fetch --from=2025-01-01 --to=2025-12-31
```

nach, damit ein Vorjahresvergleich auch dann möglich wird, wenn die Anwendung damals noch
nicht lief.

**Ein Tag wird genau einmal geführt.** Ein erneuter Abruf ersetzt einen vorläufigen Wert
durch den endgültigen und vermerkt das. **Ein Tag ohne Wert entsteht nicht:** Wo das Archiv
nichts liefert, fehlt der Tag.

**Ein ausgefallener Wetterdienst beeinträchtigt nichts weiter.** Der Fehlschlag steht im
Protokoll; Messung und Steuerung laufen unverändert.

### Heizgradtage

Gerechnet nach dem in Deutschland üblichen Verfahren (VDI 2067): Ein Tag zählt mit der
Differenz zwischen Raumbezugstemperatur und Tagesmittel, **aber nur, wenn das Tagesmittel
unter der Heizgrenze liegt.** An einem milden Tag wird nicht geheizt.

Beide Grenzwerte sind Einstellungen; die Vorgaben sind 15 °C und 20 °C. **Sie stehen an jeder
Auswertung, die Heizgradtage verwendet**: Zwei Zahlen aus verschiedenen Heizgrenzen sind
nicht vergleichbar. Sie werden außerdem an jedem Tageswert mitgespeichert: Wer die Einstellung
später ändert, sieht an den alten Zahlen, womit sie entstanden sind.

### Verbrauch je Heizgradtag

Die Zahl, die einen kalten von einem verschwenderischen Winter unterscheidet — je Raum und je
Abrechnungsperiode. Bleibt sie über die Jahre gleich, lag der höhere Verbrauch am Wetter.

**Ohne vollständige Wetterreihe entsteht sie nicht.** Heizgradtage aus zweihundert von
dreihundertfünfundsechzig Tagen sähen aus wie eine Jahressumme; die Abdeckung steht deshalb
an jeder Periode, und eine unvollständige Reihe ist gekennzeichnet.

### Im Raumverlauf

Liegen Wetterdaten vor, läuft die Außentemperatur im Verlauf eines Raums als eigene Linie
mit, **auf derselben Achse wie die Innentemperatur.** 21 Grad drinnen gegen 4 Grad draußen
ist ein unmittelbarer Vergleich; zwei Skalen nebeneinander ließen jede Kurve gleich hoch
aussehen und verglichen nichts mehr.

### In der Hochrechnung

Mit Wetterdaten werden die beiden witterungsabhängigen Verfahren der Hochrechnung angeboten.
Der Gradtaganteil entsteht nur, wenn sowohl die ganze Periode als auch der Zeitraum bis zum
Stichtag vollständig erfasst sind; ein Anteil aus einer halben Reihe sähe genauso überzeugend
aus wie ein belastbarer.

## Anbindungen und Fähigkeiten

Die Anwendung spricht mit der Außenwelt ausschließlich über vier Schnittstellen in
`src/Port/`:

| Port | Wofür |
|------|-------|
| `SmartHomeProviderInterface` | Geräte finden, auslesen, steuern |
| `WeatherProviderInterface` | Tageswerte des Wetters |
| `BillingDocumentParserInterface` | Abrechnungen auslesen — jeder Wert **mit Fundstelle** |
| `NotificationProviderInterface` | Benachrichtigungen versenden |

**Kein Herstellerbegriff verlässt `src/Integration/`.** Ein Test durchsucht den übrigen
Quelltext danach und schlägt fehl, wenn einer auftaucht. Die Trennung erodiert nicht mit
einem Entschluss, sondern mit einer Variablen, die jemand nach der Schnittstelle eines
Herstellers benennt, weil es gerade kürzer war.

**Was ein Gerät kann, meldet es selbst.** Die Fähigkeiten (`Capability`) werden gespeichert
und nicht aus einem Modellnamen abgeleitet; vor jedem Steuerbefehl wird gefragt. Ein Gerät,
das etwas meldet, das die Anwendung nicht kennt, wird trotzdem übernommen; die unbekannte
Fähigkeit steht dann als „nicht unterstützt" da. Ein neues Gerätemodell erzwingt keinen
Programmierschritt.

**Fehler unterscheiden sich nach Wiederholbarkeit.** Eine Zeitüberschreitung lohnt einen
zweiten Versuch, ein falsches Kennwort nicht: Beim zwanzigsten Versuch sperrt die
Gegenstelle das Konto.

**Für Entwicklung und Prüfung gibt es zu jedem Port eine Attrappe** in
`src/Integration/Fake/`, angemeldet ausschließlich in `dev` und `test`. Sie liefert
Verläufe statt Zufallszahlen: Eine Temperatur folgt einem Tagesgang, das Ventil öffnet,
bevor die Temperatur steigt, und das Wetter folgt den Jahreszeiten. An Zufallszahlen ließe
sich keine Auswertung erproben.

## Steuerung

Ab hier ändert die Anwendung etwas in der Wohnung. Ein Fehler heizt oder kühlt tagelang;
entsprechend eng sind die Sicherungen.

**Kein Steuerbefehl aus einem Controller heraus.** Es gibt genau einen Weg: den
Steuerungsdienst. Ein Test liest jede Datei unter `src/Controller/` und schlägt fehl, sobald
dort eine Anlage angesprochen wird.

### Die Kette

Jeder Steuerwunsch durchläuft dieselben Schritte:

1. **Fähigkeit prüfen.** Ein Befehl an ein Gerät, das ihn nicht kennt, ist kein Fehler des
   Benutzers, sondern einer der Anwendung.
2. **Wertebereich prüfen.** Gegen die Grenzen und die Schrittweite, die das Gerät selbst
   meldet. **Ein Wert außerhalb wird abgelehnt, nicht gerundet.**
3. **Befehl anlegen.** Mit Anlass und Urheber, als Teil einer Aktion.
4. **Ausführen**, asynchron und mit Sperre je Gerät.
5. **Nachlesen und vergleichen.**

Abgelehnt wird **vor** dem Anlegen: Ein Befehl an ein abgeschaltetes oder abgemeldetes Gerät
entsteht gar nicht erst.

### Vorzustand und Rücknahme

**Der Vorzustand wird unmittelbar vor der Ausführung gelesen**, nicht aus dem letzten
gespeicherten Messwert übernommen. Zwischen Messung und Befehl können Minuten liegen, in
denen ein Zeitplan oder ein Handgriff am Thermostat den Wert verändert hat.

Aus demselben Grund rechnet eine **relative Änderung** („zwei Grad kälter") erst bei der
Ausführung: Sie bezieht sich auf den Wert von jetzt, nicht auf den von vorhin.

**Ließ sich der Vorzustand nicht lesen, wird trotzdem gesetzt**; der Befehl ist dann aber
gekennzeichnet und von der Rücknahme ausgenommen. Auf einen geratenen Vorzustand
zurückzustellen wäre schlimmer als gar nicht.

### Ergebnis

**Erfolg heißt: nachgelesen und bestätigt.** Eine Anlage, die einen Befehl annimmt und nicht
ausführt, endet auf „gescheitert"; sonst stünde in der Anwendung eine Temperatur, die im
Zimmer niemand eingestellt hat.

Eine Aktion über mehrere Geräte kennt **„teilweise gescheitert"** als eigenen Zustand. „Vier
von fünf Räumen umgestellt" ist eine andere Lage als „nichts umgestellt".

Jeder Befehl steht im Änderungsprotokoll. Auf der Konsole:

```bash
php bin/console app:control:status
php bin/console app:control:status --group=12
```

## Mehrere Räume auf einmal

**Die Funktion, wegen der es die Anwendung gibt.** Die Oberfläche der Anlage kann alle
Thermostate auf denselben Wert setzen; sie kann nicht „alle um ein Grad senken". Genau das
kann diese Seite.

### Auswahl

Räume ankreuzen, einzelne Geräte dazunehmen, oder eine **Gruppe** wählen. Gruppen sind frei
geschnitten und gehören der Anwendung: Mit den Gruppen der Anlage haben sie nichts zu tun:
Es gibt keine Übernahme und keinen Abgleich, weil zwei Wahrheiten über dieselbe Frage
auseinanderlaufen.

**Ein Raum in der Gruppe folgt dem Raum.** Kommt dort ein Thermostat hinzu, ist es dabei.
Ein einzeln aufgezähltes Gerät bleibt, was es ist. Beides steht in der Oberfläche dabei.

Ein Gerät, das über Raum, Gerät und Gruppe dreifach ausgewählt ist, wird trotzdem genau
einmal angesprochen.

### Aktionen

| Aktion | Bedeutung |
|--------|-----------|
| Um einen Betrag verstellen | **Bezogen auf den jeweiligen aktuellen Wert.** 21, 19 und 22 werden bei „+1" zu 22, 20 und 23 |
| Gemeinsame Solltemperatur | Alle auf denselben Wert |
| Komfort-, Absenktemperatur | Für Geräte, die das können; die FRITZ!-Anbindung gehört nicht dazu |
| Betriebsart | Automatik, Handbetrieb, … |

### Vorschau — Pflicht

Vor jeder Ausführung steht eine Tabelle: Gerät, Raum, aktueller Wert, geplanter Wert,
Hinweis. **Der aktuelle Wert wird frisch gelesen**, nicht aus der Messreihe genommen.

- **Begrenzt wird sichtbar.** Wird aus 28 °C bei „+1 °C" wieder 28 °C, steht „Grenze des
  Geräts" daneben.
- **Gerundet wird sichtbar.** Fällt ein Wert zwischen zwei Schritte des Geräts, steht „auf
  die Schrittweite gelegt" daneben.
- **Ausgeschlossene Geräte stehen mit Grund dabei**: keine Fähigkeit, abgeschaltet,
  abgemeldet, nicht erreichbar, außerhalb des Bereichs.
- Bleibt kein ausführbares Gerät übrig, ist die Schaltfläche aus und sagt warum.

**Ohne Bestätigung geschieht nichts**, und **gesendet wird, was in der Vorschau stand**,
nicht, was eine zweite Rechnung Sekunden später ergäbe.

### Ergebnis

„1 erfolgreich, 1 fehlgeschlagen, 0 offen"; je Gerät eine Zeile mit Fehlertext. **Keine
Sammelmeldung „erfolgreich"**, solange ein Befehl gescheitert ist. Solange die Aktion läuft,
holt die Seite den Stand nach; sobald sie beendet ist, hört sie damit auf.

## Schnellaktionen auf der Startseite

**Der Weg wird kürzer, nicht unsicherer.** Was entfällt, ist das Suchen der Auswahlmaske,
nicht die Vorschau. Jede Schnellaktion zeigt dieselbe Vorschau wie die Steuerung und führt
ohne Bestätigung nichts aus.

### Auswahl an den Kacheln

Jede Raumkachel trägt ein Ankreuzfeld, über der Kachelfläche stehen „Alle auswählen" und
„Auswahl aufheben". **Ohne Auswahl sind alle Zimmer gemeint**, und die Leiste sagt das
vorher, mit der Zahl: „Betrifft alle 6 Räume". Eine stille Voreinstellung, die eine ganze
Wohnung verstellt, wäre eine Überraschung mit Folgen.

Die Leiste bleibt beim Blättern stehen: Wer unten eine Kachel ankreuzt, soll nicht wieder
nach oben scrollen müssen.

### Was sie anbietet

- **Temperatur:** −1 °C, −0,5 °C, +0,5 °C, +1 °C. Ein halbes Grad ist der kleinste Schritt,
  den ein Thermostat annimmt; feiner anzubieten hieße, eine Genauigkeit zu versprechen, die
  das Gerät gleich wieder rundet.
- **Profile:** die tatsächlich angelegten, keine feste Liste. Ein Knopf „Eco" ohne Profil
  dahinter verspräche etwas, das die Anwendung nicht hält.
- **Urlaub:** führt in die Urlaubsmaske, mit der getroffenen Auswahl bereits angekreuzt. Ein
  Urlaub braucht Beginn und Ende, und die gehören nicht in eine Leiste mit einem Klick.

### Der Ablauf

Ein Klick holt die Vorschau als Überlagerung, nicht als neue Seite. Sie zeigt dieselben
Angaben wie die Steuerung: betroffene Geräte, aktueller und geplanter Wert, ausgeschlossene
Geräte mit Grund. Erst die Bestätigung darin sendet, und gesendet wird, was dort stand,
nicht was eine zweite Rechnung Sekunden später ergäbe.

Das Ergebnis erscheint an derselben Stelle und aktualisiert sich, solange die Aktion läuft.
Danach steht dort der Rückweg, solange das Zeitfenster der Rücknahme läuft (derselbe Weg
wie im Verlauf, keine zweite Umsetzung).

**Die Überlagerung ist ein `dialog`.** Damit bringt der Browser die Tastaturbedienung mit:
Der Fokus bleibt darin, Esc schließt, und danach steht er wieder auf der Schaltfläche, die
sie geöffnet hat.

### Warum die Kachel den neuen Wert nicht sofort zeigt

**Die Kacheln zeigen Gemessenes, nicht Gesetztes.** Nach einer Aktion bittet die Anwendung
die beteiligten Anlagen um frische Werte, über den gewöhnlichen Abfragelauf, nicht über
einen zweiten Weg. Sobald diese Abfrage durch ist, steht der neue Sollwert in der Kachel.
Ihn vorher einzusetzen, ohne ihn gemessen zu haben, wäre eine erfundene Zahl.

Nur die Kacheln werden nachgeladen, nicht die Seite: Der Rest hat sich nicht geändert, und
ein Neuladen verlöre die Auswahl.

### Wer sie sieht

Für einen Betrachter gibt es weder Leiste noch Ankreuzfelder, und die Adressen antworten
ihm mit 403, falls er sie direkt aufruft.

## Verlauf und Rücknahme

**Jede Steueraktion bleibt nachvollziehbar.** Der Verlauf zeigt, wann jemand was verstellt
hat, mit welchem Anlass und was daraus wurde — je Gerät eine Zeile:

```
29.08.2026 08:15   Alle Heizungen −1 °C
Wohnzimmer     21,0 °C → 20,0 °C   Ausgeführt
Küche          19,0 °C → 18,0 °C   Ausgeführt
Schlafzimmer   20,0 °C → nichts    Gescheitert: Die Anlage war nicht erreichbar
```

Das beantwortet die Frage, die sich beim Vergleich mit einer Abrechnung stellt: Ein
Verbrauchssprung erklärt sich oft aus einer Aktion, die man vergessen hat. Im Verlauf eines
Raums stehen die Aktionen deshalb zusätzlich als Marke auf der Zeitachse.

**Die Historie ist nicht löschbar.** Es gibt dafür keine Schaltfläche und keine Adresse;
eine Historie, die sich bereinigen lässt, belegt nichts. Wer aufräumen will, verwendet die
Aufbewahrungsfrist.

### Rücknahme

Eine abgeschlossene Aktion lässt sich zurücknehmen — **aber nur, wenn das ehrlich möglich
ist**:

- **Nur mit gesichertem Vorzustand.** Befehle, deren Zustand vor der Ausführung nicht
  lesbar war, bleiben außen vor und stehen mit Grund dabei. Eine Rücknahme, die manchmal
  einen geratenen Wert setzt, ist gefährlicher als keine.
- **Nur innerhalb des Zeitfensters** (Vorgabe 24 Stunden, einstellbar). Danach ist der
  Zustand von damals ohnehin überholt.
- **Der aktuelle Wert wird vorher gelesen.** Steht am Gerät etwas anderes, als die Aktion
  gesetzt hat, hat inzwischen jemand anderes eingegriffen; die Vorschau warnt, bevor sie
  überschreibt.
- **Sie überschreibt nichts.** Es entsteht eine neue Aktion, die auf die ursprüngliche
  verweist; die bleibt unverändert stehen.
- **Eine Rücknahme lässt sich nicht zurücknehmen.** Wer den Ausgangszustand wiederhaben
  will, führt die ursprüngliche Aktion erneut aus.

## Zeitpläne und Heizprofile

**Die Pläne der Anwendung stehen neben dem Wochenprogramm der Anlage, nicht darüber.** Zum
vorgesehenen Zeitpunkt setzt die Anwendung einen Sollwert, wie ein Mensch am Rad. Sie
schreibt kein Programm in die FRITZ!Box. Ein dort hineingeschriebener Plan wäre von außen
nicht mehr nachvollziehbar und ließe sich nicht sauber zurücknehmen.

Ein Zeitplan besteht aus Umschaltpunkten: Wochentagsmuster, Uhrzeit, Sollwert. Muster statt
sieben Zeilen: „Mo–Fr um 6 Uhr auf 21 Grad" ist **ein** Umschaltpunkt und nicht fünf.

### Welcher Plan gilt

Ein Plan gilt für ein Gerät, ein Zimmer oder eine Gruppe — oder, ohne jede Zuordnung, für
das ganze Objekt. Treffen mehrere zu, **gewinnt der speziellste**: Gerät vor Zimmer vor
Gruppe vor Objekt. Bei gleicher Genauigkeit gewinnt der zuletzt angelegte. Ohne diese Regel
hinge das Ergebnis an der Reihenfolge in der Datenbank.

Am Raumdetail steht, welcher Plan dort gilt und zu welchem Profil er gehört. Hängen in
einem Zimmer zwei Geräte mit verschiedenen Plänen, steht dort keiner: Einen davon zu nennen
wäre für das andere Gerät falsch.

### Die Vorschau auf 24 Stunden

Die Übersicht zeigt, was die Pläne in den nächsten vierundzwanzig Stunden tun werden, über
alle Pläne hinweg, in zeitlicher Reihenfolge. Ein Punkt, den an jedem Gerät ein
speziellerer Plan schlägt, steht mit dem Vermerk „greift nirgends" dabei und wird **nicht
weggelassen**: Wer seinen Plan in der Liste sucht und nicht findet, hält die Vorschau für
kaputt.

### Ausführung

Ein Lauf je Minute sucht fällige Umschaltpunkte. **Jede Umschaltung läuft über denselben
Steuerungsdienst wie jeder Handgriff** und erscheint in der Historie, als „durch Zeitplan"
und ohne Urheber. Ein zweiter Weg in die Wohnung, an der Historie vorbei, wäre genau der,
den später niemand erklären kann.

- **Eine kurz verpasste Umschaltung wird nachgeholt** (Vorgabe 30 Minuten, einstellbar).
  Ein Neustart darf die Wohnung nicht auf dem Nachtwert stehen lassen.
- **Eine lange zurückliegende wird verworfen und protokolliert.** Ein sechs Stunden alter
  Umschaltpunkt kommt aus einer anderen Tageszeit.
- **Nur der letzte fällige Punkt wird gesetzt.** Wer nach einem Ausfall vier Umschaltungen
  nachholte, verstellte die Wohnung viermal in einer Sekunde.
- **Gerechnet wird in der Zeitzone des Objekts.** Sechs Uhr bleibt sechs Uhr, auch in der
  Nacht der Zeitumstellung; eine ausgefallene Uhrzeit schaltet zur nächsten gültigen.

### Kollision mit dem Programm der Box

Läuft in der Box ein eigenes Wochenprogramm, gewinnt der spätere Eingriff. Die Anwendung
kann das nicht verhindern; **sie sagt es**. Weicht der gelesene Sollwert bei der nächsten
Umschaltung von dem ab, den der Plan zuletzt gesetzt hat, erscheint der Hinweis „von
anderer Seite überschrieben" mit Zeitpunkt.

### Anhalten

**Anhalten ist kein Löschen.** Ein angehaltener Plan schaltet nicht und bleibt mit allen
Umschaltpunkten stehen; wer einen Plan für den Sommer aussetzt, will ihn im Herbst
wiederhaben.

### Heizprofile

Ein Profil fasst einen Sollwert unter einem Namen zusammen, wahlweise mit Zeitplan und mit
dem Verhalten bei offenem Fenster und bei Abwesenheit. Ein Profil anzuwenden ist eine
gewöhnliche Steueraktion mit Vorschau, Bestätigung und Eintrag in der Historie.

Mitgeliefert werden Komfort, Eco, Nacht und Abwesend, **als Vorschläge, nicht als fest
verdrahtete Werte**. Sie entstehen erst, wenn jemand sie anlegt, und lassen sich danach
ändern und löschen wie jedes andere Profil. Vier ungefragt angelegte Profile stünden bei
jedem herum, der sie nie wollte, und ihre Werte behaupteten Behaglichkeit, die niemand
geprüft hat.

Das Verhalten bei offenem Fenster und bei Abwesenheit wird am Profil festgehalten, aber
nicht ausgeführt. Auf ein offenes Fenster reagiert eine Automation mit dem passenden
Auslöser, auf Abwesenheit der Urlaubszeitraum.

## Urlaub und vorübergehende Änderungen

**Beide sind dasselbe Muster mit verschiedenen Zeiträumen:** Zustand merken, abweichenden
Wert setzen, nach Ablauf zurücksetzen. Der Urlaub läuft über Tage und Wochen, die
vorübergehende Änderung über Minuten und Stunden.

### Der Urlaub

Name, Beginn, Ende, Sollwert und die betroffenen Zimmer, Geräte und Gruppen. Beginn und Ende
werden in der Zeitzone des Objekts eingegeben und in UTC gespeichert.

**Zeitpläne werden für die Dauer ausgesetzt, nicht überstimmt.** Sonst schaltete der
Wochenplan die Wohnung mitten im Urlaub wieder auf Wohlfühltemperatur. Ausgesetzt werden nur
die Pläne, die vorher liefen; wer einen Plan vor dem Urlaub selbst angehalten hat, findet
ihn danach angehalten vor.

**Überlappende Urlaubszeiträume werden beim Anlegen abgewiesen.** Zwei Urlaube über dieselbe
Wohnung sind kein Sonderfall, sondern ein Widerspruch: Welcher Vorzustand am Ende gälte,
wäre nicht mehr zu sagen.

Ein laufender Urlaub lässt sich vorzeitig beenden; das stellt sofort wieder her.

### Die vorübergehende Änderung

Sie beginnt sofort. Das Ende lässt sich auf drei Wegen angeben, weil Menschen es verschieden
im Kopf haben:

- **als Dauer:** „für 90 Minuten"
- **als Zeitpunkt:** „bis 18:00"
- **als „morgen früh":** die Uhrzeit dafür ist einstellbar, Vorgabe 07:00

Der Wert kann fest sein oder sich auf den jeweiligen aktuellen beziehen: „Alle Zimmer für
zwei Stunden ein Grad wärmer" ist etwas anderes als ein gemeinsamer fester Wert und in einer
Wohnung mit verschieden temperierten Zimmern meist das Gemeinte.

Zeitpläne laufen dabei weiter; eine kurze Änderung soll den Tagesablauf nicht anhalten.

### Die Wiederherstellung

Der heikle Teil. **Eine Absenkung, die niemand beendet, heizt die Wohnung wochenlang nicht.**

- **Die Fälligkeit steht in der Datenbank, nicht in einem Prozess.** Ein Neustart der
  Anwendung verliert keine geplante Wiederherstellung.
- **Geräte ohne gesicherten Vorzustand werden nicht angefasst.** Auf einen geratenen Wert
  zurückzustellen wäre schlimmer als gar nicht. Sie stehen in einem Hinweis, der sichtbar
  bleibt, bis jemand ihn zur Kenntnis nimmt.
- **Hat sich der Sollwert während der Abweichung von anderer Seite geändert, wird der
  gemerkte Vorzustand trotzdem gesetzt.** Alles andere hieße, eine Abweichung stehen zu
  lassen, die niemand beabsichtigt hat; sie steht als eigene Aktion in der Historie.
- **Eine gescheiterte Wiederherstellung wird mit wachsendem Abstand wiederholt** (Vorgabe
  fünf Versuche, einstellbar) und danach gemeldet. Die ausgesetzten Zeitpläne laufen dann
  wieder: Sie sind der einzige Weg, auf dem die Wohnung ohne Zutun wieder warm wird.

Beide Aktionen (das Setzen und das Zurückstellen) laufen über denselben Steuerungsdienst
wie jeder Handgriff und stehen als gewöhnliche Aktionen in der Historie, die
wiederherstellende mit Verweis auf die setzende.

### Wo es zu sehen ist

- Am **Raum** steht die laufende Abweichung mit Restdauer.
- Auf der **Startseite** steht ein Band, solange ein Urlaub läuft; er erklärt jede Zahl
  darunter.
- In der **Übersicht** stehen alle geplanten, laufenden und abgelaufenen Zeiträume.

## Auffälligkeiten

Die Anwendung sagt von sich aus, wenn eine Heizung viel verbraucht, etwas nicht
zusammenpasst oder eine Störung vorliegt. Sie beschreibt dabei **eine Beobachtung, keine
Ursache**: „Bad wurde ab 08:12 durchgehend beheizt: 4 h 28 min, Schwelle 4 h" ist eine
Beobachtung. „Fenster steht offen" wäre eine Diagnose, es sei denn, ein Fensterkontakt oder
der Regler meldet es tatsächlich.

Jeder Hinweis nennt **Messwert und Schwelle**. Einer ohne beides zwingt zum Nachsehen, und
beim nächsten Mal sieht niemand mehr nach. Darunter steht, was ihn außer einer Störung noch
erklären kann, als Möglichkeiten, nicht als Feststellung.

### Die dreizehn Regeln

| Regel | Beobachtung | Vorgabeschwelle | Takt |
|-------|-------------|-----------------|------|
| Temperatur weit vom Sollwert | Abstand zwischen gemessener Temperatur und Sollwert des Raums | 5 K | 5 Minuten |
| Dauerhaft aktive Heizung | ununterbrochene Heizaktivität | 4 Stunden | 5 Minuten |
| Ungewöhnlich lange Heizintervalle | Anteil am eigenen Mittel dieses Raums | 200 % | nachts |
| Gerät nicht erreichbar | Zeit ohne Kontakt | 60 Minuten | 5 Minuten |
| Batterie schwach | Ladestand | 15 % | 5 Minuten |
| Fehlende Messwerte | Zeit ohne neuen Messwert im Raum | 180 Minuten | nachts |
| Verbrauchssprung | Veränderung gegenüber dem Vorzeitraum | 50 % | nachts |
| Schätzwert in der Abrechnung | ein Schätzwert statt einer Ablesung | ab dem ersten | nachts |
| Gerätewechsel innerhalb der Periode | zwei Zählerstände in einer Periode | ab dem ersten | nachts |
| Unbekannte Gerätenummer | Nummer der Abrechnung ohne erfasstes Gerät | ab der ersten | nachts |
| Nächtliche Heizaktivität | Heizminuten zwischen 23 und 5 Uhr | 60 Minuten | nachts |
| Heizung läuft bei offenem Fenster | laufende Heizung bei gemeldetem offenem Fenster — ohne Kontakt: bei fallender Temperatur | 5 Minuten | 5 Minuten |
| Heizaktivität und Verbrauch weichen ab | Abstand der beiden Veränderungsraten | 50 Prozentpunkte | nachts |

Die Vorgabewerte sind bewusst zurückhaltend. Ein Regelwerk, das täglich zwanzig Hinweise
erzeugt, wird nach einer Woche übersehen — und dann fällt auch der eine wichtige Hinweis
durch.

Verglichen wird **ein Raum mit sich selbst**: Ein Bad heizt anders als ein Schlafzimmer,
und eine gemeinsame Schwelle erzeugte im einen täglich Hinweise und im anderen nie einen.
Von einem **Fenster** ist nur die Rede, wenn ein Gerät „offen" meldet. Hängt im Raum ein
Fensterkontakt, zählt er vor dem Regler: Der Regler schließt bei interner Erkennung aus einem
Temperatursturz. Meldet niemand ein offenes Fenster, ist gemessen ein Temperaturabfall bei
laufender Heizung, und genau so heißt der Hinweis; ein offenes Fenster steht darunter als eine
von mehreren Möglichkeiten. Fällt die Temperatur nicht, bleibt es still: Eine laufende Heizung
allein ist keine Auffälligkeit. Und Heizaktivität wird nie in Verbrauchseinheiten
umgerechnet: Die letzte Regel vergleicht zwei Veränderungsraten und nennt den Abstand in
Prozentpunkten.

### Zwei Takte

Ein nicht erreichbares Gerät merkt man in Minuten, eine Verbrauchsänderung im Jahr. Deshalb
prüft die Anwendung **alle fünf Minuten** nur die fünf Arten, die sich in fünf Minuten
ändern können, und **nachts um 05:00** alles, nachdem Verdichtung, Löschlauf und
Hochrechnung geschrieben haben. Wer nach dem Übernehmen einer Abrechnung nicht bis zur Nacht
warten will, stößt einen vollständigen Lauf über die Schaltfläche oder
`app:anomaly:scan` an.

### Ein Datensatz, kein Eintrag je Lauf

Eine fortdauernde Auffälligkeit wird fortgeschrieben: Der Beginn bleibt, wo er war, der
letzte Blick und die Zahlen wandern mit. Ein Eintrag je Lauf ergäbe bei einem seit drei
Tagen ausgefallenen Gerät viertausend Zeilen, und niemand liest die viertausendste.

Was nicht mehr beobachtet wird, **endet**; es verschwindet nicht. Was einmal auffiel,
bleibt nachlesbar; ein Hinweis, der sich von selbst aus der Liste nimmt, war hinterher nie
da. Aus demselben Grund lässt sich eine Auffälligkeit nicht löschen. Die Stellschrauben
stehen stattdessen im Regelwerk.

Stammt eine Beobachtung aus lückenhaften Daten, steht das dabei: Sie wiegt weniger, und ohne
diese Angabe wöge ein halber Tag so viel wie ein ganzer.

### Vier Zustände

- **offen:** noch nichts geschehen.
- **zur Kenntnis genommen:** gesehen, aber noch nichts getan. Verlangt weiter
  Aufmerksamkeit; wer einen Hinweis nicht sofort erledigen kann, soll ihn nicht wegwerfen
  müssen, um die Liste ruhig zu bekommen.
- **erledigt:** es wurde etwas getan.
- **verworfen:** der Hinweis war für diesen Fall keiner. Dieselbe Art am selben Gegenstand
  schweigt danach 30 Tage (einstellbar); ohne diese Frist wäre das Verwerfen eine
  Schaltfläche ohne Wirkung.

Zu jedem Wechsel lässt sich eine Bemerkung schreiben. Sie ist freiwillig: Wer sie erzwingt,
bekommt „ok" und weiß hinterher nichts.

### Die Übersicht

Zahlen vor Liste. Oben steht, wie viele offen sind, daneben die Verteilung auf die fünf
Schweregrade als Balken; darunter der Verlauf der letzten Wochen als Linie, mit Tagen ohne
Befund als Null; eine Kurve, die nur die Tage mit Befund verbindet, sähe aus wie eine
dauerhafte Störung. Erst danach kommen die einzelnen Hinweise, die schwersten zuerst.

Die Grade heißen hier **unauffällig**, **zur Kenntnis**, **Hinweis**, **auffällig** und
**kritisch**. Eingegrenzt wird nach Zustand, Schweregrad, Raum und Zeitraum. Die Startseite zeigt nur
offene ab „auffällig". Eine Startseite, auf der jeder Hinweis steht, wird nicht gelesen.

### Das Regelwerk

Die Regelseite führt **alle dreizehn Arten** mit ihrer Vorgabeschwelle, ihrem
Vorgabe-Schweregrad, ihrem Geltungsbereich und ihrem Prüftakt. Eine Liste, die nur die
Ausnahmen zeigt, verschweigt, was tatsächlich gilt.

Daneben stehen die Ausnahmen. Eine Ausnahme gilt für das ganze Objekt, einen Raum oder ein
Gerät und kann die Schwelle, den Schweregrad oder die Regel selbst ändern. **Der engste
Geltungsbereich gewinnt:** Eine Regel für ein Gerät schlägt die für seinen Raum, und die
schlägt die für das Objekt; sonst müsste man für eine Ausnahme die allgemeine Regel
abschalten und verlöre sie überall.

Jede Regel ist einzeln abschaltbar. Wer eine nicht braucht, schaltet sie ab, statt ihre
Hinweise zu überlesen: Überlesene Hinweise sind der Anfang davon, alle zu überlesen.

## Benachrichtigungen

Auffälligkeiten erreichen den Betreiber, ohne dass er die Anwendung offen hat. **Alles daran
ist freiwillig:** Nichts an der Anwendung hängt davon ab, dass eine Nachricht ankommt, und
ohne Regel geht nichts hinaus: Eine Anwendung, die nach der Installation ungefragt
Nachrichten verschickt, wird abgeschaltet, bevor jemand die erste gelesen hat.

### Vier Wege

| Weg | Was er braucht | Anmerkung |
|-----|----------------|-----------|
| E-Mail | die Empfangsadresse | Die Zugangsdaten des Postausgangs stehen in `MAILER_DSN`, nicht am Weg |
| Webhook | eine Adresse, wahlweise einen Schlüssel | Betreff und Text gehen als JSON; der Schlüssel als Träger-Schlüssel in der Kopfzeile |
| ntfy | Server und Thema, wahlweise einen Schlüssel | Der Betreff wird zur Titelzeile |
| Gotify | Server und Anwendungsschlüssel | Der Schlüssel geht in die Kopfzeile, nie in die Adresse |

Alle vier lassen sich **kostenfrei betreiben**; ntfy und Gotify laufen auch auf einem Rechner
im eigenen Netz. Ein Schlüssel liegt verschlüsselt (`SecretCipher`), wird nie angezeigt und
steht in keinem Protokolleintrag. Ein leeres Schlüsselfeld beim Speichern behält den
hinterlegten; wer ihn loswerden will, entfernt ihn eigens.

**Der Testversand meldet ehrlich, was nicht ging.** Er unterscheidet einen abgelehnten
Schlüssel, eine nicht erreichbare Gegenstelle und eine Antwort, mit der niemand rechnen
konnte, und hält den letzten Fehlschlag am Weg fest.

### Regeln gegen die Menge

Ein Thermostat mit schwacher Batterie darf nicht stündlich melden. Drei Schrauben halten
dagegen, jede je Regel einstellbar:

- **Sperrfrist:** dieselbe Meldung geht in diesem Zeitraum nicht noch einmal hinaus.
- **Sammelfenster:** mehrere Befunde in diesem Zeitraum gehen als **eine** Nachricht. Die
  Nachricht wartet, bis das Fenster zu ist; ginge sie sofort hinaus, wäre der zweite Befund
  eine zweite Nachricht.
- **Ruhezeit:** in dieser Zeit wird **zurückgestellt, nicht verworfen**. Eine verlorene
  Nachricht ist schlimmer als eine späte. Die Ruhezeit darf über Mitternacht laufen.

Dazu die **Tageszusammenfassung**: einmal täglich alles Offene statt einzelner Anlässe.

**Kritisches geht sofort und einzeln.** Es wartet auf keine Ruhezeit, wird nie
zusammengefasst und kennt keine Sperrfrist; dieselbe kritische Meldung zweimal ist besser
als keine.

Eine Regel gilt für eine Art von Auffälligkeit oder für alle, ab einem Mindest-Schweregrad,
über einen oder mehrere Wege. Mehrere sind sinnvoll: Wer nur eine Adresse führt, merkt einen
ausgefallenen Server erst, wenn er ihn braucht.

### Was in einer Nachricht steht

Der Betreff nennt Raum und Sachverhalt: „Heizmonitor: Wohnzimmer — Gerät nicht erreichbar
(kritisch)". Der Text enthält Beobachtung, Zahlen, Zeitpunkt, das Objekt und die
möglichen Erklärungen; war die Datengrundlage lückenhaft, steht das dabei. Am Ende steht ein
Verweis auf die Anwendung, sofern eine öffentliche Adresse eingestellt ist.

**Keine Zugangsdaten, keine Koordinaten, keine internen Pfade.** Die Nachricht verlässt das
Haus.

### Die Warteschlange

Jede Nachricht steht in der Datenbank, bevor sie hinausgeht. Ein Versand, der nur im
Arbeitsspeicher geplant ist, verschwindet mit dem Neustart, und niemand erfährt, dass er
ausblieb. Die Schlange ist in der Oberfläche einsehbar: Man muss sehen können, dass etwas
hängt.

Der Versand läuft asynchron. Ein wiederholbarer Fehlschlag wird erneut versucht, mit
wachsender Verzögerung; ein abgelehnter Schlüssel nicht: Er wird beim zweiten Versuch nicht
angenommen, und viele Server sperren nach einigen Fehlversuchen. Eine endgültig gescheiterte
Nachricht **bleibt sichtbar** und lässt sich von Hand erneut in die Schlange stellen.

**Ein Ausfall eines Wegs beeinträchtigt die übrigen nicht.** Jede Nachricht steht für sich;
scheitert eine, geht die nächste trotzdem hinaus. Ein Lauf meldet Teilfehler als Teilfehler:
„4 zugestellt, 1 fehlgeschlagen".

Geplant wird alle fünf Minuten, versendet jede Minute; eine zurückgestellte Nachricht wird
sonst nie fällig. Beide Läufe lassen sich in der Oberfläche von Hand anstoßen.

## Automationen

Wenn das passiert, tue jenes. **Hier greift die Anwendung ohne Rückfrage in eine bewohnte
Wohnung ein**; das ist der Sinn einer Automation und der Grund für vier Sicherungen, die
Sicherungen sind und keine Bequemlichkeiten: abschaltbar, nachvollziehbar, protokolliert,
vorher erprobbar.

### Neun Auslöser

| Auslöser | Was er beobachtet |
|----------|-------------------|
| Zu einer Uhrzeit | ein fester Zeitpunkt an gewählten Wochentagen |
| Raum wärmer als | die gemessene Temperatur eines Raums über einem Wert |
| Raum kälter als | dieselbe unter einem Wert |
| Während eines Urlaubs | ein laufender Urlaubszeitraum |
| Fenster gemeldet offen | ein Fensterkontakt meldet „offen" |
| Fenster gemeldet geschlossen | derselbe meldet „geschlossen" |
| Gerät nicht erreichbar | Zeit ohne Kontakt über einer Schwelle |
| Bei Sonnenaufgang | aus den Koordinaten gerechnet, mit Versatz in Minuten |
| Bei Sonnenuntergang | dasselbe am Abend |

**Ein Auslöser beschreibt eine Bedingung, kein Ereignis.** Der Lauf sieht jede Minute nach,
ob sie zutrifft; ein verpasster Lauf ist damit ein verspäteter und kein verlorener.

**Ein veralteter Messwert löst nichts aus.** Dass es vor drei Stunden kalt war, ist kein
Grund, jetzt zu heizen; dafür gibt es die Auffälligkeiten.

**Ohne Fensterkontakt gibt es keinen Fensterauslöser.** Eine Automation, die auf ein Fenster
hört, das niemand meldet, löste nie aus; sie lässt sich deshalb gar nicht erst anlegen. Aus
demselben Grund braucht ein Sonnenauslöser den Ort des Objekts: Ein geschätzter Sonnenaufgang
läge im Dezember um anderthalb Stunden daneben.

Ein Kalender als Auslöser fehlt mit Absicht: Er verlangte eine weitere Anbindung samt
Zugangsdaten für einen selten gebrauchten Fall.

### Bedingungen

Zusätzliche Einschränkungen, von denen **alle** zutreffen müssen: ein Uhrzeitfenster (das über
Mitternacht laufen darf), bestimmte Wochentage, eine Außentemperatur unter einem Wert, ein
Raum über oder unter einem Wert. Ohne Bedingung löst der Auslöser allein aus.

**Was sich nicht prüfen lässt, trifft nicht zu.** Ohne Wetterreihe gibt es keine Aussage
darüber, ob es draußen kälter als fünf Grad ist; sie zu unterstellen hieße, aufgrund einer
Annahme in eine Wohnung zu greifen.

### Aktionen

Solltemperatur setzen, Solltemperatur verstellen, Heizprofil anwenden, Gruppe schalten,
Benachrichtigung senden, **in fester Reihenfolge**. „Erst das Profil, dann das Bad zwei Grad
wärmer" ergibt etwas anderes als umgekehrt; für dasselbe Gerät gewinnt die spätere Aktion.

Jede Aktion geht denselben Weg wie ein Handgriff: über die Steuerungskette mit
Fähigkeitsprüfung, Wertebereich und Historie. **Alle Zielwerte eines Laufs gehen in eine
Befehlsgruppe**; der Lauf ist damit eine Aktion in der Historie und nicht fünf. Dort steht
sie als „Automation: <Name>".

Beim Verstellen wird der Bezugswert **jetzt** an der Anlage gelesen. Ist er nicht zu lesen,
entsteht kein Zielwert und keine erfundene Null.

### Der Probelauf

**Die wichtigste der vier Sicherungen.** Eine Automation, die man nur im Ernstfall erprobt,
wird beim ersten Auslösen zum Experiment — mit der Heizung einer bewohnten Wohnung.

Der Probelauf zeigt zweierlei:

- **Was jetzt geschähe:** ob der Auslöser zutrifft, welche Bedingung im Weg steht und welche
  Aktionen liefen, mit den betroffenen Geräten. Ausgeführt wird nichts.
- **Der Blick zurück:** wie oft die Automation in den letzten Tagen ausgelöst hätte. Eine, die
  vierzigmal geschaltet hätte, ist falsch gebaut. Die Zahl ist eine Schätzung und sagt das:
  Gerechnet wird gegen den heutigen Zustand der Räume; für zeitgebundene Auslöser stimmt sie
  genau.

Vorschau und Ernstfall gehen durch **dieselbe** Auswertung; zwei getrennte Wege ergäben eine
Vorschau, die etwas anderes zeigt, als danach geschieht.

### Die Sicherungen

- **Einmal je Eintreten.** Eine Automation führt aus, wenn ihr Auslöser eintritt, und erst wieder,
  wenn er zwischendurch nicht mehr zutraf. Wer den Wert danach von Hand zurückstellt, behält
  ihn, auch wenn der Raum weiter kalt ist.
- **Höchstzahl je Tag.** Wird sie erreicht, **schaltet sich die Automation ab** und meldet
  das. Eine schwingende Bedingung könnte sonst stundenlang hin- und herschalten; wer das erst
  am Verbrauch merkt, hat einen Winter lang geheizt und gelüftet zugleich. Abschalten ist
  laut, Drosseln ist leise.
- **Urlaub und Auszeit haben Vorrang.** Wer verreist ist, hat eine Entscheidung getroffen. Wer
  es anders will, sagt es der Automation ausdrücklich. Eine Benachrichtigung greift nicht in
  die Wohnung ein und geht deshalb auch im Urlaub hinaus.
- **Jeder Lauf steht im Protokoll,** sobald der Auslöser zutraf, auch dann, wenn nichts
  geschah, samt der Bedingung, an der es lag. Ein Eintrag je Minute und Automation ergäbe
  dagegen ein Protokoll, in dem nichts steht.
- **Ein Griff schaltet ab.** Wer merkt, dass eine Automation Unsinn macht, soll sie nicht erst
  über ein Formular stillstellen müssen.

Ausgewertet wird **minütlich**; ein Zeitauslöser steht auf die Minute genau. Von Hand geht es
mit `app:automation:run`; was dabei geschieht, geschieht wirklich.

## Heizkosten-Simulation

**Die Frage lautet: was bringt es, wenn ich ein Grad runtergehe.** Die Antwort kommt aus den
eigenen Tagen dieser Wohnung und nirgendwoher sonst.

### Das Verfahren, offen

Für jeden Tag mit Heizbedarf stehen drei gemessene Größen nebeneinander: der eingestellte
Sollwert, die Heizgradtage aus der Wetterreihe und die Heizdauer aus den erkannten
Intervallen. Daraus entsteht je Raum eine Ausgleichsgerade der **Heizminuten je Heizgradtag
über dem Sollwert**.

Der Bezug auf Heizgradtage ist der Kern: Ohne ihn wäre jeder Winter eine eigene Welt. Ein
kalter Januar bei 20 Grad hat mehr Heizstunden als ein milder März bei 22; aus dem
Vergleich der Rohstunden folgte das Gegenteil des Richtigen.

Die Steigung der Geraden ist die ganze Antwort: Sie sagt, was ein Grad in **diesem** Raum
ausmacht. Die Zeichnung auf der Seite zeigt die Punkte mit ihrer Geraden; wer sieht, wie
weit sie streuen, sieht, wie belastbar die Aussage ist.

### Wann nicht simuliert wird

**Zu wenige Tage**, und die Gerade folgt dem Zufall. **Zu wenig Abstand zwischen kleinstem
und größtem Sollwert**, und ihre Steigung ist geraten. Wer immer 21 Grad eingestellt hatte,
liefert keine Grundlage für die Schätzung von 20 Grad.

In beiden Fällen wird die Simulation **nicht angeboten, sondern erklärt**. Eine Faustformel
an dieser Stelle sähe aus wie eine Messung und wäre eine Erfindung. Beide Grenzen sind
Einstellungen: `simulation.minimum_points` und `simulation.minimum_spread`.

### Was herauskommt

- Die erwartete Heizdauer beim heutigen und beim simulierten Sollwert, **jede mit ihrer
  Bandbreite**. Eine Punktschätzung ohne Streuung sähe aus wie eine Zusage.
- Die Änderung absolut und in Prozent.
- Ein Satz, der die Unsicherheiten nennt: Wetter, Nutzungsverhalten, Bauzustand.

**Jede Zahl trägt „Schätzung" unmittelbar am Wert**, nicht als Fußnote. Eine Fußnote reist
nicht mit, wenn jemand eine Zeile in ein Schreiben kopiert.

**Nichts davon wird gespeichert.** Eine Simulation ist keine Messung; ein abgelegtes Ergebnis
fände über kurz oder lang den Weg in eine Auswertung und stünde dort neben Zahlen, die
tatsächlich gemessen wurden.

### Die Kostenangabe

Sie erscheint **nur**, wenn eine abgeschlossene Abrechnungsperiode mit vollständiger
Kostenstruktur vorliegt — und dann als Größenordnung mit Bandbreite, auf volle
Währungseinheiten gelegt und nie auf den Cent.

Der Maßstab ist ein **gemessenes Paar**: so viele Stunden wurde geheizt, so viel stand an
Verbrauchskosten auf der Abrechnung. Das ist keine Umrechnung von Heizaktivität in
Verbrauchseinheiten (`ADR-005`), sondern die Erfahrung dieses Haushalts, und sie gilt auch
nur für ihn.

Ohne diese Grundlage bleibt es bei der Heizdauer, und die Seite sagt, warum.

## Schnittstelle

**Alles unter `/api/v1`, alles hinter einem Token.** `/health` bleibt die einzige offene
Adresse. Antworten kommen in JSON, Zeitangaben nach ISO 8601 in UTC, Beträge und Mengen als
Zeichenkette; als Gleitkommazahl käme beim Empfänger eine Summe an, die um Cents danebenliegt.

### Zugriffstoken

Token werden je Anwendungsfall vergeben: eines für die Auswertung, eines für die
Hausautomation. Jedes trägt Namen, Rechteumfang, Ablaufdatum und den Zeitpunkt der letzten
Verwendung.

**Der Schlüssel wird genau einmal angezeigt.** Abgelegt ist nur sein SHA-256-Hash; wer ihn
nicht notiert, legt ein neues Token an. Das ist unbequem und der einzige Weg, bei dem ein
gestohlener Datenbestand keine Zugänge enthält.

**Zwei Rechteumfänge, und der zweite ist der gefährliche.** `read` liest Auswertungen und
verstellt nichts. `control` darf Steuerbefehle anlegen und greift damit in die Wohnung ein;
er wird in der Oberfläche mit einer Warnung vergeben und schließt `read` mit ein. Jeder
Zugriff mit `control` erscheint im Änderungsprotokoll, mit dem Namen des Tokens, nicht mit
dem des Kontos, das es ausgegeben hat.

Ein Widerruf wirkt sofort: Es gibt keine Sitzung, die ihn überdauern könnte.

### Lesen

```
GET /api/v1/rooms
Authorization: Bearer hzm_…
```

Es gibt `/properties`, `/rooms`, `/devices`, `/measurements`, `/statistics`,
`/heating-intervals`, `/billing-periods`, `/billing-readings`, `/costs`, `/anomalies` und
`/commands`. Je nach Endpunkt filtern `property`, `room`, `device`, `metric`, `from` und
`until`.

**Geblättert wird über Zeiger und nie über Versatz.** Jede Antwort trägt `data` und `next`;
`next` geht als `cursor` in den nächsten Aufruf, und ein fehlendes `next` heißt: Das war
alles.

```json
{"data": [{"id": 3, "name": "Wohnzimmer"}], "next": "eyJpIjozfQ"}
```

`OFFSET 900000` ließe die Datenbank neunhunderttausend Zeilen lesen und wegwerfen; bei einer
Messreihe über Jahre ist das unbrauchbar. Und ein Zeiger verrutscht nicht, wenn während der
Blätterung neue Werte hinzukommen.

**Jeder Wert trägt seine Herkunft**, und was hochgerechnet ist, sagt es an sich selbst.

### Steuern

`POST /api/v1/commands` verlangt ein Token mit `control` **und zwei Aufrufe**. Der erste
liefert die Vorschau samt Abdruck:

```json
{"preview": true, "changes": [...], "excluded": [...], "confirmation": "a1b2…"}
```

Der zweite schickt denselben Körper zurück, ergänzt um `confirmation`. Passt der Abdruck
nicht mehr zur Lage, wird abgewiesen: Der Aufrufer bekommt, was er gesehen und bestätigt hat,
und nicht das Ergebnis einer zweiten Rechnung Sekunden später. Die Bestätigung vor einer
Steueraktion gilt auch über die Schnittstelle.

### Fehler

Immer dieselbe Form, und nie mit einem internen Pfad, einem Klassennamen oder einer
Ablaufspur darin:

```json
{"error": {"code": "forbidden", "message": "Der Rechteumfang dieses Tokens reicht dafür nicht."}}
```

### Beschreibung

`GET /api/v1/openapi.json` liefert die Beschreibung, **aus den Wegweisern erzeugt und nicht
von Hand gepflegt.** Eine von Hand gepflegte Beschreibung ist genau so aktuell wie die
Aufmerksamkeit dessen, der zuletzt einen Endpunkt geändert hat, und eine falsche ist
schlimmer als keine. Dieselbe Übersicht steht in der Anwendung unter **Schnittstelle**.

## Ereignisziele

Ein Ziel ist eine Adresse, die bei bestimmten Ereignissen aufgerufen wird, für
Hausautomation, Auswertungen und eigene Anwendungen.

**Acht Ereignisse:** `measurement.created`, `device.online`, `device.offline`,
`anomaly.detected`, `billing.imported`, `command.created`, `command.completed`,
`command.failed`.

**Messwerte gehen zusammengefasst hinaus**, je Abfragerunde ein Aufruf mit Anzahl und
Zeitraum. Je Einzelwert wären es bei einem Fünf-Minuten-Takt über hunderttausend Aufrufe im
Jahr — für eine Auskunft, die sich in einem Aufruf sagen lässt.

### Signatur

Ist ein Geheimnis hinterlegt, trägt jeder Aufruf den Kopf

```
X-Heizmonitor-Signature: t=<Zeitstempel>,v1=<HMAC-SHA256(Geheimnis, "<Zeitstempel>.<Körper>")>
```

Der Zeitpunkt gehört in die Rechnung: Nur über den Körper signiert ließe sich ein
mitgeschnittener Aufruf beliebig oft wiederholen. Das Verfahren ist von Hand nachrechenbar;
was sich nicht nachrechnen lässt, kann der Empfänger auch nicht prüfen.

### Zustellung

**Asynchron, mit Wiederholung und Fehlerkorb.** Ein Ereignis entsteht mitten in einem Lauf,
der etwas anderes tut; ein nicht erreichbarer Empfänger hielte ihn auf. Gescheitertes bleibt
sichtbar und lässt sich erneut verschicken; ein Aufruf, der ins Leere lief, meldet sich
nicht von selbst.

Nach mehreren Fehlschlägen in Folge wird ein Ziel **abgeschaltet und das gemeldet**. Wie
viele Versuche, wie lange die Wartezeit und ab wann abgeschaltet wird, steht unter
Einstellungen.

Je Ziel gibt es eine Testauslösung. Sie meldet ehrlich, was nicht ging: Eine Schaltfläche,
die immer „in Ordnung" sagt, ist schlimmer als keine.

## Ausgabe der Daten

Die Daten gehören dem Betreiber. Unter **Export** verlässt jeder Bestand die Anwendung in
der Form, in der er weiterverarbeitet werden kann.

**Sieben Gegenstände:** Messwerte, Tageswerte, Heizintervalle, Steuerungshistorie,
Ablesungen, Kosten und Hinweise. **Vier Formen:** CSV, JSON, Excel und die Druckansicht für
ein PDF. Eingegrenzt wird nach Raum, Gerät, Zeitraum und Abrechnungsperiode.

**Jeder ausgegebene Wert trägt seine Herkunft als eigene Spalte**: gemessen, hochgerechnet
oder korrigiert. Als Fußnote wäre sie beim ersten Sortieren verloren: In einer
Tabellenkalkulation gibt es keine Fußzeile, auf die sich jemand berufen könnte, und ein
Prognosewert ohne Kennzeichnung ist genau der Fehler, den die Anwendung sonst überall
verhindert.

**CSV kommt deutsch heraus:** Semikolon als Trenner, Komma als Dezimaltrenner, ein
Steuerzeichen für UTF-8 am Anfang. Ohne das erste zerlegte eine deutsche
Tabellenkalkulation jede Dezimalzahl in zwei Spalten, ohne das letzte machte sie aus
„Küche" ein „KÃ¼che".

**Jeder Lauf entsteht im Hintergrund.** Ein Export über zwei Jahre Messwerte hat Millionen
Zeilen; er darf keinen Aufruf blockieren. Der Lauf steht sofort in der Liste, mit Zustand,
Zeilenzahl und Größe, und die Datei kommt danach. Geschrieben wird zeilenweise; auch eine
Arbeitsmappe entsteht ohne Speicherüberlauf.

Die Druckansicht ist der Weg zum PDF und nimmt keinen Umweg über eine Datei: Sie öffnet den
Druckdialog des Browsers.

## Sicherung, Wiederherstellung und Löschung

Unter **Sicherung** entsteht der ganze Bestand als Archiv: Datenbankabzug, Einstellungen,
archivierte Abrechnungen und eine Beschreibungsdatei mit Zeitpunkt, Umfang, Fassung,
Schemastand, Datensatzzahlen je Tabelle und Prüfsummen.

**Der Umfang ist wählbar.** Zwölf Millionen Messwerte im Jahr sind kein kleiner Anhang; wer
vor einem Deployment schnell sichern will, nimmt die Sicherung *ohne Messwerte*. Die
Tabelle bleibt darin, nur ihre Zeilen fehlen, und die Beschreibung sagt es.

**Was nicht mitgeht, steht in der Beschreibung.** Zugangsdaten liegen verschlüsselt in der
Sicherung, der Schlüssel dazu steht in der Umgebung der Anwendung und gehört getrennt
gesichert. Ohne ihn bleiben die Verbindungen nach einer Wiederherstellung unlesbar. Wer
das nicht weiß, hält die Sicherung für vollständig.

**Optional verschlossen.** Ist ein öffentlicher Schlüssel hinterlegt, verlässt jede
Sicherung das Verzeichnis nur verschlossen; geöffnet wird sie mit dem geheimen Teil des
Paares, und der gehört auf einen anderen Rechner. Eine Sicherung auf einem Netzlaufwerk ist
sonst eine Kopie der ganzen Anlage für jeden, der hinsieht. Verschlossen wird
abschnittsweise, jeder Abschnitt für sich beglaubigt: Ein verändertes oder abgeschnittenes
Archiv fällt beim Öffnen auf.

### Der Weg zurück

Erst prüfen, dann zeigen, dann fragen, dann einspielen. Keiner der vier Schritte lässt sich
überspringen:

- Eine **manipulierte** Sicherung wird an der Prüfsumme erkannt und abgelehnt.
- Eine Sicherung aus einer **neueren** Fassung wird abgelehnt, nicht versucht. Verglichen
  wird über die Wanderungen und nicht über eine Fassungsnummer: Eine Wanderung, die es hier
  nicht gibt, ist eine aus der Zukunft.
- Eine Sicherung aus einer **älteren** Fassung wird angenommen; die ausstehenden Wanderungen
  laufen danach.
- Die **Vorschau** stellt beide Zahlen nebeneinander: was heute in jeder Tabelle steht und
  was danach darin stünde.
- **Vor dem Überschreiben entsteht eine Sicherung des aktuellen Standes.** Wer die falsche
  Datei erwischt hat, soll zurückkönnen.

Eine verschlossene Sicherung wird an der Konsole eingespielt und nicht in der Oberfläche,
dort, wo der geheime Schlüssel mitgegeben werden kann.

### Alles löschen

Die vollständige Löschung entfernt sämtliche Fachdaten samt abgelegten Belegen und
Ausgabedateien und hinterlässt den Zustand einer Neuinstallation; Sicherungen bleiben. Sie verlangt zwei Bestätigungen, und die zweite ist der **Name des
Objekts**: Ein „ja" klickt man aus Versehen; einen Namen abzuschreiben, während daneben
steht, was verloren geht, tut man nicht nebenbei. Konten und Änderungsprotokoll bleiben:
Ohne Konto käme niemand mehr hinein, und gerade der Eintrag über diese Löschung muss
nachlesbar bleiben.

## Demo-Bestand

Wer ein Selfhosting-Werkzeug findet und es ohne Hardware nicht ansehen kann, probiert es
nicht aus. Ein Befehl (oder eine Schaltfläche in den Einstellungen) legt deshalb einen
vollständigen Beispielbestand an:

```bash
php bin/console app:demo:install
```

Eine Wohnung mit sechs Räumen, zwei Anlagen und zehn Geräten, zwei Jahre Messwerte im
Viertelstundentakt, drei Abrechnungsperioden mit Kosten, Abschlägen, Ablesungen, einem
Gerätewechsel und einem Schätzwert, dazu Wetter, Auffälligkeiten und Steuerungshistorie.

**Gerechnet, nicht gewürfelt.** Je Viertelstunde: Das Ventil öffnet, wenn es unter dem
Sollwert liegt; der Raum gewinnt Wärme über den Heizkörper und verliert sie nach draußen.
Daraus folgt von selbst, was ein Bestand zeigen soll: Das Ventil läuft der Temperatur
voraus, die Heizdauer steigt mit der Kälte, und die Nachtabsenkung sieht aus wie eine.
Zufallszahlen sähen auf jedem Diagramm aus wie Rauschen.

**Derselbe Startwert ergibt denselben Bestand.** Das ist der zweite Zweck, und er wiegt
schwerer als der erste: Zwei Jahre Messdaten mit bekanntem Verlauf sind der einzige Weg,
Verdichtung, Heizintervalle und Vergleich gegen ein *erwartetes* Ergebnis zu prüfen, statt
nur gegen „es kommt irgendetwas heraus".

**Verdichtet wird über die echten Wege.** Tageswerte, Monatswerte und Heizintervalle
entstehen durch dieselben Dienste, die auch nachts laufen. Ein Bestand mit selbst
geschriebenen Aggregaten verdeckte einen Fehler in der Verdichtung, statt ihn zu zeigen.

**Nicht alles ist heil.** Ein Gerät meldet keine Ventilstellung; an ihm wird die Ableitung
über den Vergleich von Ist und Soll geprüft. Eines hat eine schwache Batterie, eines eine
Datenlücke von drei Tagen im Monat, im Schlafzimmer wird gelüftet. Und ein Raum springt in
der letzten Periode im abgerechneten Verbrauch, ohne dass mehr geheizt worden wäre — genau
der Fall, den die Gegenüberstellung finden soll.

**Er ist durchgehend gekennzeichnet:** ein Band auf jeder Seite, ein Vermerk am Objekt.

```bash
php bin/console app:demo:install --seed=7 --years=1   # anderer Bestand, kürzer
php bin/console app:demo:install --days=30            # nur ein Monat
php bin/console app:demo:remove                       # wieder weg
```

**Neben echten Daten geschieht nichts.** Der Befehl weigert sich; wer es trotzdem will,
sagt `--force`. In der Oberfläche gibt es dieses `--force` nicht.

## Betriebsübersicht

Der gefährlichste Zustand dieser Anwendung ist nicht der Absturz, sondern der **stille
Stillstand**: Der Verbraucher läuft nicht mehr, die Oberfläche zeigt weiterhin die zuletzt
gespeicherten Werte, und alles sieht in Ordnung aus. Erst Wochen später fällt die Lücke in
der Messreihe auf — dann, wenn sie gebraucht wird.

Unter **Betrieb** steht deshalb je Bestandteil eine Zahl und nicht nur eine Ampel:

| Bereich | Was dort steht |
|---------|----------------|
| Datenbank | erreichbar, Antwortzeit, belegter Platz, ausstehende Wanderungen |
| Verbindungen | wie viele arbeiten, letzte erfolgreiche Abfrage, Fehlschläge in Folge |
| Erfassung | Zeit seit dem letzten Messwert, erwarteter Takt — **die wichtigste Zahl** |
| Verdichtung | letzter Lauf, ältester unverdichteter Tag |
| Warteschlange | offene Nachrichten, Inhalt des Fehlerkorbs, älteste offene Nachricht |
| Steuerung | offene Befehle, Fehlschläge der letzten 24 Stunden |
| Benachrichtigung | nicht zugestellte Nachrichten |
| Sicherung | letzte Sicherung, Alter, Datei |
| Platte | freier Platz, Wachstum je Tag, geschätzte Restlaufzeit |

Jede Zeile hat ihre eigene Warnschwelle in den Einstellungen: Was auf einem Kleinrechner im
Keller normal ist, wäre auf einem Mietserver ein Befund. **Der schlechteste Einzelwert
entscheidet über das Ganze**: Lauter grüne Zeilen und eine rote ergeben keine grüne Anwendung.

### Für eine Überwachung

```bash
php bin/console app:health            # Tabelle für Menschen
php bin/console app:health --json     # Struktur für ein Werkzeug
```

**Der Rückgabewert ist die eigentliche Auskunft:** `0` grün, `1` Warnung, `2` Fehler. Ein
Wächter im Cron liest keine Tabelle. Dieselben Zahlen liegen unter `/betrieb/zustand.json`,
angemeldet, versteht sich.

**Der offene `/health`-Endpunkt bleibt wortkarg.** Er sagt `{"status":"ok"}` und sonst
nichts: keine Fassung, keinen Pfad, keine Zahl. Jede weitere Auskunft wäre eine Auskunft an
jeden.

### Selbstüberwachung

Drei Prüfungen laufen zusätzlich im Prüflauf der Auffälligkeiten und werden damit zu einer
Meldung, die den eingerichteten Weg nimmt: **Erfassung steht**, **Verdichtung im Rückstand**,
**Warteschlange staut sich**. Sie laufen in einem anderen Prozess als die Erfassung; ein
Wächter, der mit dem Überwachten stirbt, ist keiner.

## Datenschutz

- Keine Cloud-Pflicht. Die Anwendung läuft vollständig auf eigener Infrastruktur.
- Keine Telemetrie. Es werden keine Daten an den Entwickler gesendet.
- Keine personenbezogenen Daten anderer Mieter. Aus einer Hausabrechnung werden
  ausschließlich Summen übernommen.
- Zugangsdaten liegen verschlüsselt, nie im Klartext und nie im Protokoll.
- Externe Dienste (Wetter, Benachrichtigung) sind optional. Eine Nachricht, die das Haus
  verlässt, trägt keine Zugangsdaten, keine Koordinaten und keine internen Pfade.
- Alle Daten sind vollständig exportierbar und vollständig löschbar.

## Sicherheit

**Die FRITZ!Box gehört nicht ins Internet.** Die Anwendung spricht sie aus dem lokalen Netz
an. Für den Betrieb auf einem Mietserver ist ein Tunnel oder ein VPN vorgesehen; eine
Portfreigabe ist keine unterstützte Betriebsart.

Steuerbefehle werden nie blind ausgeführt: Vor jeder Änderung stehen die betroffenen
Geräte, ihre aktuellen und ihre geplanten Werte, und es braucht eine Bestätigung.
Fehlgeschlagene Einzelbefehle werden als solche gemeldet, nicht als Teil einer pauschalen
Erfolgsmeldung.
