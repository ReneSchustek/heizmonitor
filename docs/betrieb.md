# Betrieb

Was eine laufende Installation braucht: einen Arbeiter, der nicht stehen bleibt, Sicherungen,
die woanders liegen, und einen Weg, bei einer Störung die Ursache zu finden statt zu raten.

## Inhalt

- [Der Arbeiter als Dienst](#der-arbeiter-als-dienst)
- [Was von selbst läuft](#was-von-selbst-läuft)
- [Zustand prüfen](#zustand-prüfen)
- [Sicherung](#sicherung)
- [Wiederherstellen](#wiederherstellen)
- [Fehlersuche](#fehlersuche)
- [Ausgesperrt](#ausgesperrt)
- [Konsolenbefehle](#konsolenbefehle)

## Der Arbeiter als Dienst

**Ohne laufenden Verbraucher misst die Anwendung nicht.** Er trägt den Takt: Jede Minute
sieht er nach, welche Verbindung fällig ist, und arbeitet die Warteschlange ab.

Im Docker-Stapel ist er der Dienst `worker` und startet mit. Ohne Docker gehört er unter eine
Prozessverwaltung — hier als `systemd`-Einheit:

```ini
# /etc/systemd/system/heizmonitor-worker.service
[Unit]
Description=Heizmonitor – Warteschlange
After=network.target postgresql.service

[Service]
Type=simple
User=www-data
WorkingDirectory=/var/www/heizmonitor
ExecStart=/usr/bin/php bin/console messenger:consume async scheduler_polling --time-limit=3600 --memory-limit=128M
Restart=always
RestartSec=5

[Install]
WantedBy=multi-user.target
```

```bash
systemctl enable --now heizmonitor-worker
systemctl status heizmonitor-worker
```

**Die Begrenzungen sind Absicht**, und `Restart=always` gehört dazu: Der Arbeiter endet nach
einer Stunde oder bei 128 MB von selbst und wird neu gestartet. Ein Prozess, der sich
festgefahren hat, steht so nicht still, bis es jemandem auffällt.

**Nach jeder Aktualisierung neu starten** — er hält den alten Programmstand im Speicher, bis
er endet.

## Was von selbst läuft

| Aufgabe | Takt | Von Hand |
|---------|------|----------|
| Verbindungen abfragen | jede Minute prüfen, je Verbindung nach ihrem Intervall | `app:poll` |
| Verdichtung des Vortags | nachts | `app:aggregate` |
| Heizintervalle | nach der Verdichtung | `app:intervals:rebuild` |
| Wetter des Vortags | täglich | `app:weather:fetch` |
| Auffälligkeiten | im Minutentakt die schnellen Arten, nachts vollständig | `app:anomaly:scan` |
| Automationen | nach jedem Messlauf | `app:automation:run` |
| Zwischenstand der Hochrechnung | täglich | `app:forecast:record` |
| Abgelaufene Rohdaten löschen | täglich | `app:measurements:prune` |

Alles davon läuft im Arbeiter. Steht er, steht alles.

## Zustand prüfen

```bash
php bin/console app:health
```

Elf Prüfungen — Datenbank, Verbindungen, Erfassung, Verdichtung, Warteschlange, Steuerung,
Benachrichtigung, Sicherung, Platte, Sprachdaten, Texterkennung — mit Wert und Hinweis. Der Rückgabewert ist **0** bei
grün, **1** bei einer Warnung, **2** bei einem Fehler.

Für eine Überwachung:

```bash
php bin/console app:health --json
curl -s http://127.0.0.1:8080/health          # {"status":"ok"}, ohne Anmeldung
```

**Der offene Endpunkt bleibt wortkarg** — kein Fassungsstand, kein Pfad, kein
Konfigurationswert. Die ausführliche Auskunft steht hinter der Anmeldung unter **Betrieb**
und als `/betrieb/zustand.json`.

## Sicherung

```bash
php bin/console app:backup                         # vollständig
php bin/console app:backup --without-measurements  # schnell, vor einer Aktualisierung
```

Die Archive liegen unter `var/backups/`, außerhalb des Webverzeichnisses.

**Eine Sicherung, die auf demselben Rechner liegen bleibt, hilft bei einem Plattenschaden
nicht.** Sie gehört regelmäßig woandershin — und wenn sie das tut, gehört sie verschlossen:

```bash
php bin/console app:backup:key geheim.key    # einmalig ein Schlüsselpaar erzeugen
```

Der Befehl schreibt den geheimen Schlüssel in die genannte Datei und nennt den öffentlichen.
Dieser gehört als `BACKUP_PUBLIC_KEY` in die Umgebung der Anwendung. **Ist er hinterlegt,
verlässt jede Sicherung die Anwendung verschlossen** — ohne weitere Angabe beim Sichern.

Den geheimen Schlüssel **nicht** neben die Sicherungen legen. Ohne ihn ist ein verschlossenes
Archiv nicht mehr zu öffnen — auch nicht von Ihnen. Beim Einspielen wird er mitgegeben:

```bash
php bin/console app:restore sicherung.zip.verschlossen --key=geheim.key
```

Ein Vorschlag für einen nächtlichen Lauf:

```cron
30 3 * * * cd /var/www/heizmonitor && php bin/console app:backup
40 3 * * * rsync -a /var/www/heizmonitor/var/backups/ sicherung@anderer-rechner:/sicherungen/heizmonitor/
```

## Wiederherstellen

```bash
php bin/console app:restore var/backups/sicherung-voll-2026-09-04-120000.zip
```

Der Befehl **prüft und zeigt zuerst**: Fassung, Schemastand, Umfang und Alter des Archivs.
Erst danach fragt er, ob eingespielt werden soll.

Ein Archiv aus einer **neueren** Fassung wird nicht eingespielt. Ein **älteres** ersetzt den
gesamten Bestand durch seinen Stand; danach bringt dieser Befehl das Schema nach:

```bash
php bin/console doctrine:migrations:migrate --no-interaction
```

## Fehlersuche

**Der erste Griff ist immer `app:health`.** Er sagt, welcher Bereich klemmt.

| Befund | Nächster Schritt |
|--------|------------------|
| Erfassung kritisch | Läuft der Arbeiter? `systemctl status heizmonitor-worker` bzw. `docker compose ps worker` |
| Warteschlange staut sich | `php bin/console messenger:failed:show` — was ist fehlgeschlagen und warum |
| Verbindung gestört | Unter *Verbindungen* die Ursache ansehen und nach dem Beheben **freigeben** |
| Verdichtung überfällig | `php bin/console app:aggregate --from=<tag>` für die fehlenden Tage |
| Platte knapp | `php bin/console app:measurements:prune --dry-run` nennt, was abgelaufen ist |

Die Protokolle liegen unter `var/log/`: `app.log` mit den Meldungen der Anwendung (auch
fehlgeschlagene Anmeldungen, Sicherung, Ausgabe und Versand), `prod.log` mit den Fehlern samt
Vorgeschichte, dazu eigene Dateien für
Abfrage und Steuerung.
Im Docker-Betrieb: `docker compose logs -f worker`.

**Teilfehler werden als Teilfehler gemeldet.** „4 erfolgreich, 1 fehlgeschlagen" — nie eine
pauschale Erfolgsmeldung. Wenn also irgendwo eine Zahl steht, ist sie gemeint.

## Ausgesperrt

Kein Zugang mehr? Es gibt keinen Weg über die Oberfläche — das ist Absicht.

```bash
php bin/console app:user:create neu@example.org "Name"       # neues Verwaltungskonto
php bin/console app:user:promote ich@example.org admin        # Rolle ändern
php bin/console app:user:password ich@example.org             # Kennwort neu setzen
php bin/console app:user:2fa:disable ich@example.org          # zweiten Faktor abschalten
php bin/console app:user:disable alt@example.org              # Konto sperren
php bin/console app:user:delete alt@example.org               # Konto endgültig löschen
```

**Kennwort vergessen?** `app:user:password` fragt das neue Kennwort verdeckt und zweimal ab
und prüft dieselbe Mindestlänge wie das Profil. Bestehende Sitzungen des Kontos enden beim
nächsten Aufruf. Das Kennwort ist nie ein Argument — es stünde sonst in der Shell-Historie;
für ein Skript lässt es sich über eine Leitung hereinreichen. Ein gesperrtes Konto bleibt
gesperrt, und der Befehl sagt das dazu. Im Protokoll steht der Anlass, nie das Kennwort.

**Eine Sperre gilt sofort.** Nach `app:user:disable` endet eine laufende Sitzung beim
nächsten Aufruf, nicht erst bei der nächsten Anmeldung.

Wer auf die Konsole kommt, hat ohnehin Zugriff auf die Datenbank; ein zusätzlicher Weg über
das Netz wäre nur eine zusätzliche Angriffsfläche.

## Konsolenbefehle

Die vollständige Liste steht in der [Referenz](referenz.md#konsolenbefehle). Im Docker-Betrieb
gehört `docker compose exec app` davor.

**Jeder schreibende Befehl kennt `--dry-run`.** Er rechnet dann wie sonst und schreibt
nichts — über denselben Rechenweg, der danach auch ausführt. Ein Probelauf mit eigenem
Rechenweg sagte etwas anderes voraus, als der Lauf danach tut.

**Die Ausgabe folgt der Sprache der Installation.** Die Konsole hat keinen angemeldeten
Benutzer; sie nimmt deshalb, was unter **Einstellungen → Allgemein** als Sprache steht —
dieselbe, die ein neues Konto bekommt. Antwortet die Datenbank nicht, bleibt es bei der
Vorgabe und der Befehl läuft trotzdem: Genau dann ist `app:health` am wichtigsten.

**Was eine Maschine liest, ändert sich nicht.** `app:health --json` gibt weiter JSON aus,
und die Rückgabewerte bleiben, wie sie sind — 0 grün, 1 Warnung, 2 Fehler. Ein Skript, das
darauf hört, überlebt einen Sprachwechsel; eines, das auf den Wortlaut der Ausgabe hört,
nicht.
