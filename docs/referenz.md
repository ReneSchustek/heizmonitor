# Referenz: Konfiguration und Befehle

## Datenbank

PostgreSQL 17, Zeichensatz UTF-8. Die Sortierung wird beim Anlegen auf `C` gesetzt; sonst
sortiert ein Umzug auf einen anderen Rechner anders als vorher.

Die Adresse steht in `DATABASE_URL`. Die Fassung hinter `serverVersion` muss zur
tatsächlichen Fassung passen, sonst erzeugt Doctrine Abfragen für die falsche.

Alle Zeitangaben werden in UTC gespeichert. Angezeigt wird später in der Zeitzone des
jeweiligen Objekts.

## Konfiguration

Alle Einstellungen sind Umgebungsvariablen. `.env.example` führt jede einzelne auf, mit
einer Zeile dazu, wofür sie steht und was passiert, wenn sie fehlt.

| Datei | Zweck | Versioniert |
|-------|-------|-------------|
| `.env` | Vorgabewerte der Entwicklungsumgebung | ja |
| `.env.dev` | Platzhalter der Entwicklungsumgebung | ja |
| `.env.example` | Vorlage, ausschließlich Platzhalter | ja |
| `.env.dev.local` | eigenes `APP_SECRET` der Entwicklungsumgebung | nein |
| `.env.local` | eigene Werte für den Betrieb ohne Docker | nein |
| `.env.docker` | eigene Werte für den Betrieb mit Docker | nein |

Echte Zugangsdaten gehören ausschließlich in die unversionierten Dateien oder in echte
Umgebungsvariablen, niemals in eine Datei, die im Repository landet. Eine Prüfung weist ein
erzeugtes `APP_SECRET` in jeder versionierten Umgebungsdatei ab.

### Betrieb hinter einem Reverse Proxy

Steht ein Proxy mit TLS davor, **muss** `SYMFONY_TRUSTED_PROXIES` gesetzt sein. Ohne diese
Angabe hält die Anwendung jede Anfrage für unverschlüsselt: Das Sitzungscookie ginge dann
ohne `secure` hinaus, und die Begrenzung der Anmeldeversuche zählte alle Besucher als einen
einzigen. Beides fällt still aus: Nichts bricht, nichts meldet sich.

`SYMFONY_TRUSTED_HOSTS` begrenzt zusätzlich die erlaubten Gastgebernamen, damit eine
gefälschte `Host`-Kopfzeile keine Verweise auf einen fremden Gastgeber erzeugt.

**Im Docker-Weg ist `127.0.0.1` die falsche Antwort.** Die Anwendung läuft im Container und
sieht nicht den Proxy, sondern das Tor des Docker-Netzes, eine Adresse aus `172.16.0.0/12`.
Richtig ist dort `SYMFONY_TRUSTED_PROXIES=private_ranges`. Wird `127.0.0.1` eingetragen,
bleibt alles scheinbar heil: Die Seiten kommen, aber jede Weiterleitung zeigt auf `http://`
und das Sitzungscookie geht ohne `secure` hinaus.

Beide Angaben wirken auf beiden Wegen; der Stapel reicht sie an die Anwendung durch.

**Ist `SYMFONY_TRUSTED_HOSTS` gesetzt, antwortet der Anschluss auf `127.0.0.1` mit 400.**
Das ist kein Fehler, sondern genau die Wirkung der Angabe: Erreichbar ist die Anwendung dann
allein unter ihrem Namen. Wer weiter über einen Tunnel hineinsehen will, trägt den Namen im
eigenen Rechner in `hosts` ein oder lässt die Angabe leer.

Eine fertige Vorlage für den vorgelagerten Webserver liegt unter
`deploy/nginx/heizmonitor.conf`: Weiterleitung auf HTTPS, die Kopfzeilen, die der Proxy
setzen muss, und eine Obergrenze für hochgeladene Dateien, die zu
`BILLING_DOCUMENT_MAX_BYTES` passt. Ohne diese Obergrenze endet ein großes
Abrechnungsdokument mit einem nackten Fehler des Webservers statt mit einer Meldung der
Anwendung.

### Für die Verbindungen

| Variable | Wofür | Fehlt sie |
|----------|-------|-----------|
| `CONNECTION_TIMEOUT` | Zeitlimit eines einzelnen Aufrufs an eine Anlage, in Sekunden | Der Stapel startet nicht. Das Limit steht in der Umgebung und nicht bei den Einstellungen: Eine Betriebsgrenze muss auch dann gelten, wenn die Datenbank gerade nicht antwortet — und dort liegen die Einstellungen. |

Wie oft wiederholt wird, wie lange dazwischen gewartet wird und nach wie vielen
Fehlschlägen eine Verbindung als gestört gilt, steht dagegen in den Einstellungen der
Anwendung: Das sind Betriebsentscheidungen, die jemand ohne Zugriff auf den Server treffen
können soll.

