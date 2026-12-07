# Änderungsliste

Alle nennenswerten Änderungen an diesem Projekt werden hier festgehalten.

Das Format folgt der Empfehlung „Keep a Changelog": nach Fassung geordnet, innerhalb einer
Fassung nach Hinzugefügt, Geändert, Veraltet, Entfernt, Behoben und Sicherheit. Die
Versionsnummern folgen der semantischen Versionierung.

## Unveröffentlicht

### Hinzugefügt

- `app:user:delete` löscht ein Konto endgültig; das Änderungsprotokoll behält nur seine Kennung
- Raumverlauf: Vergleich mit demselben Zeitraum ein Jahr zuvor, mit Außentemperatur und Heizgradtagen. Ersetzt die beiden Platzhalter am Fuß der Seite
- Rang je Gerät für die Raumtemperatur: Raumfühler vor Heizkörperregler vor Sonstigem, einstellbar; eine Steckdose zieht den Raum nicht mehr nach unten
- Vorheizen vor einem Schaltpunkt wird gelesen und zählt zur Heizdauer
- Fensterkontakte FRITZ!Smart Control 350 als eigene Geräte mit Zustand und Batterie; der Wechsel wird mit dem Zeitpunkt der Box abgelegt
- Die Auffälligkeit „Heizung läuft bei offenem Fenster" stützt sich auf den Kontakt im Raum, wo einer hängt
- `composer bench` misst Startseite, Verdichtung und Heizintervalle gegen einen Bestand von einem Jahr
- Auf dem Handy werden Tabellen zu Karten mit beschrifteten Werten, Tippziele sind groß genug, und die
  Auswertung der Startseite startet zugeklappt
- Ganz oben auf der Startseite steht eine Übersicht: Gesamtzustand, Räume mit Ist und Soll, drei
  Kennzahlen und der nächste Schaltpunkt oder ein laufender Urlaub. Die Räume stehen vor den
  Diagrammen, und die Auswertung lässt sich zuklappen
- Die Anmeldung ist zweigeteilt, mit Markenfläche, einblendbarem Kennwort und einem Hinweis auf die
  Feststelltaste. Karten und Kacheln tragen weichere Rundungen und einen leichten Schatten
- Auf schmalen Bildschirmen steht das Menü hinter einem Hamburger, statt den Inhalt nach unten
  zu schieben. Es funktioniert ohne JavaScript
- Eine abfotografierte Abrechnung lässt sich einlesen. Alle Aufnahmen auf einmal ausgewählt
  ergeben einen Beleg mit einer Seite je Aufnahme; der Text wird von einer Texterkennung
  geholt, die offline auf derselben Maschine läuft wie die Anwendung. Eine Abrechnung nennt
  Namen, Anschrift und Verbrauch eines Haushalts. Sie verlässt diesen Rechner nicht
- Jeder Wert nennt, ob sein Text gelesen oder erkannt wurde. Ein erkannter Wert ist eine
  Vermutung mit Fundstelle und steht in der Prüfmaske als erkannt da: Eine Texterkennung
  verwechselt 8 und 6, 1 und 7, und wer das nicht sieht, hält sie für eine Ablesung
- Die Betriebsseite meldet, ob die Texterkennung vorliegt. Ohne sie nähme die Anwendung
  Aufnahmen an und könnte sie erst beim Lesen nicht verarbeiten. Die Meldung träfe dann
  den Falschen
- Ein Auswerter für die Jahresrechnung eines Wärme- und Wasserlieferanten. Sie liegt im
  selben Umschlag wie die Heizkostenabrechnung, rechnet aber etwas anderes ab und nennt
  in derselben Zeile den Bezug des Hauses und den eigenen Anteil
- Konsolenbefehl `app:user:password`, der das Kennwort eines Kontos neu setzt. Ein
  vergessenes Kennwort hatte bisher keinen Weg zurück außer über die Datenbank. Bestehende
  Sitzungen des Kontos enden, ein gesperrtes Konto bleibt gesperrt
- Die Kosten der Liegenschaft werden als eigene Angaben erkannt und getrennt von den
  eigenen geführt. Aus ihnen entsteht kein Kostenposten: Sie sind die Zahl, an der sich die
  eigene Verteilung nachrechnen lässt

### Geändert

- Zweiten Faktor abschalten und neue Ersatzcodes erzeugen verlangt das aktuelle Kennwort
- Eine abgeschlossene Abrechnungsperiode behält die Abschläge vom Zeitpunkt des Abschlusses
- Heizprofile fragen nicht mehr nach Verhalten bei offenem Fenster und Abwesenheit; beides hatte keine Wirkung
- Die README stellt das Projekt knapp mit aktuellen Aufnahmen vor; die ausführliche Beschreibung steht unter `docs/`
- Kommentare im Quelltext durchgesehen und an den heutigen Stand angeglichen, jeder Typ trägt
  einen Kopf. Am Verhalten der Anwendung ändert das nichts.
- Der Auswerter der Heizkostenabrechnung liest auch das gedruckte Formular: Der Zeitraum
  steht dort unter seiner Überschrift statt dahinter, und der eigene Anteil heißt „Ihr
  Anteil an den Gesamtkosten"
- Ein Beleg besteht aus einer oder mehreren Dateien. Ein PDF bringt alle Seiten in einer
  Datei mit, eine abfotografierte Abrechnung eine Seite je Aufnahme; die Fundstelle nennt
  weiterhin Seite und Zeile, und das Original jeder Seite steht daneben
- Ein Auswerter bekommt Seitentext statt eines Dateipfads. Ob der Text aus einem PDF kam
  oder aus einer Erkennung, steht an der Seite und nicht in seinen Suchmustern

### Behoben

- Ein als Ja/Nein gemeldeter Heizzustand wird gespeichert
- Der Raumverlauf mittelt gleichnamige Geräte nicht mehr zu einer Linie
- Ein zweiter Klick auf denselben Kostenart-Vorschlag legt keine Doppelung an
- Das Regelwerk nennt zu jeder Schwelle die Einheit
- Der längste Menüeintrag passt in die Seitenleiste
- Auffälligkeiten und ihre Benachrichtigungen nennen den Schweregrad in eigenen Worten statt
  „nicht prüfbar“ und „widersprüchlich“ aus der Abrechnungsprüfung
- Die nächtliche Verdichtung rechnet nur Tage, die am Ort des Objekts schon zu Ende sind
- Ein Abfragetakt von null wird abgewiesen
- Die Wetterseite zählt die letzten Tage nach der Zeitzone des Objekts
- Temperaturen in Auffälligkeiten und Automationsläufen folgen der Sprache des Kontos; die
  Schnittstelle liefert sie als Zahl.
- Eine Auszeit, deren Zeitraum schon vorbei ist, schaltet nichts mehr; die Eingabe eines
  vergangenen Endes wird abgewiesen
