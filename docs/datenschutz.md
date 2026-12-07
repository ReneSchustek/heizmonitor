# Datenschutz

Welche Daten diese Anwendung führt, wo sie liegen, was den Server verlässt und wie man sie
wieder los wird.

**Die Datenschutzerklärung Ihrer Installation steht in der Anwendung selbst**, unter
`/datenschutz`, und trägt die Angaben des Betreibers aus den Einstellungen. Dieses Dokument
beschreibt, was die Anwendung technisch tut — es ist die Grundlage, auf der jeder Betreiber
seine eigene Erklärung abgeben kann.

## Der Grundsatz

**Die Anwendung läuft auf Ihrem Server.** Es gibt keinen Dienst dahinter, keine Anmeldung bei
einem Anbieter und keinen Vertrag mit dem Entwickler. Wer sie installiert, ist allein
verantwortlich — und hat allein Zugriff.

## Welche Daten entstehen

| Art | Was genau | Wie lange |
|-----|-----------|-----------|
| **Konten** | E-Mail-Adresse, Anzeigename, Rolle, gehashtes Kennwort, Einrichtung des zweiten Faktors, Passkeys | bis das Konto gelöscht wird |
| **Messwerte** | Temperatur, Sollwert, Ventilstellung, Batteriestand, Heizzustand, Fensterkontakt, Betriebsart — je Gerät und Zeitpunkt | Aufbewahrungsfrist, Vorgabe zehn Jahre |
| **Verdichtete Werte** | Tages- und Monatskennzahlen je Raum und Gerät | dauerhaft, sie überleben die Rohdaten |
| **Geräte und Struktur** | Objekte, Einheiten, Räume, Geräte samt Zuordnung | bis sie gelöscht werden |
| **Zugangsdaten der Anlagen** | Benutzername und Kennwort der Box | verschlüsselt, bis die Verbindung gelöscht wird |
| **Abrechnungen** | Hochgeladene Dokumente und die daraus erkannten Werte | bis sie gelöscht werden |
| **Protokoll** | Wer wann welche Einstellung geändert oder ein Gerät verstellt hat | bis es gelöscht wird |

**Kennwörter werden nie im Klartext gespeichert**, weder die der Konten noch die der Anlagen.
Kontokennwörter sind gehasht und nicht zurückrechenbar; Anlagenkennwörter sind verschlüsselt,
weil die Anwendung sie zum Anmelden an der Box im Klartext braucht. Der Schlüssel dafür steht
in der Umgebung der Anwendung, nicht in der Datenbank — wer nur die Datenbank hat, hat die
Zugangsdaten nicht.

## Was der Messverlauf verrät

**Aus einem Temperaturverlauf lässt sich auf Anwesenheit schließen.** Wer sieht, dass im
Schlafzimmer nachts geheizt wird und tagsüber nicht, weiß etwas über den Tagesablauf der
Bewohner. Das ist der Grund, warum diese Daten den Server nicht verlassen und warum die
Anwendung hinter einer Anmeldung mit zweitem Faktor steht.

Es ist auch der Grund, warum es **zwei Rollen** gibt: Ein Betrachter sieht die Auswertungen,
darf aber nichts ändern und keine Zugangsdaten einsehen.

## Was den Server verlässt

Im Regelbetrieb: **nichts**.

- Keine Telemetrie, keine Nutzungsstatistik, keine Fehlerberichte an den Entwickler.
- Kein Aufruf fremder Verteilnetze im ausgelieferten HTML. Schriften und der
  Importmap-Polyfill liegen im Repository; eine Seite, die eine fremde Adresse aufruft,
  meldet ihren Besucher dort an — auch wenn sie nur eine Schrift holt.
- Keine Übermittlung an Dritte.

**Nach außen geht nur, was eingerichtet wird**, und alles davon lässt sich abschalten:

| Weg | Was übermittelt wird |
|-----|----------------------|
| **Wetterabruf** | Koordinaten des Orts und der Zeitraum. Sonst nichts. |
| **Benachrichtigungen** | Der Text des Hinweises an den eingerichteten Weg — E-Mail oder einen Dienst, den der Betreiber selbst wählt. **Keine Zugangsdaten, keine Koordinaten, keine internen Pfade.** |
| **Ereignisziele** | Bei den ausgewählten Ereignissen eine Nachricht an die eingetragene Adresse, auf Wunsch signiert. |
| **Schnittstelle** | Wer ein Token ausstellt, öffnet einen Weg zu den Daten, im Umfang des Tokens. Es lässt sich widerrufen. |

## Daten anderer Haushalte

Eine Hausabrechnung nennt oft alle Wohnungen. **Aus einem Hausdokument werden nur die eigenen
Werte und die Summen übernommen** — keine Verbräuche, Namen oder Anteile anderer Haushalte.

Das Dokument selbst bleibt als Original im Archiv, weil ein importierter Wert ohne seine
Quelle nichts belegt. **Ein übernommenes Dokument lässt sich deshalb nicht einzeln
entfernen** — an ihm hängen Posten, die sonst ihre Fundstelle verlören, und ein Beleg, den
man nicht aufschlagen kann, ist keiner. Wer es loswerden will, entfernt zuerst die Periode
oder die Posten, die sich darauf berufen; ein nicht übernommenes Dokument lässt sich
jederzeit verwerfen.

## Löschen

Gelöschtes bleibt gelöscht — es wird nicht anonymisiert weitergeführt.

| Was | Wie |
|-----|-----|
| Einzelne Räume, Geräte, Perioden, solange nichts daran hängt | in der Oberfläche |
| Abgelaufene Rohdaten | `app:measurements:prune`, läuft täglich von selbst |
| Alle Fachdaten samt Belegen und Ausgaben | `app:purge --confirm` |
| Alles, auch Konten und Änderungsprotokoll | Datenbank und `var/` entfernen |

**Ein einzelnes Konto** lässt sich sperren (`app:user:disable`) oder löschen (`app:user:delete`).
Beim Löschen gehen Passkeys und Startseiten-Einstellungen mit; das Änderungsprotokoll behält nur
die Kennung. Protokolldateien und ältere Sicherungen enthalten die Adresse, bis sie selbst entfallen.
 **Sicherungen** enthalten die Daten, bis sie selbst entfernt werden.

**Solange die Aufbewahrungsfrist läuft, werden Rohdaten nicht überschrieben und nicht
gelöscht.** Das ist Absicht: Sie sind das Einzige, womit sich gegenüber einem
Abrechnungsunternehmen etwas belegen lässt. Die Frist steht in den Einstellungen und lässt
sich verkürzen.

## Auskunft

Alle Daten sind **vollständig exportierbar** — CSV, JSON, Excel und PDF, je Auswertung. Eine
Auskunft nach Art. 15 DSGVO lässt sich damit aus der Anwendung heraus erteilen, ohne dass
jemand in der Datenbank nachsehen muss.

## Für den Betreiber

Wer die Anwendung betreibt, ist Verantwortlicher im Sinne der DSGVO. Dazu gehört:

1. Die eigenen Angaben unter **Einstellungen → Rechtliches** eintragen — ohne sie bleibt das
   Impressum leer und die Datenschutzerklärung ohne Verantwortlichen.
2. Prüfen, ob im Haushalt weitere Personen betroffen sind. Bei einer Wohnung, in der mehrere
   leben, sind die Temperaturverläufe auch deren Daten.
3. Die Anwendung nicht ohne TLS öffentlich stellen. Über die Anmeldung liefe sonst ein
   Kennwort im Klartext durch das Netz.

Die Einzelheiten zur Absicherung stehen in [Betrieb](betrieb.md) und in
[Installation](installation.md).