### Für die Auswertung von Abrechnungen

| Variable | Wofür | Fehlt sie |
|----------|-------|-----------|
| `BILLING_DOCUMENT_MAX_BYTES` | Größte Datei, die angenommen wird, in Byte | Der Stapel startet nicht. |
| `BILLING_DOCUMENT_MAX_PAGES` | Meiste Seiten, die gelesen werden | Der Stapel startet nicht. |
| `BILLING_DOCUMENT_TIMEOUT` | Zeitlimit für das Lesen eines Dokuments, in Sekunden | Der Stapel startet nicht. |
| `BILLING_DOCUMENT_MAX_IMAGE_BYTES` | Größte Aufnahme, die angenommen wird, in Byte | Der Stapel startet nicht. |
| `BILLING_DOCUMENT_RECOGNITION_TIMEOUT` | Zeitlimit für die Texterkennung einer Aufnahme, in Sekunden | Der Stapel startet nicht. |

Alle fünf sind Betriebsgrenzen und stehen deshalb in der Umgebung: Ein übergroßes oder
absichtlich aufgeblähtes Dokument soll abgewiesen werden, nicht die Auswertung binden. Eine
Aufnahme hat eigene Grenzen, weil ein Foto größer ist als ein PDF derselben Abrechnung und
eine Texterkennung ein Vielfaches der Zeit braucht, die das Entpacken eines PDF kostet.
Das Archiv der hochgeladenen Dateien liegt unter `var/billing-documents/` und damit
außerhalb des Webverzeichnisses; wer die Anwendung sichert, sichert es mit.

### Für die Sicherungen

| Variable | Wofür | Fehlt sie |
|----------|-------|-----------|
| `BACKUP_PUBLIC_KEY` | Öffentlicher Schlüssel, für den jede Sicherung verschlossen wird | Die Sicherungen entstehen offen. Das ist eine gültige Betriebsart — der Wert ist leer vorbelegt. |

Das Paar entsteht mit `app:backup:key`. Der geheime Teil geht in eine Datei und nicht auf
den Bildschirm: Was im Terminal steht, steht auch im Verlauf der Sitzung. Diese Datei gehört
anschließend auf einen anderen Rechner — liegt sie neben den Sicherungen, ist das
Verschließen nur noch Zierrat.

### Für den zweiten Faktor und die Passkeys

| Variable | Wofür | Fehlt sie |
|----------|-------|-----------|
| `MAILER_DSN` | Versandweg für den Code per E-Mail | Der Code wird stillschweigend verworfen. |
| `MAILER_FROM` | Absender dieser Nachrichten | Viele Mailserver weisen die Nachricht ab. |
| `WEBAUTHN_RP_ID` | Gastgebername, für den ein Passkey gilt — ohne Schema, ohne Anschluss | Der Stapel startet nicht. Ein falscher Wert wirkt schlimmer: Der Browser bietet vorhandene Passkeys gar nicht erst an. |

## FRITZ!-Einrichtung

Die Anwendung spricht die FRITZ!Box über deren Hausautomations-Schnittstelle an. Dafür
braucht sie ein Konto auf der Box mit dem Recht **Smart Home**:

1. In der Benutzeroberfläche der Box unter *System → FRITZ!Box-Benutzer* ein eigenes Konto
   anlegen, nicht das eigene Verwaltungskonto verwenden.
2. Diesem Konto das Recht *Smart Home* geben. Nur wenn Urlaube als Urlaubszeitraum in der
   Box stehen sollen, kommt *FRITZ!Box Einstellungen* dazu; ohne dieses Recht hält die
   Anwendung den Wert durch Nachsetzen. Weniger Rechte begrenzen den Schaden, falls die
   Zugangsdaten abhandenkommen. Die Abwägung steht in `docs/fritzbox.md`.
3. In der Anwendung unter *Verbindungen* eine Verbindung anlegen: Adresse der Box
   (`http://192.168.178.1` oder `http://fritz.box`), Benutzername und Kennwort.
4. **Verbindung prüfen** drücken. Bei Erfolg nennt die Antwort die Fassung der Firmware und
   die Zahl der gefundenen Geräte.

**Die Box wird nicht ins Internet gestellt.** Läuft die Anwendung auf einem Mietserver,
führt der Weg über einen Tunnel ins Heimnetz. Eine Portfreigabe auf die Box ist keine
Alternative: Sie stellt die Hausautomation ins offene Netz.

Das Anmeldeverfahren ergibt sich aus der Antwort der Box: Neuere Fassungen fordern mit einem
PBKDF2-Muster auf, ältere mit einem MD5-Muster. Beides wird bedient, und es gibt dafür keine
Einstellung; es wäre eine Frage an den Benutzer, die er nicht beantworten kann und die die
Box selbst beantwortet.