- Die Startseite zeigt Betrachtern keinen Verweis mehr auf die gesperrte Hinweisseite
- Die Beschreibung des Demo-Bestands nennt seinen Umfang von zwei Jahren
- Die Hinweise zum CSV-Format (englisch) und zu den zulässigen Belegdateien stimmen mit dem Verhalten überein
- Die Kurzbeschreibungen der Einstellungsgruppen nennen, was die Gruppe wirklich enthält
- Scheitert beim Einspielen einer Sicherung das Zurücklegen der Belege, bleibt die Datenbank unberührt
- Hilfe und Handbuch nannten eine überholte Zahl von Betriebsprüfungen
- Datenschutzerklärung berichtigt: Ereignisziele und Schnittstelle als Wege nach außen genannt, Konten werden gesperrt und nicht gelöscht
- Bei per Texterkennung gelesenen Beträgen steht der Prüfhinweis nun auch da; ebenso die Erklärung zum Ventilband und zum Probelauf
- Fehlende Rahmen und Hilfslinien wieder sichtbar: Wochenansicht der Zeitpläne, Schnellaktionsleiste, Vorschaufenster und Belegprüfung
- Wetterverlauf: Tage mit Frost lagen außerhalb der Zeichnung
- Die Abrechnungsseite eines Raums führt Betrachter nicht mehr auf gesperrte Seiten
- Die Meldung eines fehlgeschlagenen Exports nennt keinen Pfad des Servers mehr
- Startseite: Die Warnung vor schwachen Batterien erschien nur, wenn zugleich eine Verbindung gestört oder die Abfrage überfällig war
- Englische Oberfläche: Prozentwerte und Gradtagzahlen der Auswertungen mit Dezimalpunkt
- Steuerung: „Betriebsart" zeigt eine Vorschau und lässt sich senden. Bisher blieb die Seite beim Leerzustand
- Ein Steuerbefehl an ein belegtes Gerät wird später ausgeführt, statt für immer zu warten; ein abgebrochener gilt als gescheitert
- Werte eines übernommenen Belegs lassen sich auch aus einem alten Browserfenster nicht mehr ändern
- Der vorgeschlagene Verteilerschlüssel folgt der gewählten Sprache
- Die Aufteilung auf Räume rechnet nicht mehr, solange ein Heizkostenverteiler mit Verbrauch keinem Raum zugeordnet ist
- Wetterwerte stehen auch in Zeitzonen westlich von Greenwich am richtigen Tag
- Namen mit führendem Gleichheitszeichen werden in der Excel-Ausgabe nicht mehr als Formel ausgeführt
- Die Ausgaben nennen den Raum, in dem ein Gerät damals hing, nicht den heutigen
- Der Geräteabgleich übernimmt auch den Regelbereich
- Gescheiterte Ausgaben und der entfernte Demo-Bestand lassen keine Dateien zurück
- Die saisonale und die witterungsbereinigte Hochrechnung stehen auch während der laufenden Periode zur Verfügung, gestützt auf das Wetter des Vorjahres
- Eine Aktion über mehrere Geräte kann nicht mehr als abgeschlossen gelten, bevor alle Befehle angelegt sind
- Die Neuberechnung der Heizzeiten lässt Zeiträume stehen, deren Rohdaten abgelaufen sind
- Benachrichtigungen nennen den Zeitpunkt in der Zeitzone des Objekts
- Sammelnachrichten nehmen denselben Anlass nicht mehr bei jedem Lauf erneut auf
- Ruhezeiten und die Uhrzeit der Tageszusammenfassung gelten in der Zeitzone des Objekts
- Die Betriebsübersicht zeigt Zeitpunkte in der eigenen Zeitzone, meldet hängende Steuerbefehle und richtet sich nach dem Abfragetakt je Verbindung
- Eine Auszeit, die vor der Ausführung ihrer Befehle endet, wartet auf sie, statt die Wohnung auf dem abweichenden Wert zu lassen
- Die Tabelle der Belegseiten stimmt wieder mit der Zuordnung überein
- Die Abrechnungsprüfung vergleicht den Verbrauch je Tag und liest den Verbrauchsanteil eines Verteilerschlüssels auch, wenn er an zweiter Stelle steht
- Der Raumverlauf zeigt nur die Steueraktionen dieses Raums
- Ein verworfener Umschaltpunkt löst keine falsche Kollisionsmeldung mehr aus
- Die Kostenschätzung der Simulation rechnet den Preis je Heizstunde über alle Räume der Wohnung und überschätzt eine Auswahl einzelner Räume nicht mehr
- Abgeschaltete Verbindungen gelten nicht als Störung
- Der nächtliche Wetterabruf holt ausgefallene Tage der letzten Woche nach
- Der Verlauf nach Raum und der Zeitraumfilter des Protokolls richten sich nach dem damaligen Raum und der eigenen Zeitzone
- Automationen behalten die Reihenfolge ihrer Schritte auch nach dem Entfernen eines Schritts
- Leer gelassene Pflichtfelder werden am Feld gemeldet statt mit einem Serverfehler beantwortet
- Breite und Länge eines Objekts werden auf gültige Werte geprüft
- Heizprofile sagen jetzt, dass das Verhalten bei offenem Fenster und bei Abwesenheit nur festgehalten und nicht ausgeführt wird
- Der Preis je Verbrauchseinheit rechnet nur noch mit den Verbrauchskosten, ohne Grundkosten
- Die Verbindungsseite nennt den letzten erfolgreichen Abruf in Ortszeit statt in UTC
- Eine abgeschnittene verschlossene Sicherung wird beim Öffnen erkannt
- Große Sicherungen lassen sich einspielen, ohne den Arbeitsspeicher zu sprengen; ältere Archive hinterlassen keine fremden Tabellen
- Die Liste der Sicherungen ist nach Zeit geordnet, auch über beide Umfänge hinweg
- „Alles löschen“ entfernt auch die archivierten Abrechnungen und fertigen Ausgaben
- Die Prüfung der Abrechnungen sieht jede Einheit an, nicht nur die mit der jüngsten Periode
- Meldungen und Verlauf der Auffälligkeiten rechnen in der Zeitzone des Objekts
- Drei Einstellungen ohne Wirkung zu den Selbstprüfungen entfallen
- Scheitert das Öffnen einer verschlossenen Sicherung, bleibt keine unverschlossene Teilkopie liegen
- Anlegen, Sperren, Rollenwechsel und Abschalten des zweiten Faktors über die Konsole stehen im Protokoll
- Befehle weisen unmögliche Tage wie den 31. Februar ab, statt still einen anderen Tag zu rechnen
- Alle Rückfragen der Befehle folgen der eingestellten Sprache
- FRITZ!-Regler bieten keine Komfort- und Absenktemperatur, Betriebsart oder Ventilstellung mehr an; diese Befehle scheiterten bisher an jedem Gerät
- Eine ungültige Mailadresse oder eine unlesbare Wetterantwort wird als Fehler des Wegs gemeldet, statt den Lauf abzubrechen
- Adressen ausgehender Aufrufe mit Sitzungskennung oder Koordinaten gelangen nicht mehr ins Protokoll
- Meldungen zu Sicherung, Ausgabe, Versand und Beispieldaten erreichen in Produktion die Protokolldatei
- Die Liegenschaftssummen einer abgeschlossenen Periode lassen sich nicht mehr ändern
- Eine veränderte Adresse führt bei Geräteliste und Druckansicht nicht mehr in einen Serverfehler
- Eine Abrechnungsperiode mit Ablesungen oder Liegenschaftssummen lässt sich nicht mehr entfernen; bisher verschwanden diese mit
- Gerätegruppen, Heizprofile und Benachrichtigungswege, die noch ein Zeitplan oder eine Automation verwendet, bleiben erhalten
- Eine Verbindung mit Geräten zu entfernen meldet den Grund statt eines Serverfehlers
- Die Meldung beim abgelehnten Entfernen nennt Geräte, Perioden und alles Weitere in Worten
- Die Prüfmaske einer Abrechnung zeigt das Original auch hinter dem mitgelieferten Webserver
- Die Anlässe in der Steuerungshistorie stehen in der Sprache des Kontos
- Eine bestehende Docker-Installation startet nach der Aktualisierung: Der Zwischenspeicher der vorigen Fassung wird beim Start entfernt, und sein Neuaufbau gelingt auch mit gefüllter Datenbank
- Die Heizdauer eines Raums zählt gleichzeitiges Heizen mehrerer Geräte einmal; bisher waren Tage mit mehr als 24 Stunden möglich
- Wo die Oberfläche etwas als auffällig oder als Hinweis kennzeichnet, steht der Grund dabei: Startseite, Betrieb, Abrechnungsprüfung und Messvergleich
- Der Arbeiter beendet beim Stoppen die laufende Nachricht
- Ein kurzer Ausfall beim Abruf der Skripte lässt den Docker-Bau nicht mehr scheitern
- Auf der Übersicht sind die Raumnamen im farbigen Kachelkopf wieder lesbar
- Im Docker-Abbild fehlte die PHP-Erweiterung BCMath: Kosten ließen sich dort nicht rechnen, und der Demo-Bestand ließ sich nicht anlegen
- Heizdauer bei Thermostaten, die nur Ist und Soll melden: Die Zeit unter dem Sollwert zählt, statt dass jede Abfrage ein Steigen belegen muss; bei Stufen von einem halben Grad entstand vorher kein Intervall
- Der Hinweis auf Heizen in der Nacht zählt die Nacht des Objekts statt der Serverzeit und die doppelte Stunde der Herbstumstellung
- Der Probelauf einer Automation lässt die doppelte Stunde der Herbstumstellung nicht mehr aus
- Fehlt dem Konto auf der FRITZ!Box ein Recht, nennt die Meldung es, auch wenn die Box es als Status 400 meldet
- Eine abgelaufene Sitzung beim Urlaubszeitraum führt zu einer neuen Anmeldung statt zu einem Fehler
- Eine Auszeit meldet Steckdosen und Wandthermostate im gewählten Raum nicht mehr als ausgelassen
- Die Luftfeuchte des Smart Control 440 wird erkannt, die Smart Energy 200 führt sie nicht mehr
- Das Diagramm im Verbrauchsvergleich nennt seinen Maßstab und die Perioden
- Das Änderungsprotokoll nennt jeden Gegenstand beim Namen, in der Liste und im Filter
- Keine Seite läuft mehr seitlich aus dem Bild; breite Tabellen scrollen in ihrem eigenen Rahmen
- Diagramme haben eine feste Höhe, und ihre Punkte bleiben auf breiten Bildschirmen rund
- Ein Teilfehler beim Nachrichtenversand erscheint als Warnung und nicht als Erfolg
- Kosten und Abschläge stehen im Verlauf auf derselben Skala
- Räume ohne Sollwert stehen beim Sortieren nach der Abweichung hinten
- `app:weather:fetch` weist ein unlesbares Datum ab, statt still den Vortag zu holen
- Ein nie verdichteter Altbestand gilt in der Datenübersicht als überfällig
- Passkeys mit langer Kennung lassen sich speichern
- Sehr tief verschachtelte Protokollangaben werden entfernt, statt ungeprüft durchzugehen
- Zeitauslöser, Wochentage und Uhrzeit-Bedingungen von Automationen gelten in der Zeitzone des
  Objekts. Bisher galten sie in UTC: Ein Plan für 6 Uhr schaltete im Sommer um 8 Uhr
- Bei vielen nicht erreichbaren Zielen hält die Sperre des Versandlaufs bis zum Ende, statt mitten
  im Lauf zu verfallen und Webhooks oder Nachrichten doppelt zu senden
- Eine Automation führt beim Eintreten ihres Auslösers einmal aus und erst wieder, wenn er
  zwischendurch nicht mehr zutraf. Ein dauerhaft kalter Raum schaltet sie nicht mehr nach wenigen
  Minuten ab, und ein Zeitpunkt schaltet nicht mehr bis zu fünfmal
- Die Balken der Kostenaufteilung und die Hochrechnung tragen wieder ihre Gestaltung
- Der Hinweis zum Erscheinungsbild im Profil nennt das richtige Verhalten
- README und Handbuch beschreiben das Erscheinungsbild richtig: Ohne eigene Wahl bleibt die
  Oberfläche hell.
- Die Doku nennt die Tagesgrenze richtig: In UTC gerechnet schnitte ein Tageswert im Sommer
  um zwei Uhr nachts ab.
- Ein abgeschalteter Heizkörperregler wurde als Solltemperatur von 126,5 Grad geführt. Die
  Anlage meldet „Aus" und „Dauerhaft an" als Sonderwerte; sie wurden halbiert wie eine
  Temperatur. Die Zahl sah aus wie eine Messung und wanderte durch jede Auswertung: vom
  Maßstab des Verlaufs über Sollwert und Abweichung bis in die Ableitung der Heizintervalle.
  Ein Zustand ist jetzt eine Betriebsart, und wo die Anlage keinen Sollwert nennt, entsteht
  keiner
- Im mitgelieferten Docker-Stapel lief die nächtliche Wartung überhaupt nicht: Der Arbeiter
  verbrauchte den Takt der Abfrage, aber nicht den der Nacht. Wetterabruf, Verdichtung,
  Löschlauf, Prognosetagebuch und die vollständige Prüfung auf Auffälligkeiten fielen damit
  aus, ohne Fehlermeldung, denn ein Zeitplan ohne Verbraucher meldet sich nicht. Eine
  Prüfung hält die Zeitpläne jetzt gegen die Startaufstellung des Stapels
- `app:secrets:rekey` schlüsselte nur den zweiten Faktor der Konten um. Die Kennwörter der
  Verbindungen und die Geheimnisse der Versandwege und Ereignisziele blieben beim alten
  Schlüssel und waren nach einem Wechsel von `APP_SECRET` unlesbar. Der Befehl nimmt jetzt
  alles mit und nennt, was er nicht lesen kann, einzeln mit Namen
- Der mitgelieferte Docker-Stapel reichte die Grenzen der Abrechnungsdokumente und das
  Zeitlimit der Anlagen nicht an die Anwendung durch. Ein geänderter Wert in `.env.docker`
  blieb wirkungslos; es galt die Vorgabe des Abbilds. Eine Prüfung hält jetzt jede
  Umgebungsvariable, die die Anwendung liest, gegen den Stapel
- Die Vorschau einer Wiederherstellung zeigte bei einer Sicherung ohne Messwerte den heutigen
  Bestand der Messreihe als „danach". Das Einspielen leert sie aber. Die Beschreibung einer
  Sicherung zählt jetzt, was in ihr steckt, und die Vorschau nennt jede Tabelle, die Zeilen
  verliert, als Warnung
- Ein Sollwert außerhalb des Bereichs der Anlage wurde als Temperatur geführt. Was weder
  zwischen 8 und 28 Grad liegt noch ein bekannter Zustand ist, ergibt jetzt keinen Wert
- Am Tag der Umstellung auf Winterzeit schrumpfte ein Heizintervall am späten Abend auf der
  Zeitleiste auf einen Strich. Die Balken werden auf die wirkliche Länge des Tages umgerechnet
- Eine gedrosselte Gegenstelle (HTTP 429) galt als endgültig abgelehnt, und der Versandweg
  wurde aufgegeben. Sie wird jetzt wie eine vorübergehende Störung wiederholt
- Zwei gleichzeitige Läufe hätten dieselben Benachrichtigungen und Webhook-Zustellungen
  doppelt verschickt. Eine Sperre lässt je Schlange nur einen Lauf zu
- Eine gescheiterte Sicherung oder Wiederherstellung über die Oberfläche hinterließ keine
  Protokollzeile

### Sicherheit