## Konsolenbefehle

```bash
php bin/console doctrine:migrations:migrate    # Schema auf Stand bringen
php bin/console doctrine:migrations:status     # Stand des Schemas anzeigen
php bin/console messenger:setup-transports     # Warteschlangentabellen anlegen
php bin/console messenger:consume async        # Warteschlange abarbeiten
php bin/console messenger:failed:show          # fehlgeschlagene Nachrichten ansehen
php bin/console app:devices:sync               # Geräte mit den Anlagen abgleichen
php bin/console app:poll                       # fällige Verbindungen jetzt abfragen
php bin/console app:poll --force               # alle Verbindungen abfragen, auch nicht fällige
php bin/console app:aggregate                  # den Vortag verdichten
php bin/console app:aggregate --from=2026-01-01 --to=2026-01-31   # einen Zeitraum nachrechnen
php bin/console app:measurements:prune --dry-run   # nennen, was abgelaufen ist
php bin/console app:measurements:prune         # abgelaufene Rohdaten löschen
php bin/console app:intervals:rebuild          # Heizintervalle des Vortags neu rechnen
php bin/console app:intervals:rebuild --from=2026-01-01 --to=2026-01-31 --device=3
php bin/console app:weather:fetch                  # den Vortag beim Wetterdienst holen
php bin/console app:weather:fetch --from=2025-01-01 --to=2025-12-31   # ältere Tage nachladen
php bin/console app:forecast:record                # den Zwischenstand der Hochrechnung mitschreiben
php bin/console app:anomaly:scan                   # vollständig auf Auffälligkeiten prüfen
php bin/console app:anomaly:scan --live            # nur die Arten des Minutentakts
php bin/console app:automation:run                 # die Automationen auswerten und ausführen
php bin/console app:backup                         # vollständige Sicherung anlegen
php bin/console app:backup --without-measurements  # schnelle Sicherung ohne die Messreihe
php bin/console app:backup:key geheim.key          # Schlüsselpaar zum Verschließen erzeugen
php bin/console app:restore sicherung.zip          # Sicherung prüfen, zeigen und einspielen
php bin/console app:restore sicherung.zip.verschlossen --key=geheim.key
php bin/console app:purge --confirm                # alle Fachdaten löschen
php bin/console app:demo:install                   # Demo-Bestand anlegen
php bin/console app:demo:remove                    # Demo-Bestand entfernen
php bin/console app:devices:discover 1             # zeigen, was eine Anlage meldet
php bin/console app:billing:import abrechnung.pdf 1   # Abrechnung einlesen
php bin/console app:billing:import abrechnung.pdf 1 --adopt   # und übernehmen
php bin/console app:health                         # Zustand aller Bestandteile
php bin/console app:health --json                  # dasselbe für ein Überwachungswerkzeug
php bin/console asset-map:compile              # Assets für den Betrieb übersetzen
php bin/console cache:clear                    # Zwischenspeicher neu aufbauen
```

Im Docker-Betrieb davor `docker compose exec app` setzen.

**Jeder schreibende Befehl kennt `--dry-run`.** Er rechnet dann wie sonst und schreibt
nichts: Ein Probelauf, der einen zweiten Rechenweg nähme, sagte etwas anderes voraus, als
der Lauf danach tut.

```bash
php bin/console app:aggregate --from=2026-01-01 --dry-run
php bin/console app:devices:sync --dry-run
php bin/console app:intervals:rebuild --dry-run
```

## Betrieb prüfen

```bash
curl -s http://127.0.0.1:8080/health
```

Antwortet der Endpunkt mit `{"status":"ok"}` und dem Status 200, ist die Anwendung
erreichbar und die Datenbank angebunden. Er verrät bewusst nichts darüber hinaus und ist
deshalb ohne Anmeldung abfragbar; genau dafür ist er da.

## Sicherung im Betrieb

Die Anwendung sichert sich selbst: geführt, geprüft und mit Vorschau. Was sie dabei tut,
wofür der Umfang steht und wie der Weg zurück aussieht, steht unter
[Sicherung, Wiederherstellung und Löschung](funktionen.md#sicherung-wiederherstellung-und-löschung).

```bash
php bin/console app:backup --without-measurements   # vor einem Deployment
php bin/console app:restore var/backups/sicherung-voll-2026-09-04-120000.zip
```

Die Archive liegen unter `var/backups/` und damit außerhalb des Webverzeichnisses. Eine
Sicherung, die auf demselben Rechner liegen bleibt, hilft bei einem Plattenschaden nicht:
Sie gehört regelmäßig woandershin — und wenn sie das tut, gehört sie verschlossen.