- Die Versuche am zweiten Faktor sind je Konto begrenzt; eine neue Eingabe des Kennworts setzt den Zähler nicht mehr zurück
- Ein nicht lesbares Geheimnis des Einmalkennworts wird beim nächsten Speichern nicht mehr gelöscht
- Fehlgeschlagene Anmeldungen und Fehler der Schnittstelle stehen im Produktivbetrieb wieder im Protokoll
- Die letzte Anmeldung wird erst nach dem zweiten Faktor vermerkt
- Pakete der Anmeldung mit Passkey und Einmalkennwort aktualisiert, schließt die Sicherheitshinweise vom 04. und 05.12.2026, darunter eine umgehbare Prüfung der Zertifikatskette
- Ein gesperrtes Konto wird beim nächsten Aufruf abgemeldet. Bisher galt die Sperre erst für die nächste Anmeldung, eine laufende Sitzung blieb nutzbar
- Symfony auf 8.2 und alle Pakete auf den neuesten Stand. Schließt die Sicherheitshinweise vom November 2026, darunter in der Anmeldung mit Passkey die Übernahme fremder Konten und die umgehbare Benutzerprüfung sowie Lücken in Symfony, Twig und der Bibliothek für Einmalkennwörter
- Symfony auf 8.1.11, schließt die Sicherheitshinweise vom 04.11.2026, darunter die Vertrauensprüfung für Reverse-Proxies und die Weitergabe von Zugangsdaten im HTTP-Client
- OpenSpout auf die aktuelle Hauptfassung gehoben, damit die Tabellenausgabe in der Pflege bleibt
- Pakete aktualisiert, schließt CVE-2026-108082 (`symfony/http-foundation`), CVE-2026-109413 (`symfony/yaml`) und CVE-2026-45070 (`symfony/mime`).
- Die versionierte `.env.dev` trug ein erzeugtes `APP_SECRET`. Sie trägt jetzt einen
  Platzhalter; ein eigener Wert gehört in `.env.dev.local`. Eine Prüfung weist ein erzeugtes
  Geheimnis in jeder versionierten Umgebungsdatei ab
- Ein CSV-Export führte Raum- und Gerätenamen, die mit `=`, `+`, `-` oder `@` beginnen, beim
  Öffnen in einer Tabellenkalkulation als Formel aus. Solche Zellen stehen jetzt als Text da
- Webhooks und Benachrichtigungen folgen keiner Weiterleitung mehr; sie trüge Schlüssel und
  Inhalt an eine Adresse, die niemand eingetragen hat
- Bei einem Verbindungsfehler zur FRITZ!Box konnte die Sitzungskennung über die Meldung des
  HTTP-Clients ins Protokoll gelangen
- Die Schnittstelle nimmt Zeitpunkte nur noch streng nach ISO 8601 an; relative Angaben wie
  „now" oder „+10 years" ergaben zuvor undokumentierte Zeiträume
- Die Schlüsseldatei für verschlossene Sicherungen entsteht gleich mit engen Rechten statt
  für einen Augenblick lesbar
- Der mitgelieferte Docker-Stapel setzt Content-Security-Policy, `nosniff` und
  Referrer-Policy auch ohne vorgelagerten Reverse Proxy

## 0.1.0 – 2026-09-12

**Erste Fassung, ausdrücklich eine Vorabfassung.** Sie ist vollständig benutzbar, und das
Datenmodell kann sich noch ändern: Eine Wanderung auf eine spätere Fassung wird mitgeliefert,
ein Rückweg nicht. Wer sie im Ernstfall einsetzt, sichert vorher: `app:backup` legt Daten,
Einstellungen und Abrechnungen zusammen ab.

### Hinzugefügt

- Anleitung zum Mitwirken, Verhaltenskodex und ein vertraulicher Weg, eine Sicherheitslücke
  zu melden — mit dem, was das Projekt dabei zusagt: Fristen für Eingang und Einschätzung,
  und was in den Bereich fällt und was nicht
- Vorlagen für Fehlerbericht, Funktionswunsch und Pull Request. Sie fragen nach dem, wonach
  sonst zurückgefragt werden müsste, und daran, keine echten Daten mitzuschicken
- Ein Prüflauf bei jedem Push und jedem Pull Request: Stilprüfung, statische Analyse und
  Testreihe gegen dieselben Fassungen, die der mitgelieferte Stapel bringt. Dazu ein
  wöchentlicher Blick auf bekannte Sicherheitslücken in den Abhängigkeiten und ein Bau des
  Docker-Abbilds, damit ein Fehler darin auffällt, bevor jemand es benutzt
- Vorlagen für den Betrieb unter `deploy/`: eine nginx-Seite mit Weiterleitung auf HTTPS,
  Sicherheitskopfzeilen und passender Obergrenze für hochgeladene Dateien, dazu ein
  Aufspielskript, das sichert, baut, startet und danach Schema und Zustand prüft

### Geändert

- Die Übersicht der Einstellungen ist nach Abschnitten geordnet (dieselben Bereiche wie in
  der Navigation). Siebzehn Kacheln nebeneinander waren eine Wand
- Der Anbieter der FRITZ!-Anbindung heißt in der Auswahl „AVM (FRITZ!Box)". FRITZ! ist die
  Produktlinie, AVM das Unternehmen, und in der Auswahl steht, wer die Anlage baut
- Die Einstellungen sind nach Gruppen aufgeteilt: eine Übersicht aus Kacheln, je Gruppe eine
  eigene Seite. Gespeichert wird nur die Gruppe, die gerade offen ist; das Zurückstellen auf
  den Vorgabewert steht neben der Einstellung, die es betrifft
- Das Endpunktverzeichnis der Schnittstelle steht auf einer eigenen Seite neben der
  Verwaltung der Token
- Eine Abrechnungsperiode ist auf vier Seiten verteilt: Zeitraum und Saldo, erfasste Kosten,
  Verbrauch laut Abrechnung und, bei laufender Periode, die Hochrechnung
- Der Raum steht auf drei Seiten: Zustand, Verlauf mit Kennzahlen und Abrechnung. Die
  Zeitraumwahl gilt nur noch für den Verlauf
- Die Struktur zeigt die Einheiten als Kacheln; die Räume stehen bei ihrer Einheit, die
  Gebäude auf einer eigenen Seite
- Die Prüfmaske eines Abrechnungsdokuments zeigt eine Seite des Originals je Seite. Vorher
  standen alle Seiten untereinander, jede mit einem eingebetteten Rahmen, der das ganze
  Dokument lud
- Eine Auszeit trennt ihre Angaben von den betroffenen Geräten und der Vorschau
- Der Verbrauch je Raum steht einmal: unter „Verbrauch laut Abrechnung" statt zusätzlich
  über der Ablesungsliste
- Neuer Baustein für die Navigation zwischen den Seiten eines Bereichs, als Verweise und
  ohne JavaScript
- Die Warteschlange des Versands blättert, statt hundert Zeilen auf einmal zu zeigen; ein
  gewählter Zustand bleibt beim Blättern erhalten

- Hilfe, zweiter Faktor und Auffälligkeiten legen ihre Abschnitte auf Reiter, ohne
  JavaScript, mit einer Sprungmarke je Blatt, die sich weitergeben lässt

- Die Oberfläche spricht Englisch. Die Sprache wird im Profil gewählt und wirkt ohne neue
  Anmeldung; wer noch kein Konto hat, bekommt den Vorschlag seines Browsers
- Benachrichtigungen entstehen in der Sprache ihres Empfängers; sie steht am Versandweg
- Ein Glossar Deutsch–Englisch unter `docs/glossar.md` und eine englische README
- Auch die Konsole gibt in der Sprache der Installation aus; was eine Maschine liest
  (`app:health --json` und die Rückgabewerte), bleibt unberührt

### Behoben

- Im Raumverlauf war von sechs Linien der Legende nur eine zu sehen. Eine Reihe, die
  seltener meldet als die Zeichnung erwartet (eine Steckdose stündlich, ein Sollwert nur
  bei Änderung), zerfiel in lauter Stücke mit einem einzigen Punkt, und ein Stück aus
  einem Punkt zeichnet nichts. Wann eine Linie unterbrochen wird, richtet sich jetzt nach
  dem Takt der Reihe selbst; ein Wert, der bis zur nächsten Meldung gilt, wird als Treppe
  gezeichnet, und ein einzelner Messpunkt als Punkt
- Über einen Monat hinterlegte der Raumverlauf jeden geheizten Tag über die volle Höhe.
  Fünfzehn Wintertage nebeneinander waren ein durchgehender Block, der die Linien darunter
  verdeckte. Bei Tageswerten steht jetzt der Anteil des Tages in der Höhe des Bandes
- Die Balken eines Diagramms standen sechshundert Bildpunkte hoch, und ihre Beschriftungen
  drängten sich links zusammen, während die Balken über die ganze Breite verteilt waren.
  Dazu fehlte ein Balken ganz, wo null gezählt wurde: Ein Bericht ohne Befunde zeigte
  einen einzigen Balken rechts über fünf Beschriftungen links. Jede Beschriftung steht
  jetzt unter ihrem Balken, eine gezählte Null als Grundstrich, und ein Balken trägt die
  Farbe, die dieselbe Angabe in der Tabelle darunter trägt
- Der Demo-Bestand ließ sich ansehen, aber nicht bedienen: Die Abfrage meldete „0 Werte von
  6 Geräten", und die Vorschau der Steuerung wies jedes Gerät mit „antwortet gerade nicht"
  ab. Die Geräte des Bestands und die der mitgelieferten Attrappe waren zwei verschiedene
  Listen. Jede Anlage des Bestands hat jetzt ihre eigene Adresse, unter der die Attrappe
  genau ihre Geräte meldet
- Ein Mittelwert nannte drei Nachkommastellen neben Werten mit einer: „260,033" in einer
  Spalte neben „420" und „190". Er wird jetzt auf die Genauigkeit seiner Eingangswerte
  gerundet
- Ein Ankreuzfeld stand allein und mittig in einer bildschirmbreiten Zeile, seine
  Beschriftung eine Zeile darunter; welches Kästchen zu welchem Raum gehörte, war nicht zu
  sehen. Betroffen waren Steuerung, Geräteerkennung, Einstellungen und Heizprofile
- Das Feld „Bis" der Zeitraumwahl zeigte den Tag nach dem gewählten. Wer zweimal auf
  „Anzeigen" drückte, verlängerte den Zeitraum jedes Mal um einen Tag, auf der Übersicht,
  in der Auswertung und im Raumverlauf
- Der Raumverlauf nahm einen frei gewählten Zeitraum aus der Adresse an, bot ihn aber
  nicht zur Wahl an: In der Auswahl stand die erste Stufe, während darunter ein ganz
  anderer Zeitraum gezeichnet war. Die beiden Datumsfelder stehen jetzt auch dort
- Unter dem Abrechnungsteil der Startseite stand „Noch keine Abrechnungsperiode angelegt",
  sobald der heutige Tag in keine Periode fiel, auch bei drei abgeschlossenen Jahren.
  Keine erfasst und gerade keine laufende sind jetzt zwei verschiedene Auskünfte
- Der Demo-Bestand sah aus, als sei nie eine Abfrage geglückt: Über zwei Jahren Messwerten
  stand die Warnung „noch keine Abfrage geglückt", und jede Raumkachel meldete „kein Wert",
  weil der Takt der Reihe nicht bei den Verbindungen stand
- Das Wetter des Demo-Bestands trug keine Heizgradtage. In einem Januar mit 1,5 Grad
  Außentemperatur stand 0,0 Kd, und alles Wetterbereinigte rechnete gegen diese Null
- Die Vorschau der Steuerung wies im Demo-Bestand jedes Gerät ab, weil seine Regler keinen
  Regelbereich nannten
- Der Steuerungsverlauf des Demo-Bestands zeigte „nichts gesetzt" neben einem Befehl, der
  als ausgeführt gilt; eine Rücknahme hätte den falschen Wert wiederhergestellt
- Im Docker-Abbild fehlten die Sprachdaten: Datums- und Zahlenformate erschienen in
  englischer Form („Sep 6, 2026" statt „06.09.2026", „1,234.5" statt „1.234,5"), ohne dass
  etwas ausfiel. Die Betriebsseite meldet jetzt zusätzlich, wenn sie fehlen
- Nach einer geglückten Prüfung stand neben der Verbindung weiter „Gestört", während die
  Meldung darunter von Erfolg berichtete. Die Marke zieht jetzt mit
- Eine abgewiesene Eingabe war als Fehler kaum zu erkennen: Die Meldung stand farblos über
  dem Feld und las sich wie ein Hinweis. Sie steht jetzt unter dem Feld, in der Fehlerfarbe,
  mit Zeichen, und das Feld selbst ist als fehlerhaft ausgezeichnet
- Ein Feld mit Musterprüfung trägt das Muster jetzt auch im Browser. Die Eingabe wird
  angehalten, bevor die Seite neu lädt; das Muster kommt aus derselben Prüfung, die auf dem
  Server gilt
- Keine Schaltfläche, die an JavaScript hängt, tat noch etwas, sobald eine Sicherheitsregel
  `data:` für Skripte verbot. Der AssetMapper legte die aus dem Skript eingeführte
  Stilvorlage als `data:`-Modul in die Importkarte und ließ damit die ganze Einfuhrkette
  scheitern; die Stilvorlage steht jetzt als eigenes Element in der Seite
- Nach jedem Aufspielen war jeder Angemeldete abgemeldet. Die Sitzungen lagen im
  Zwischenspeicher, den der Startschritt räumt
- Die Kacheln auf der Übersicht der Einstellungen, in der Struktur und im Datenbestand
  zeigten statt ihres Zeichens dessen Quelltext. Ein fertiges SVG, das als Zeichenkette in
  eine eingebundene Vorlage gereicht wird, maskiert Twig; die Kachel nimmt jetzt den Namen
  des Zeichens
- Zeiträume, die über die Zeitumstellung reichen, wurden einen Tag zu lang gezählt. Das
  verschob den Maßstab der Abdeckung in der Auswertung und den Faktor der Heizgradtage in
  der Simulation
- Der Docker-Stapel behielt nur das Protokoll über einen Neubau der Abbilder hinweg.
  Abrechnungsdokumente, Ausleitungen und Sicherungen lagen im Abbild und waren danach fort;
  sie liegen jetzt auf einem eigenen Datenträger
- Ein Abrechnungsdokument über zwei Megabyte kam im Docker-Betrieb nie an: PHP wies es vor
  der Anwendung ab, ohne dass die Grenze der Anwendung je erreicht wurde
- `SYMFONY_TRUSTED_PROXIES`, `SYMFONY_TRUSTED_HOSTS` und `BACKUP_PUBLIC_KEY` wirkten im
  Docker-Betrieb nicht: Der Stapel reichte sie nicht durch. Hinter einem Reverse Proxy
  hielt die Anwendung deshalb jede Anfrage für unverschlüsselt
- Die Zustandsprüfung des Webservers im Stapel fragte unter `127.0.0.1` an und wurde von
  der Anwendung abgewiesen, sobald `SYMFONY_TRUSTED_HOSTS` gesetzt war. Sie führt jetzt den
  Namen aus `DEFAULT_URI`
- `.env.example` nannte für den Betrieb hinter einem Proxy `127.0.0.1`. Im Container sieht
  die Anwendung nicht den Proxy, sondern das Tor des Docker-Netzes; richtig ist
  `private_ranges`. Mit dem alten Wert blieb alles scheinbar heil: Die Seiten kamen, aber
  jede Weiterleitung zeigte auf `http://`
- Im Docker-Stapel fehlten `pg_dump` und `psql`. `app:backup` brach damit ab, und eine
  Wiederherstellung wäre gar nicht erst möglich gewesen. Beides fällt sonst erst auf, wenn
  eine Sicherung gebraucht wird

## 0.1.0 – 2026-09-05

Die erste veröffentlichte Fassung. Sie misst, wertet aus, steuert und stellt der eigenen
Messung die Heizkostenabrechnung gegenüber.

**Vorabfassung.** Das Datenmodell kann sich bis zur Fassung 1.0 noch ändern; eine Migration
von 0.1 auf eine spätere Fassung wird mitgeliefert, aber nicht garantiert. Wer die Anwendung
jetzt einsetzt, sollte Sicherungen anlegen — und wird ohnehin dazu aufgefordert.

### Hinzugefügt

- Grundgerüst der Anwendung auf Symfony 8.1 und PHP 8.5 mit PostgreSQL 17
- Gesundheitsendpunkt `/health`, der ohne Anmeldung erreichbar ist und ausschließlich den
  Zustand meldet: keine Fassung, keinen Pfad, keinen Konfigurationswert
- Deutsche Fehlerseiten für 403, 404 und 500, sämtliche Texte über Übersetzungsschlüssel
- Auslieferung als Docker-Stapel: Anwendung, Datenbank, Webserver und ein Arbeiter für die
  Warteschlange
- `.env.example` als Vorlage für die Konfiguration
- Gestaltungslinie mit gleichwertiger heller und dunkler Belegung, umschaltbar ohne
  JavaScript und ohne Entscheidung dem Betriebssystem folgend
- Grundlayout aus Seitenleiste, Seitenkopf und Arbeitsfläche, dazu die Bausteine Kachel,
  Suche mit Filtern und Leerzustand
- Startseite, die sagt, dass noch keine Räume erfasst sind, statt eine leere Fläche zu zeigen
- Sprunglink, gezeichneter Fokus und angekündigte Rückmeldungen
- Schriften Roboto Flex und Roboto Mono als mitgelieferte Dateien
- Zwei Prüfschritte, die fehlschlagen, sobald eine Vorlage einen festen Farbwert oder einen
  Anzeigetext ohne Übersetzung enthält
- Anmeldung mit Kennwort, Abmeldung, Kennwortwechsel und Profil mit Sprache und Zeitzone
- Zwei Rollen, durchgesetzt an jedem Endpunkt statt über die Menüführung
- Konsolenbefehle für das erste Konto, für Rollenwechsel und für das Sperren eines Kontos
- Begrenzung der Anmeldeversuche, getrennt nach Konto und Absenderadresse
- Zweiter Faktor über einen Zeitcode aus einer Authenticator-App, je Konto einschaltbar.
  Der QR-Code zur Einrichtung entsteht in der Anwendung selbst; das gemeinsame Geheimnis
  verlässt den Rechner nicht.
- Acht Ersatzcodes für den Fall eines fehlenden Telefons, einmal angezeigt, danach nur
  noch gehasht abgelegt, jeder genau einmal verwendbar
- Code per E-Mail als abschaltbare Rückfallebene, verschickt über die Warteschlange statt
  im Anfrage-Ablauf
- Anmeldung per Passkey ohne Kennwort. Mehrere Passkeys je Konto, jeder mit Namen,
  Zeitpunkt der Anlage und letzter Verwendung, einzeln entfernbar.
- Schutz davor, den letzten Anmeldeweg eines Kontos zu entfernen
- Verschlüsselte Ablage der Geheimnisse des zweiten Faktors; der Schlüssel wird aus
  `APP_SECRET` abgeleitet
- Konsolenbefehl `app:user:2fa:disable`, der ein ausgesperrtes Konto wieder zugänglich
  macht, ohne das Kennwort anzutasten
- Handbuch unter `docs/handbuch.md`
- Einstellungen mit getippten Zugriffen und Vorgabewerten aus der Konfiguration. Eine
  frische Installation ist damit sofort lauffähig; erst eine Änderung erzeugt eine Zeile in
  der Datenbank.
- Änderungsprotokoll: wer wann was von welchem auf welchen Wert geändert hat. Es entsteht
  über einen Doctrine-Listener in derselben Transaktion wie die Änderung selbst, ist über
  die Oberfläche filterbar und weder änderbar noch löschbar.
- Herkunftsangabe an jedem Wert: gemessen, abgeleitet, importiert, hochgerechnet oder
  eingetragen, mit Zeitpunkt, Originalwert und Korrekturstatus. Eine Korrektur überschreibt
  den ursprünglichen Wert nicht.
- Konsolenbefehl `app:secrets:rekey`, der abgelegte Geheimnisse auf ein neues `APP_SECRET`
  umschlüsselt
- Filter, der bekannte Geheimnisfelder aus jedem Protokolleintrag entfernt
- Objekte, Gebäude, Einheiten und Räume mit Verwaltung. Das Gebäude ist überspringbar;
  Objekt, Einheit und Raum genügen.
- Räume mit Farbe aus der Gestaltungslinie, Zeichen aus festem Satz und selbst gewählter
  Reihenfolge, die sich durch Ziehen ändern lässt und sofort gespeichert wird
- Deaktivieren statt Löschen: Was Daten trägt, lässt sich nicht entfernen. Die Meldung
  nennt Art und Anzahl und bietet das Abschalten an
- Umschalter zwischen mehreren Objekten, der bei genau einem Objekt nicht erscheint
- Vier Schnittstellen zur Außenwelt (Smart Home, Wetter, Abrechnungsdokumente,
  Benachrichtigungen) mit ihren Wertobjekten und einer gemeinsamen Ausnahmehierarchie, die
  wiederholbare von endgültigen Fehlern unterscheidet
- `Capability` als Verzeichnis dessen, was ein Gerät kann. Unbekannte Fähigkeiten werden
  mitgeführt statt verworfen.
- Zu jedem Port eine Attrappe für Entwicklung und Prüfung, mit plausiblen Verläufen statt
  Zufallszahlen — im Betrieb nicht angemeldet
- Prüfung, die fehlschlägt, sobald ein Herstellerbegriff die Anbindung verlässt
- Verbindungen zu den Anlagen eines Objekts: anlegen, ändern, abschalten und einzeln
  prüfen. Mehrere je Objekt sind der Normalfall.
- Anbindung an die FRITZ!Box über deren Hausautomations-Schnittstelle, mit beiden
  Anmeldeverfahren. Welches gilt, ergibt sich aus der Antwort der Box und nicht aus einer
  Einstellung.
- Verbindungstest mit vier unterscheidbaren Antworten: verbunden, Anmeldung abgelehnt,
  nicht erreichbar, Zeitüberschreitung. Bei Erfolg dazu die Fassung der Firmware und die
  Zahl der gefundenen Geräte.
- Begrenzte Wiederholung mit wachsendem Abstand, ausschließlich bei Fehlern, die einen
  zweiten Versuch lohnen. Ein abgelehntes Kennwort wird nicht wiederholt.
- Verbindungen, die mehrfach hintereinander scheitern, werden nicht weiter abgefragt, bis
  jemand sie freigibt
- Zeitlimit je Aufruf an eine Anlage als Umgebungsvariable, dazu Wiederholungen, Wartezeit
  und Fehlergrenze als Einstellungen
- Geräteerkennung, die Kandidaten zeigt und von sich aus nichts anlegt. Übernommen wird,
  was ausgewählt ist — mit dem Raum in derselben Maske.
- Übernommene Geräte mit Typ, Hersteller, Modell, Fassung, Zustand und Batteriestand, dazu
  ihre Fähigkeiten je Gerät
- Abgleich als Befehl und als Schaltfläche: Er meldet neue, verschwundene und umbenannte
  Geräte und übernimmt geänderte Fähigkeiten. Gelöscht wird nie.
- Geräteliste mit Suche und Filter nach Typ, Zustand, Verbindung und Raum, dazu die
  Auswahl „ohne Raum"
- Gerätedetail mit allen Stammdaten, Fähigkeiten, letztem Kontakt und Batteriestand
- Momentaufnahme je Gerät und je Raum, auf Abruf und ohne Speicherung. Angezeigt wird
  ausschließlich, was das Gerät meldet; an jedem Wert steht der Zeitpunkt der Abfrage.
- Raumansicht mit mittlerer gemessener Temperatur und einzeln aufgeführten Sollwerten;
  Sollwerte werden nicht gemittelt
- Messwertmodell mit acht Metriken, schmal geschnitten und über Gerät, Metrik und Zeitpunkt
  eindeutig. Ein Messwert wird nie verändert und nie überschrieben.
- Selbsttätige Abfrage im eingestellten Takt: ein Zeitplan, ein Auftrag je fälliger
  Verbindung, eine Sperre je Verbindung und ein Schreibvorgang je Durchlauf
- Raumzuordnung mit Zeiträumen: Ein Gerätewechsel des Raums ändert die Zuordnung bereits
  aufgezeichneter Werte nicht
- Wählbares Abfrageintervall zwischen einer Minute und einer Stunde, global und je
  Verbindung; die Auswahl nennt die Datenmenge je Jahr
- Konsolenbefehl `app:poll` für die Abfrage von Hand, mit Ausgabe je Verbindung
- Nächtliche Verdichtung zu Tages- und Monatskennzahlen je Gerät und je Raum: Mittel,
  Minimum, Maximum und Median der Temperatur, Mittel des Sollwerts, Zeit über und unter
  Soll, mittlere Ventilöffnung — und die Zahl der zugrundeliegenden Messpunkte
- Jeder Kennzahlensatz trägt die Fassung des Verfahrens, damit alt gerechnete Sätze
  erkennbar bleiben
- Konsolenbefehl `app:aggregate` mit `--from` und `--to` für die Nachberechnung; ein
  zweiter Lauf für denselben Tag ergibt dasselbe Ergebnis und keine Dublette
- Aufbewahrungsfrist je Objekt: ein, zwei, fünf, zehn Jahre oder unbegrenzt; ohne Angabe
  gilt die Einstellung der Anwendung
- Konsolenbefehl `app:measurements:prune` mit Probelauf. Er löscht in Stapeln, schreibt
  jeden Lauf ins Protokoll und weigert sich, solange für den Zeitraum die Verdichtung fehlt
- Bestandsseite mit Anzahl, Zeitraum, belegtem Platz, letzter Verdichtung und nächstem
  Löschlauf, mit Warnung, sobald die Verdichtung über einen Tag zurückliegt
- Startseite mit einer Kachel je Raum: gemessene Temperatur, Sollwert je Gerät,
  Heizzustand aus der Ventilstellung, Messzeitpunkt und Herkunft. Ein Wert, der älter ist
  als zwei Abfragetakte, wird als solcher benannt statt gezeigt.
- Zustand der Anlage über den Kacheln: Räume, aktive Geräte, letzte erfolgreiche Abfrage,
  gestörte Verbindungen, stehengebliebene Abfrage und Batteriewarnungen
- Einstellbare Warnschwelle für den Batteriestand
- Bereich für das Abrechnungsjahr, vorerst als Leerzustand mit Erklärung — ohne erfundene
  Zahl
- Aktualisieren der Kacheln ohne Neuladen, auf Abruf statt im Dauertakt
- Heizintervalle, aus den Messpunkten abgeleitet: gestuft nach gemeldetem Heizzustand,
  Ventilstellung oder dem Vergleich von Ist und Soll. Jedes Intervall trägt die Stufe, auf
  die sich die Erkennung gestützt hat, und die Fassung des Verfahrens.
- Kurze Ausschläge unter der Mindestdauer erzeugen kein Intervall; eine Datenlücke über der
  eingestellten Grenze beendet es mit einem Vermerk
- Fortschreibung nach jeder Abfrage sowie `app:intervals:rebuild` für die vollständige,
  verlustfrei wiederholbare Neuberechnung
- Seite „Heizzeiten" mit Zeitleiste je Raum, Liste der Intervalle und Tagessumme
- Einstellbare Schwelle, Hysterese, Mindestdauer und Lückengrenze der Erkennung
- Zeitraumauswahl für alle Auswertungen: Heute, Gestern, 24 Stunden, 7 und 30 Tage,
  aktueller und letzter Monat, aktuelles Jahr, freie Wahl. Zu jedem Zeitraum gehört ein
  fachlich passender Vorzeitraum.
- Kennzahlen je Raum über einen Zeitraum (Mittel, Minimum, Maximum, Median, Sollwert,
  Abweichung, Zeit über und unter Soll, Heizdauer), wahlweise aus den verdichteten
  Tageskennzahlen oder aus den Rohdaten; die Grundlage steht am Ergebnis
- Jede Zahl trägt ihre Abdeckung; ein Vergleich mit ungleich belegten Zeiträumen wird als
  solcher gekennzeichnet
- Seite „Auswertung" mit sortierbarer Tabelle und Balkenvergleich der Räume; die Auswahl
  steht in der Adresszeile
- Raumdetailseite mit Zustand, Geräten, Verlauf, Kennzahlen und Heizintervallen
- Verlaufsdarstellung aus gemessener Temperatur, Sollwert und Heizintervallen in einer
  Zeichnung, auf dem Server erzeugt, ohne Diagrammbibliothek und ohne Skript im Browser.
  Datenlücken erscheinen als Lücke; mehrere Geräte ergeben unterscheidbare Linien; unter
  der Zeichnung stehen dieselben Werte als Tabelle.
- Vorbereitete Bereiche für Abrechnung, Vorjahresvergleich und Wetter mit erklärendem
  Leerzustand
- Steuerungsdienst als einziger Weg, ein Gerät zu verstellen: Fähigkeit prüfen,
  Wertebereich prüfen, Befehl anlegen, asynchron ausführen, nachlesen und vergleichen
- Steueraktionen und Steuerbefehle mit Vorzustand, Ergebnis und Zeitpunkten; „teilweise
  gescheitert" ist ein eigener Zustand
- Ein Wert außerhalb des gemeldeten Regelbereichs wird abgelehnt und nicht gerundet; der
  Bereich kommt vom Gerät
- Eine Anlage, die einen Befehl annimmt und nicht ausführt, führt zu einem gescheiterten
  Befehl statt zu einer Erfolgsmeldung
- Konsolenbefehl `app:control:status`
- Steuerung mehrerer Räume auf einmal: Auswahl über Räume, einzelne Geräte oder eigene
  Gruppen, relative und absolute Änderung, Komfort- und Absenktemperatur, Betriebsart
- **Die relative Änderung bezieht sich auf den jeweiligen aktuellen Wert:** 21, 19 und 22
  werden bei „+1" zu 22, 20 und 23 und nicht alle auf denselben Wert
- Verbindliche Vorschau vor jeder Ausführung, mit Begrenzung, Rundung und den
  ausgeschlossenen Geräten samt Grund; ohne Bestätigung entsteht kein Befehl
- Eigene Gerätegruppen aus Räumen und einzelnen Geräten; eine Gruppe mit einem Raum nimmt
  neue Thermostate von selbst auf
- Ergebnisanzeige mit Fortschritt ohne Neuladen, die Teilfehler als Teilfehler benennt
- Verlauf aller Steueraktionen mit Zeitraumauswahl und Filtern; je Gerät eine Zeile mit
  Wert vorher, Wert nachher, Ergebnis und Fehlertext. Nicht löschbar.
- Rücknahme einer Aktion innerhalb eines einstellbaren Zeitfensters, beschränkt auf Geräte
  mit gesichertem Vorzustand. Sie erzeugt eine neue Aktion und überschreibt nichts; wurde
  ein Wert seither von anderer Seite verändert, warnt die Vorschau.
- Steueraktionen erscheinen als Marke im Verlauf eines Raums und führen in den Verlauf
- Zeitpläne mit Umschaltpunkten nach Wochentagsmuster, Uhrzeit und Sollwert, zugeordnet zu
  einem Gerät, einem Zimmer, einer Gruppe oder dem ganzen Objekt. Treffen mehrere zu,
  gewinnt der speziellste.
- Wochenansicht eines Plans als Zeichnung; Umschaltpunkte lassen sich senkrecht ziehen und
  rasten auf Viertelstunden ein. Ohne JavaScript bleibt sie lesbar, und die Uhrzeiten werden
  im Formular geändert.
- Vorschau auf die nächsten 24 Stunden über alle Pläne hinweg; ein Punkt, den überall ein
  speziellerer Plan schlägt, steht mit Vermerk dabei statt zu fehlen
- Selbsttätiger Lauf je Minute: Jede Umschaltung geht über den Steuerungsdienst und steht in
  der Historie als „durch Zeitplan". Eine kurz verpasste Umschaltung wird nachgeholt, eine
  lange zurückliegende verworfen und protokolliert.
- Hinweis, wenn der gelesene Sollwert von dem abweicht, den der Plan zuletzt gesetzt hat
  (in aller Regel ein Wochenprogramm in der Anlage selbst)
- Anhalten und Fortsetzen je Plan, ohne einen Umschaltpunkt zu verlieren
- Heizprofile aus Sollwert, wahlweise einem Zeitplan und dem Verhalten bei offenem Fenster
  und bei Abwesenheit; anwenden erzeugt eine gewöhnliche Aktion mit Vorschau und Bestätigung
- Komfort, Eco, Nacht und Abwesend als anlegbare Vorschläge statt als fest verdrahtete
  Profile
- Am Raumdetail steht, welcher Zeitplan dort gilt und zu welchem Profil er gehört
- Schnellaktionsleiste auf der Startseite mit Ankreuzfeldern an den Raumkacheln; ohne
  Auswahl sind alle Zimmer gemeint, und die Leiste sagt das mit der Zahl
- Vier Temperaturschritte und die tatsächlich angelegten Heizprofile als Schnellaktion,
  dazu ein Weg in die Urlaubsmaske mit übernommener Auswahl
- Die Vorschau erscheint als Überlagerung und bleibt Pflicht; das Ergebnis erscheint an
  derselben Stelle und bietet den Rückweg an, solange das Zeitfenster läuft
- Urlaubszeiträume über eine freie Auswahl von Zimmern, Geräten und Gruppen; Zeitpläne
  werden für die Dauer ausgesetzt und laufen danach wieder
- Überlappende Urlaubszeiträume werden beim Anlegen abgewiesen
- Vorübergehende Änderungen mit Dauer, Zeitpunkt oder „bis morgen früh", wahlweise fest oder
  gegenüber dem jeweiligen aktuellen Wert
- Selbsttätige Wiederherstellung nach Ablauf, ausschließlich für Geräte mit gesichertem
  Vorzustand; die übrigen bleiben unangetastet und stehen in einem Hinweis
- Eine gescheiterte Wiederherstellung wird mit wachsendem Abstand wiederholt und danach als
  offener Hinweis gemeldet, der stehen bleibt, bis jemand ihn zur Kenntnis nimmt
- Laufende Abweichungen mit Restdauer am Raum, auf der Startseite und in einer Übersicht
- Abrechnungsperioden mit frei wählbarem Beginn und Ende je Einheit; Überschneidungen
  werden abgewiesen, Lücken angezeigt und nicht überbrückt
- Vorschlag für die Folgeperiode: gleiche Länge, direkt anschließend — ein Vorschlag, keine
  Vorgabe
- „Aktuelles Abrechnungsjahr" und „vorheriges Abrechnungsjahr" in der Zeitraumauswahl,
  ausgeblendet, solange keine Periode erfasst ist
- Kostenarten als Stammdaten mit Art und Verteilerschlüssel im Wortlaut; Nahwärme, Wasser
  und Wartung sind anlegbare Vorschläge und stehen nirgends fest im Programm
- Kostenposten je Periode mit Betrag, Kostenart und Herkunft
- Abschläge mit Betrag, Anteil Wasser, Anteil Heizung und Gültigkeitszeitraum; eine
  Änderung beendet den bisherigen Satz und überschreibt ihn nicht
- Summe der Abschläge je Periode nach der Regel, die sich von Hand nachrechnen lässt: für
  jeden Monatsersten im Zeitraum der Satz, der an diesem Tag galt
- Eine abgeschlossene Periode ist gegen Änderungen gesperrt; das Aufheben der Sperre steht
  im Änderungsprotokoll
- Der Abrechnungsabschnitt der Startseite zeigt die laufende Periode, die fälligen Abschläge
  und die bekannten Kosten; Verbrauch und Hochrechnung bleiben als erklärter Leerzustand
- Geldbeträge werden durchgehend als Zeichenkette gerechnet und als `numeric(12, 2)`
  gespeichert; eine Gleitkommazahl entsteht erst bei der Anzeige
- Heizkostenabrechnungen als PDF hochladen. Das Original wird archiviert und maschinell
  gelesen; wirksam wird davon nichts, bevor jede erkannte Angabe geprüft ist
- Prüfmaske mit der Seite des Originals links und den darauf gefundenen Angaben rechts.
  Je Angabe: erkannter Wert, Rohtext im Wortlaut, Seite und Zeile
- Bestätigen, Korrigieren und Verwerfen je Angabe. Eine Korrektur überschreibt den
  erkannten Wert nicht: Beide stehen später nebeneinander, mit Zeitpunkt und Konto
- Nicht erkannte Pflichtangaben bleiben leer, werden hervorgehoben und lassen sich von
  Hand nachtragen; geschätzt oder hergeleitet wird nichts
- Zusammenfassung vor der Übernahme: offen, bestätigt, korrigiert, verworfen und was
  fehlt. Übernommen wird erst, wenn über jede Angabe entschieden ist
- Aus den bestätigten Beträgen entstehen Kostenposten. Fehlt eine passende Kostenart,
  wird das gemeldet, statt den Posten stillschweigend wegzulassen
- An jedem übernommenen Posten steht, aus welcher Datei und von welcher Seite er stammt;
  von dort führt ein Weg zurück bis zur Seite im Original
- Ein Dokument lässt sich verwerfen und erneut auswerten; das Original bleibt archiviert
- Ein fremdes Dokument wird abgewiesen, statt geraten. Geprüft wird der Inhalt und
  nicht der Dateiname
- Erfassungsgeräte des Abrechners mit Gerätenummer, Art, Bezeichnung, Heizkörperleistung
  und Bewertungsfaktor. Der Zeitraum ist halboffen: Der Ausbautag zählt nicht mehr mit, an
  ihm zählt bereits das Nachfolgegerät. Ein Wechsel erzeugt damit keinen Tag doppelten
  Verbrauch. Beide Enden dürfen offen bleiben
- Ablesungen je Gerät und Periode mit Verbrauch, Anfangs- und Endstand sowie den
  Kennzeichen für Schätzwert und Nutzerwechsel. Je Gerät und Periode gibt es genau eine;
  eine zweite wird abgewiesen und gemeldet
- Der Periodenverbrauch eines Raums ist die Summe über alle dort aktiven Geräte, an einer
  einzigen Stelle gerechnet. Ein Schätzwert darin macht die Summe zu einer geschätzten und
  trägt seine Marke in jeder Ansicht mit
- Verbrauchsmengen werden als Zeichenkette gerechnet, nicht in Gleitkomma. Zwei Einheiten
  werden nicht addiert und nie ineinander umgerechnet: Der Zählwert eines
  Heizkostenverteilers ist dimensionslos und keine Energiemenge
- Zuordnung der Erfassungsgeräte zu den Räumen der Anwendung. Vorgeschlagen wird nach
  Namensähnlichkeit, gesetzt wird nie automatisch; auch ein genauer Namenstreffer bleibt
  ein Vorschlag. Ein Gerät ohne Raum bleibt gültig und wird gesammelt ausgewiesen
- Tauschprotokoll für Gerätewechsel: welches Gerät welches ersetzt hat, an welchem Tag und
  mit welchen Ständen. Endstand und Anfangsstand stehen nebeneinander und werden nicht
  verrechnet
- Lücken und Überlappungen zwischen zwei Geräten eines Raums werden als Widerspruch
  gemeldet und nicht geglättet, mit der Zahl der betroffenen Tage. Eine Lücke ohne
  eingetragenen Wechsel ist als vermutet gekennzeichnet
- Aus einer übernommenen Abrechnung entstehen neben den Kostenposten auch Erfassungsgeräte
  und Ablesungen. Der Raumname der Abrechnung wird zur Bezeichnung, nicht zur Zuordnung;
  ein bekanntes Gerät behält seine von Hand berichtigten Stammdaten
- Der Abrechnungsbereich im Raumdetail zeigt die Gerätekette und je Periode den Verbrauch,
  über einen Gerätewechsel hinweg summiert und neben der eigenen Messung
- Verbrauchsvergleich über die Abrechnungsjahre: Räume als Zeilen, Perioden als Spalten,
  dazu absolute und prozentuale Veränderung, Mittel und Richtung. Sortierbar nach jeder
  Spalte, auch nach einer einzelnen Periode, und mit einer Summenzeile über alle Räume
- Die Länge jeder Periode steht in ihrem Spaltenkopf. Ein Raum ohne Erfassungsgerät zeigt
  ein Zeichen mit Erklärung und keine Null: Null hieße „nicht geheizt", leer heißt „nicht
  gemessen"
- Schätzwert, Gerätewechsel und ein aus einer Schätzung entstandener Prozentwert sind in
  der Tabelle gekennzeichnet und in einer Legende erklärt
- Zusatzspalte „Einheiten je 30 Tage" für ungleich lange Perioden — **neben** dem Rohwert
  und nicht an seiner Stelle. Ab welcher Abweichung der Hinweis erscheint, ist einstellbar
- Diagramm mit Balken je Raum und Periode, umschaltbar auf den Linienverlauf eines
  einzelnen Raums. Schätzwerte tragen eine Schraffur beziehungsweise einen offenen Punkt,
  nicht bloß eine andere Farbe; eine nicht gemessene Periode unterbricht die Linie
- Die Entwicklung eines Raums steht auch im Raumdetail (dieselbe Zeile wie im Vergleich)
- Gegenüberstellung von eigener Heizaktivität und abgerechnetem Verbrauch. Verglichen
  werden Veränderungsraten: Jede Reihe mit sich selbst, nie mit der anderen. Der Abstand
  steht in Prozentpunkten und trägt weder Stunden noch Verbrauchseinheiten
- Die Kennzahl Heizaktivität aus den Heizintervallen (Dauer, Anteil, mittlere
  Ventilöffnung) samt Datenabdeckung und der Fassung des Erkennungsverfahrens
- Einstufung des Abstands über konfigurierbare Schwellen: unauffällig, auffällig, deutlich
  abweichend. Jeder Befund nennt die möglichen harmlosen Erklärungen; keiner behauptet
  einen Messfehler oder eine falsche Abrechnung
- Kein Vergleich unter der eingestellten Datenabdeckung, ohne Vorperiode, ohne Ablesung
  oder ohne eigene Messwerte; stattdessen der Grund. Ein Vergleich mit Schätzwert wird
  angeboten und gekennzeichnet
- Druckbarer Bericht je Abrechnungsperiode als Grundlage für eine Rückfrage beim Abrechner.
  Er nennt das Verfahren in verständlichem Deutsch, beide Zeiträume, die Datengrundlage und
  ausdrücklich, dass beides verschiedene Größen sind
- Eine Prüfung durchsucht Quelltext und Vorlagen nach jeder Ableitung eines Verbrauchswerts
  aus der Heizaktivität und schlägt bei einem Treffer fehl
- Hochrechnung auf das Ende der laufenden Abrechnungsperiode mit fünf Verfahren
  nebeneinander: bisheriger Verlauf, Tagesmittel der Vorperioden, wie die Vorperiode, nach
  Heizsaison verteilt und witterungsbereinigt
- Angezeigt wird die Spannweite der anwendbaren Verfahren und kein Einzelwert. Neben jedem
  Wert stehen Selbsteinschätzung, Zahl der Stützpunkte und Grundlage
- Ein Verfahren ohne Voraussetzungen wird nicht angeboten und nennt seinen Grund, statt
  einen Ersatzwert zu liefern
- Kennzeichnung „Prognose" unmittelbar an jedem hochgerechneten Wert, in der Oberfläche als
  Wort und in der Tabelle zum Herunterladen als eigene Spalte. Zwei Prüfungen halten die
  Regel: eine über sämtliche Vorlagen, eine über die gerenderte Seite und die Tabelle
- Stichtag an der Ablesung. Ohne ihn deckt ein Wert die ganze Periode ab und taugt nicht
  als Zwischenstand
- Kostenprognose, sofern die Kostenstruktur der Vorperiode vollständig ist. Grundkosten
  werden nicht hochgerechnet, nur der verbrauchsabhängige Anteil
- Nächtliches Mitschreiben der Hochrechnung zu Beginn, nach einem Drittel und nach zwei
  Dritteln einer Periode, dazu der Befehl `app:forecast:record` für den Lauf von Hand
- Bewertung der Verfahren nach Abschluss einer Periode: welches bisher am nächsten lag,
  ausdrücklich als Beobachtung und mit Hinweis auf ihre geringe Aussagekraft unter drei
  Perioden
- Abrechnungsbereich der Startseite mit der Hochrechnung der laufenden Periode
- Kostenübersicht je Periode: Aufteilung nach Kostenart mit Anteilen als Balken, Abschläge
  und Saldo mit Wort statt nur mit Vorzeichen
- Aufteilung der Kosten auf die Räume, ausschließlich bei vollständigen Angaben:
  Verbrauchskosten nach abgelesenen Einheiten, Grundkosten nach Wohnfläche. Fehlt eine
  Angabe, entfällt die Rechnung und die Anwendung nennt die fehlende, bei Wohnflächen mit
  den Namen der Räume
- Jede aufgeteilte Kostenzahl legt ihre Rechnung offen: Betrag, Anteil, Bezugsgröße; die
  Rundungsdifferenz steht offen daneben statt auf einem Raum zu verschwinden
- Kostenverlauf über alle Perioden mit dem Preis je Verbrauchseinheit — der Zahl, an der ein
  steigender Preis unabhängig vom eigenen Verbrauch sichtbar wird
- Wasserauswertung als eigene Seite: Warm- und Kaltwasser getrennt, je Periode Verbrauch,
  Mittel je Tag und je 30 Tage sowie der Vergleich mit der Vorperiode über den Tageswert
- Ein rückläufiger Zählerstand wird gespeichert und gekennzeichnet statt abgewiesen; meist
  steckt ein Zählerwechsel dahinter
- Filter für Wohnflächen, damit die Zahl in der Schreibweise des Kontos steht
- Maschinelle Abrechnungsprüfung mit zwölf Regeln: Summe der Einzelpositionen, Aufteilung,
  Verteilerschlüssel, Vorauszahlungen, Saldo, Abrechnungszeitraum, Erfassungsgeräte,
  Gerätewechsel, Schätzwerte, Verbrauchsveränderung, Pflichtangaben und Widersprüche
- Jede Regel ist eine eigene Klasse, ohne Datenbank prüfbar und einzeln abschaltbar; ihre
  Schwellen stehen in den Einstellungen
- Jeder Befund nennt Regel, Schweregrad, Erwartung, tatsächlichen Wert, Differenz und die
  Fundstelle im Dokument — und keine Ursache. Fünf Schweregrade von unauffällig bis
  widersprüchlich
- Rundungsdifferenzen unter einer einstellbaren Schwelle erzeugen keinen Befund; was sich
  nicht prüfen lässt, wird als solches gemeldet statt stillschweigend als in Ordnung
- Druckbarer Prüfbericht je Periode mit Zusammenfassung nach Schweregrad, Fundstellen,
  Erklärung der Fachbegriffe und der eigenen Messung als Anhang
- Summen der Liegenschaft je Abrechnungsperiode und der eigene Anteil daran über die Jahre:
  ausschließlich Summen, ohne jedes Feld für personenbezogene Daten Dritter
- Diagramme auf allen Abrechnungsauswertungen: die Verfahren der Hochrechnung nebeneinander,
  Kosten und Abschläge je Periode, der Preis je Verbrauchseinheit als Verlauf, der
  Wasserverbrauch je Tag, der eigene Anteil an der Liegenschaft und die Befunde je
  Schweregrad. Die Zahlen stehen weiterhin daneben
- Balken- und Liniendiagramm als wiederverwendbare Bausteine, gezeichnet in einem festen
  Raster und ohne Stil am Element
- Kostenposten und Abschläge lassen sich berichtigen statt nur anlegen und entfernen
- Ein nicht übernommenes Abrechnungsdokument lässt sich samt archiviertem Original
  entfernen; ein übernommenes bleibt, weil Posten sich auf seine Fundstellen berufen
- Wetterdaten über Open-Meteo: Tageswerte je Objekt mit Mittel, Minimum und Maximum, ein
  nächtlicher Lauf für den Vortag und der Befehl `app:weather:fetch` zum Nachladen
  historischer Zeiträume
- Heizgradtage nach VDI 2067 mit Heizgrenz- und Raumbezugstemperatur als Einstellungen; das
  Verfahren und die verwendeten Grenzwerte stehen an jeder Auswertung
- Kennzahl „Verbrauch je Heizgradtag" je Raum und Abrechnungsperiode, samt Abdeckung der
  Wetterreihe; eine unvollständige Reihe wird gekennzeichnet statt ergänzt
- Außentemperatur als eigene Linie im Raumverlauf, auf derselben Achse wie die
  Innentemperatur
- Ort je Objekt als Koordinaten, von Hand eingetragen und nie hergeleitet; sie erscheinen in
  keinem Protokolleintrag
- Die beiden witterungsabhängigen Hochrechnungsverfahren werden angeboten, sobald
  Wetterdaten vorliegen
- Auffälligkeitserkennung mit dreizehn Regeln: Temperatur weit vom Sollwert, dauerhaft
  aktive Heizung, ungewöhnlich lange Heizintervalle, nicht erreichbares Gerät, schwache
  Batterie, fehlende Messwerte, Verbrauchssprung, Schätzwert, Gerätewechsel innerhalb der
  Periode, unbekannte Gerätenummer, nächtliche Heizaktivität, laufende Heizung bei
  gemeldetem offenem Fenster sowie ein Auseinanderlaufen von Heizaktivität und abgerechnetem
  Verbrauch
- Jeder Hinweis nennt die Beobachtung, den Messwert und die Schwelle und führt auf, was ihn
  außer einer Störung erklären kann, als Möglichkeiten, nicht als Feststellung
- Ein Raum wird mit sich selbst verglichen; von einem offenen Fenster ist nur die Rede, wenn
  ein Kontakt es meldet (ohne Kontakt nennt der Hinweis den gemessenen Temperaturabfall bei
  laufender Heizung), und Heizaktivität wird nie in Verbrauchseinheiten umgerechnet
- Zwei Takte: alle fünf Minuten die fünf Arten, die sich in fünf Minuten ändern können,
  nachts um 05:00 alle dreizehn. Dazu der Befehl `app:anomaly:scan` und eine Schaltfläche für
  den Lauf von Hand
- Eine fortdauernde Auffälligkeit ist ein Datensatz, der fortgeschrieben wird; was nicht mehr
  beobachtet wird, endet, statt zu verschwinden. Eine lückenhafte Datengrundlage steht am
  Befund
- Vier Zustände (offen, zur Kenntnis genommen, erledigt, verworfen) mit freiwilliger
  Bemerkung. Eine verworfene Art schweigt an demselben Gegenstand eine einstellbare Frist
- Übersicht mit Zahlen vor Liste: Verteilung der Schweregrade als Balken, Verlauf der neuen
  Auffälligkeiten je Tag als Linie, danach die Hinweise mit dem schwersten zuerst,
  eingrenzbar nach Zustand, Schweregrad, Raum und Zeitraum
- Startseitenblock mit den offenen Hinweisen ab „auffällig"
- Regelwerk mit allen dreizehn Arten samt Vorgabeschwelle, Vorgabe-Schweregrad,
  Geltungsbereich und Prüftakt; Ausnahmen je Objekt, Raum oder Gerät lassen sich anlegen,
  ändern und entfernen, wobei der engste Geltungsbereich gewinnt und jede Regel einzeln
  abschaltbar ist
- Vierzehn Einstellungen für die Schwellen und die Sperrfrist nach dem Verwerfen
- Benachrichtigungen über vier Wege (E-Mail, allgemeiner Webhook, ntfy und Gotify), alle
  kostenfrei betreibbar und jeder mit Testversand, der Erfolg und Fehlschlag unterscheidbar
  meldet
- Zugangsdaten eines Wegs liegen verschlüsselt, werden nie angezeigt und stehen in keinem
  Protokolleintrag; ein leeres Feld behält den hinterlegten Schlüssel, ein eigener Weg
  entfernt ihn
- Regeln bestimmen, welche Auffälligkeit ab welchem Schweregrad über welche Wege hinausgeht;
  jede Regel ist abschaltbar
- Drei Schrauben gegen die Menge: Sperrfrist gegen Wiederholungen, Sammelfenster für mehrere
  Befunde in einer Nachricht, Ruhezeit, die zurückstellt statt zu verwerfen
- Tageszusammenfassung als eigene Regelart: einmal täglich alles Offene
- Kritisches geht sofort und einzeln: ohne Ruhezeit, ohne Zusammenfassung, ohne Sperrfrist
- Einsehbare Warteschlange mit Zuständen, Versuchen und Fehlertext; eine gescheiterte
  Nachricht bleibt sichtbar und lässt sich erneut versenden
- Wiederholung mit wachsender Verzögerung, aber nur dort, wo ein zweiter Versuch Aussicht hat;
  ein abgelehnter Schlüssel wird nicht wiederholt
- Der Ausfall eines Wegs hält die übrigen Nachrichten nicht auf; ein Lauf meldet Teilfehler
  als Teilfehler
- Nachrichtentexte nennen Beobachtung, Zahlen, Zeitpunkt und Objekt und tragen weder
  Zugangsdaten noch Koordinaten noch interne Pfade
- Drei Einstellungen: öffentliche Adresse der Anwendung für den Verweis, Zahl der Versuche
  und Wartezeit vor der Wiederholung
- Automationen: eigene Regeln nach dem Muster „wenn das passiert, tue jenes", jederzeit
  abschaltbar, protokolliert und vorher erprobbar
- Neun Auslöser: feste Uhrzeit mit Wochentagsmuster, Raum wärmer oder kälter als ein Wert,
  laufender Urlaub, gemeldetes offenes oder geschlossenes Fenster, nicht erreichbares Gerät,
  Sonnenaufgang und Sonnenuntergang mit Versatz; jeder als eigene Klasse hinter einer
  gemeinsamen Schnittstelle und ohne Datenbank prüfbar
- Bedingungen als zusätzliche Einschränkung: Uhrzeitfenster über Mitternacht hinweg,
  Wochentage, Außentemperatur unter einem Wert, ein Raum über oder unter einem Wert. Alle
  müssen zutreffen, und was sich nicht prüfen lässt, trifft nicht zu
- Fünf Aktionen in fester Reihenfolge: Solltemperatur setzen oder verstellen, Heizprofil
  anwenden, Gruppe schalten, Benachrichtigung senden. Für dasselbe Gerät gewinnt die spätere
- Alle Zielwerte eines Laufs gehen in **eine** Befehlsgruppe, sichtbar in der
  Steuerungshistorie als „Automation"; der Lauf ist dort eine Aktion und nicht fünf
- Probelauf, der zeigt, was jetzt geschähe, und nachweislich nichts ausführt; dazu ein Blick
  zurück über die letzten Tage mit der Zahl der Auslösungen, ausdrücklich als Schätzung
  gekennzeichnet
- Höchstzahl je Tag: Ist sie erreicht, schaltet sich die Automation ab und meldet das, statt
  still weiter hin- und herzuschalten
- Ein laufender Urlaub und eine laufende Auszeit halten eine Automation zurück, sofern sie
  nicht ausdrücklich dafür angelegt ist; eine Benachrichtigung geht trotzdem hinaus
- Protokoll je Automation mit Zeitpunkt, Ergebnis, Beobachtung und der Bedingung, an der es
  lag, geschrieben, sobald der Auslöser zutrifft, auch wenn nichts geschah
- Eine Automation, die nie auslösen kann, entsteht gar nicht erst: ein Fensterauslöser ohne
  Fensterkontakt, ein Sonnenauslöser ohne Ort des Objekts, eine Regel ohne Aktion
- Auswertung minütlich über den Zeitplan, dazu der Befehl `app:automation:run`
- Heizkosten-Simulation: Was ein anderer Sollwert an Heizdauer ausmacht, geschätzt aus einer
  Ausgleichsgeraden über die eigenen Tage (Heizminuten je Heizgradtag über dem Sollwert)
- Das Verfahren liegt offen: Die Seite nennt Datengrundlage, Zeitraum und Zahl der
  Stützpunkte und zeichnet sie mit ihrer Geraden
- Bei zu wenigen Stützpunkten oder zu geringer Streuung wird nicht geschätzt, sondern
  erklärt. Beide Grenzen sind Einstellungen; eine Faustformel wäre eine Erfindung
- Ergebnis mit Bandbreite, absoluter und prozentualer Änderung, je Raum und über alle
  gewählten Räume zusammen. Jede Zahl trägt ihre Kennzeichnung unmittelbar am Wert
- Kostenangabe nur bei abgeschlossener Periode mit vollständiger Kostenstruktur, dann als
  Größenordnung auf volle Währungseinheiten und nie auf den Cent. Maßstab ist ein gemessenes
  Paar aus Heizstunden und abgerechneten Verbrauchskosten
- Zeitraum wahlweise die kommenden 30 Tage, bis zum Ende der laufenden Abrechnungsperiode
  oder frei; die angenommene Außentemperatur ist vorbelegt mit dem Vorjahresmittel
- Kein Simulationsergebnis wird gespeichert oder in einer Auswertung wiederverwendet
- Versionierte Schnittstelle unter `/api/v1`: Objekte, Räume, Geräte, Messwerte,
  Tageskennzahlen, Heizintervalle, Abrechnungsperioden, Ablesungen, Kosten,
  Auffälligkeiten und Steueraktionen, lesend, geblättert über Zeiger statt über Versatz
- Zugriffstoken mit Name, Rechteumfang, Ablauf und Zeitpunkt der letzten Verwendung. Der
  Schlüssel wird genau einmal angezeigt; abgelegt ist nur sein Hash. Ein Widerruf wirkt
  sofort, und die Zahl der Aufrufe je Token ist begrenzt
- Getrennter Rechteumfang `control` für Steuerbefehle, in der Oberfläche mit Warnung
  vergeben. Jeder Zugriff damit erscheint im Änderungsprotokoll unter dem Namen des Tokens
- `POST /api/v1/commands` verlangt zwei Aufrufe: Vorschau mit Abdruck, dann Bestätigung mit
  demselben Abdruck. Die Sicherung aus der Oberfläche gilt auch über die Schnittstelle
- Einheitliche Fehlerform ohne interne Pfade, Klassennamen oder Ablaufspuren
- Beschreibung der Schnittstelle als OpenAPI unter `/api/v1/openapi.json`, aus den
  Wegweisern erzeugt statt von Hand gepflegt, dazu dieselbe Übersicht in der Anwendung
- Ereignisziele mit Adresse, Geheimnis, abonnierten Ereignissen und Testauslösung. Acht
  Ereignisse von `measurement.created` bis `command.failed`; Messwerte gehen je Abfragerunde
  zusammengefasst hinaus statt je Einzelwert
- Signatur über HMAC-SHA256 aus Zeitpunkt und Körper, im Kopf `X-Heizmonitor-Signature`
- Zustellung asynchron mit wachsender Wartezeit und Fehlerkorb; ein dauerhaft nicht
  erreichbares Ziel wird abgeschaltet und das gemeldet
- Ausgabe der eigenen Daten in CSV, JSON und Excel, dazu eine Druckansicht als Weg zum PDF.
  Sieben Gegenstände von den Messwerten bis zu den Hinweisen, eingegrenzt nach Raum, Gerät,
  Zeitraum und Abrechnungsperiode
- Jede ausgegebene Zeile trägt ihre Herkunft als eigene Spalte und weist Hochgerechnetes als
  solches aus — in einer Tabellenkalkulation gibt es keine Fußzeile, auf die sich jemand
  berufen könnte
- CSV in deutscher Form: Semikolon als Trenner, Komma als Dezimaltrenner, Steuerzeichen für
  UTF-8 am Anfang
- Jeder Ausgabelauf entsteht im Hintergrund und wird zeilenweise geschrieben; die Liste zeigt
  Zustand, Zeilenzahl und Größe
- Sicherung aus Datenbankabzug, Einstellungen und archivierten Abrechnungen, dazu eine
  Beschreibungsdatei mit Zeitpunkt, Umfang, Fassung, Schemastand, Datensatzzahlen je Tabelle
  und Prüfsummen. Der Abzug entsteht über `pg_dump`
- Zwei Umfänge: vollständig und ohne Messwerte; letzterer für den Stand vor einer
  Aktualisierung. Die Tabelle bleibt im Abzug, nur ihre Zeilen fehlen
- Optionales Verschließen der Sicherung für einen hinterlegten öffentlichen Schlüssel,
  abschnittsweise und damit auch für große Archive. Der geheime Teil des Paares gehört auf
  einen anderen Rechner; erzeugt wird es mit `app:backup:key`
- Wiederherstellung mit Prüfsummenprüfung, Vorschau je Tabelle (heutiger Stand neben dem
  wiederhergestellten) und Bestätigung. Eine manipulierte oder aus einer neueren Fassung
  stammende Sicherung wird abgelehnt statt versucht
- Vor jedem Einspielen entsteht eine Sicherung des aktuellen Standes
- Vollständige Löschung aller Fachdaten mit zwei Bestätigungen, deren zweite der Objektname
  ist. Konten und Änderungsprotokoll bleiben
- Konsolenbefehle `app:backup`, `app:backup:key`, `app:restore` und `app:purge`
- Demo-Bestand auf Knopfdruck: eine Wohnung mit sechs Räumen, zwei Anlagen, zehn Geräten,
  zwei Jahren Messwerten im Viertelstundentakt, drei Abrechnungsperioden mit Gerätewechsel
  und Schätzwert, Wetter, Auffälligkeiten und Steuerungshistorie
- Die Messreihen entstehen aus einem Wärmemodell statt aus Zufallszahlen: Das Ventil öffnet
  gegen den Sollwert, der Raum verliert nach draußen. Tagesgang, Jahresverlauf und der
  Zusammenhang von Kälte und Heizdauer folgen daraus
- Derselbe Startwert erzeugt denselben Bestand — Voraussetzung dafür, Auswertungen gegen
  erwartete Werte zu prüfen statt gegen „irgendein Ergebnis"
- Verdichtung, Heizintervalle und Auffälligkeiten des Demo-Bestands entstehen über dieselben
  Dienste wie im Betrieb
- Absichtliche Unregelmäßigkeiten: ein Gerät ohne Ventilmeldung, eine schwache Batterie, eine
  wiederkehrende Datenlücke, gelüftete Räume und ein Raum, dessen abgerechneter Verbrauch
  springt, ohne dass mehr geheizt worden wäre
- Durchgehende Kennzeichnung des Demo-Bestands: ein Band über jeder Seite, ein Vermerk am
  Objekt. Neben echten Daten wird ohne ausdrückliches `--force` nichts angelegt
- Konsolenbefehle `app:demo:install` und `app:demo:remove`, dazu eine Schaltfläche in den
  Einstellungen; angelegt wird im Hintergrund
- Betriebsübersicht mit neun Bereichen (Datenbank, Verbindungen, Erfassung, Verdichtung,
  Warteschlange, Steuerung, Benachrichtigung, Sicherung und Platte), je Bereich mit Zahl
  statt mit Ampel und mit eigener Warnschwelle in den Einstellungen
- Die Zeit seit dem letzten Messwert als wichtigste Zahl: Ein stehender Verbraucher fällt
  damit auf, bevor die Lücke gebraucht wird
- `app:health` mit lesbarer Ausgabe, `--json` für Überwachungswerkzeuge und Rückgabewerten
  0, 1 und 2 für grün, Warnung und Fehler
- Geschützter Endpunkt `/betrieb/zustand.json` mit derselben Auskunft. Der offene
  `/health`-Endpunkt bleibt wortkarg
- Selbstüberwachung als Auffälligkeit: stehende Erfassung, überfällige Verdichtung und
  stauende Warteschlange nehmen damit denselben Weg wie jeder andere Hinweis. Erkannt wird
  im Prüflauf der Auffälligkeiten und damit in einem anderen Prozess als dem der Erfassung
- Konsolenbefehle `app:devices:discover` (zeigt, was eine Anlage meldet, ohne etwas zu
  übernehmen) und `app:billing:import` für Abrechnungen ohne Oberfläche
- `--dry-run` für die schreibenden Befehle: Gerechnet wird wie sonst, geschrieben wird
  nichts. Ein Probelauf mit eigenem Rechenweg sagte etwas anderes voraus als der Lauf danach
- Die Startseite zeigt neben dem Augenblick auch einen wählbaren Zeitraum: vier Kennzahlen
  (Innentemperatur, Heizdauer, Heizgradtage und Außentemperatur), jede mit ihrer
  Veränderung gegenüber dem Zeitraum davor und einer Verlaufslinie. Die Wahl steht in der
  Adresszeile und lässt sich weitergeben
- Ein Raster aller Räume mit Verlauf und Heizdauer je Tag, alle Kacheln auf derselben
  Skala. Zwölf Zeichnungen mit je eigener Achse sähen alle gleich aus — und der eine Raum,
  auf den es ankommt, fiele nicht auf
- Räume, die aus der Reihe fallen, stehen als eigener Abschnitt vorn: verglichen wird gegen
  den Median der übrigen Räume, der Abstand steht dabei. Was dort steht, ist eine
  Beobachtung und keine Ursache, und unter vier vergleichbaren Räumen erscheint nichts
- Ein Streudiagramm über Heizbedarf und Heizdauer je Tag. Es trennt kaltes Wetter von
  auffälligem Verhalten, ohne beides gleichzusetzen
- Das Zeichen der Anwendung in der Seitenleiste, auf der Anmeldeseite und im Browsertab.
  Es steht auf einem hellen Plättchen, in der hellen wie in der dunklen Belegung demselben
- Eine Fußzeile unter jeder Seite mit Name, Fassung, Lizenz und den Verweisen auf Impressum
  und Datenschutzerklärung. Ein Verweis erscheint nur, wenn es sein Ziel gibt
- Helles Erscheinungsbild als Vorgabe. Die Anwendung folgt nicht mehr dem Betriebssystem;
  wer es dunkel will, schaltet um
- Die Arbeitsfläche nutzt die volle Breite. Fließtext behält sein eigenes Maß
- Das Menü ist nach Tätigkeit gegliedert statt siebenunddreißig Einträge in einer Liste zu
  führen; die Gruppe der aufgerufenen Seite steht offen
- Zeichen in Menü, Kennzahlen und Abschnitten, als eingebettetes SVG aus dem eigenen Bestand
- Raumkacheln und Verläufe in der Farbe ihres Raums
- Wählbare Datenreihen im Raster der Räume: gemessene Temperatur, Sollwert, Ventilstellung
  und Außentemperatur. Die Ventilstellung bekommt ein eigenes Band; auf der Temperaturachse
  wäre sie eine Linie ohne Bedeutung
- Kacheln lassen sich durch Ziehen anordnen. Auswahl und Reihenfolge gelten je Konto; wer
  nichts einstellt, bekommt die Vorgabe
- Eine Hilfe in der Anwendung: zwölf Themen mit knappen Antworten, dazu ein Fragezeichen im
  Seitenkopf, das auf das Thema der jeweiligen Seite springt. Wer vor der Oberfläche sitzt
  und nicht weiterkommt, sucht die Antwort dort und nicht in einer Datei auf dem Server
- Impressum und Datenschutzerklärung als eigene Seiten, ohne Anmeldung erreichbar. Die
  Angaben des Betreibers stehen in den Einstellungen und nicht im Quelltext: Jede
  Installation hat einen anderen Betreiber, und eine mitgelieferte Anschrift trüge jeder
  Fremdnutzer als seine eigene aus

### Geändert

- Nach jeder abgeschlossenen Steueraktion wird eine frische Abfrage der beteiligten Anlagen
  angestoßen. Die Kacheln zeigen Gemessenes; ohne diese Abfrage stünde dort noch
  minutenlang der alte Sollwert.
- Die Raumkachel ist kein Verweis mehr, sondern trägt ihn im Titel: Ein Verweis darf kein
  Ankreuzfeld enthalten.
- Jede Adresse, die einen Datensatz über seine Kennung anspricht, prüft jetzt, ob er zum
  gewählten Objekt gehört. Vorher galt das nur an einzelnen Stellen.
- Die Einstellungen werden zwischen zwei Anfragen und zwischen zwei Nachrichten neu
  gelesen. Ein länger laufender Arbeiter arbeitete sonst bis zum Neustart mit den Werten
  von damals.
- Abfrage und Steuerung schreiben in ihre eigenen Protokolldateien. Die Kanäle waren
  eingerichtet, wurden aber von keinem Dienst benutzt.
- Der Importmap-Polyfill wird aus dem eigenen Bestand ausgeliefert. Vorher lud ihn jeder
  Seitenaufruf von einem fremden Verteilnetz nach.
- Der Schutz gegen Formularfälschung läuft über die Sitzung statt zustandslos. Der
  zustandslose Weg setzt JavaScript voraus — auf einer Anmeldeseite der falsche Ort dafür.
- Die Attrappe der Anlagen ist jetzt in jeder Umgebung angemeldet: Der Demo-Bestand hängt
  an ihr. Zur Auswahl beim Anlegen einer Verbindung steht sie nicht: Ein Anbieter, der
  erfundene Werte liefert, sagt das selbst, und die Liste übergeht ihn.

### Sicherheit

- Hochgeladene Abrechnungen: Der eingereichte Dateiname wird verworfen und neu vergeben,
  das Archiv liegt außerhalb des Webverzeichnisses und ist nur über einen geschützten
  Endpunkt erreichbar. Grenzen für Dateigröße, Seitenzahl und Zeit weisen ein
  übergroßes Dokument ab, statt die Auswertung zu binden. Eingebettete Inhalte werden
  nicht ausgeführt, eine verschlüsselte Datei nicht aufgebrochen.
- Das Kennwort einer Verbindung liegt verschlüsselt und steht in keiner Seite, in keiner
  Fehlermeldung und in keinem Protokolleintrag. Dasselbe gilt für die Sitzungskennung, die
  eine Anlage nach der Anmeldung ausstellt: Sie lebt im Arbeitsspeicher des Prozesses und
  wird nirgends abgelegt.
- Ein Passkey wird ausschließlich für das angemeldete Konto eingetragen. Die mitgelieferte
  Vorgabe nimmt den Kontonamen aus dem Anfragekörper — hinter der Anmeldung ließe sich
  damit ein Schlüssel für ein fremdes Konto hinterlegen.
- Das Signaturverfahren RS1 bleibt außen vor. Es rechnet mit SHA-1 und ist nur für alte
  Geräte gedacht.
