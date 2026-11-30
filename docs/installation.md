# Installation

Zwei Wege führen zu einer laufenden Anwendung: mit Docker und ohne. **Mit Docker geht es in
etwa zehn Minuten**, und dieser Weg ist der empfohlene — er bringt PHP, PostgreSQL, den
Webserver und den Arbeiter für die Warteschlange in der geprüften Zusammenstellung mit.

Am Ende dieser Anleitung läuft die Anwendung, es gibt ein Verwaltungskonto, und die
Betriebsübersicht meldet grün. Wie es danach weitergeht, steht in
[Erste Schritte](erste-schritte.md).

## Inhalt

- [Voraussetzungen](#voraussetzungen)
- [Mit Docker](#mit-docker)
- [Ohne Docker](#ohne-docker)
- [Das erste Konto](#das-erste-konto)
- [Läuft es?](#läuft-es)
- [Wenn etwas nicht stimmt](#wenn-etwas-nicht-stimmt)
- [Aktualisieren](#aktualisieren)

## Voraussetzungen

**Mit Docker** genügt Docker samt Compose-Erweiterung.

**Ohne Docker:**

| Bestandteil | Anforderung |
|-------------|-------------|
| PHP | 8.5 mit `bcmath`, `ctype`, `iconv`, `intl`, `pcntl`, `pdo_pgsql`, `zip` |
| PostgreSQL | 17 |
| Composer | 2 |
| Webserver | beliebig, Dokumentenwurzel ist `public/` |
| `pg_dump` und `psql` | in der Fassung der Datenbank — für Sicherung und Wiederherstellung |
| Tesseract mit deutschem Sprachpaket | nur für abfotografierte Abrechnungen; ohne sie läuft alles andere |

Das Docker-Abbild bringt beides mit. Auf Debian oder Ubuntu ohne Docker:
`apt-get install postgresql-client-17 tesseract-ocr tesseract-ocr-deu`. Ob die Texterkennung
vorliegt, sagt die Betriebsseite unter *Überwachung → Betrieb* — und `app:health` in der
Konsole.

Dazu Netzzugang zur FRITZ!Box — im selben Heimnetz oder über einen Tunnel. Wie das aussieht,
steht in [Die FRITZ!Box einrichten](fritzbox.md).

## Mit Docker

```bash
git clone <repository> heizmonitor
cd heizmonitor
cp .env.example .env.docker
```

**Vor dem Start zwei Werte eintragen** in `.env.docker`:

| Wert | Wofür |
|------|-------|
| `APP_SECRET` | Sitzungen und Formularschutz. Ein zufälliger Wert, mindestens 32 Zeichen: `openssl rand -hex 32` |
| `POSTGRES_PASSWORD` | Kennwort der Datenbank. Wird nur im Stapel verwendet. |

Dann:

```bash
docker compose --env-file .env.docker up -d --build
```

Der erste Lauf baut die Bilder und dauert einige Minuten. Danach antwortet die Anwendung
unter `http://127.0.0.1:8080`.

**Der Anschluss ist bewusst nur an `127.0.0.1` gebunden.** Auf einem entfernten Server
erreichen Sie die Oberfläche über einen Tunnel:

```bash
ssh -N -L 8080:127.0.0.1:8080 benutzer@server
```

Wer die Anwendung öffentlich stellen will, setzt einen eigenen Reverse Proxy mit TLS davor
und ändert die Bindung erst dann. **Ein direkt geöffneter Anschluss ohne TLS ist keine
unterstützte Betriebsart** — über die Anmeldung liefe dann ein Kennwort im Klartext durch
das Netz.

Eine fertige nginx-Vorlage dafür liegt unter `deploy/nginx/heizmonitor.conf`. Stehen auf
dem Rechner schon Seiten, die in `listen` eine feste Adresse nennen, muss diese Seite
dieselbe Adresse nennen — sonst antwortet der Vorgabeserver der anderen Gruppe mit dessen
Zertifikat. Zusammen mit
ihr gehören zwei Werte in `.env.docker`, sonst hält die Anwendung jede Anfrage für
unverschlüsselt:

```
SYMFONY_TRUSTED_PROXIES=private_ranges
SYMFONY_TRUSTED_HOSTS=^heizmonitor\.example\.org$
```

`private_ranges` und nicht `127.0.0.1`: Die Anwendung läuft im Container und sieht nicht den
Proxy, sondern das Tor des Docker-Netzes. Mit `127.0.0.1` bleibt alles scheinbar heil — die
Seiten kommen, aber jede Weiterleitung zeigt auf `http://` und das Sitzungscookie geht ohne
`secure` hinaus.

**Ist `SYMFONY_TRUSTED_HOSTS` gesetzt, antwortet der Anschluss auf `127.0.0.1` mit 400.**
Das ist kein Fehler, sondern genau die Wirkung der Angabe: Erreichbar ist die Anwendung dann
allein unter ihrem Namen. Wer weiter über einen Tunnel hineinsehen will, trägt den Namen im
eigenen Rechner in `hosts` ein oder lässt die Angabe leer.

Der Stapel besteht aus vier Diensten: Anwendung (PHP-FPM), Datenbank, Webserver und einem
Arbeiter für die Warteschlange. Schema und Warteschlangentabellen legt die Anwendung beim
Start selbst an; der Schritt ist wiederholbar und bei jedem Neustart harmlos.

Was die Anwendung selbst ablegt, liegt auf zwei Datenträgern und überlebt jeden Neubau der
Abbilder: `db_data` trägt die Datenbank, `app_var` die Abrechnungsdokumente, Ausleitungen,
Sicherungen und das Protokoll. **Wer die Abbilder ohne sie neu baut, verliert die
hochgeladenen Abrechnungen** — sie liegen im Dateisystem, nicht in der Datenbank.

## Ohne Docker

```bash
git clone <repository> heizmonitor
cd heizmonitor
composer install --no-dev --optimize-autoloader
cp .env.example .env.local
```

In `.env.local` mindestens `APP_SECRET` und `DATABASE_URL` setzen, dann:

```bash
php bin/console doctrine:database:create --if-not-exists
php bin/console doctrine:migrations:migrate --no-interaction
php bin/console messenger:setup-transports
php bin/console asset-map:compile
```

Der Webserver bekommt `public/` als Dokumentenwurzel.

### Der Arbeiter gehört unter eine Prozessverwaltung

```bash
php bin/console messenger:consume async scheduler_polling --time-limit=3600 --memory-limit=128M
```

Die Begrenzung ist Absicht: Ein Arbeiter, der sich festgefahren hat, endet von selbst und
wird neu gestartet, statt still stehen zu bleiben. Eine fertige `systemd`-Einheit steht in
[Betrieb](betrieb.md#der-arbeiter-als-dienst).

**Ohne `scheduler_polling` entstehen keine Messwerte.** Dieser Verbraucher trägt den Takt: Er
stößt jede Minute an, nach fälligen Verbindungen zu sehen. Das ist der häufigste Grund
dafür, dass eine frische Installation nichts aufzeichnet.

## Das erste Konto

Die Anwendung bietet dafür **bewusst keine Seite** an: Ein offener Einrichtungsassistent im
Netz gehört dem, der die Adresse zuerst aufruft.

```bash
# mit Docker
docker compose exec app php bin/console app:user:create ich@example.org "Mein Name"

# ohne Docker
php bin/console app:user:create ich@example.org "Mein Name"
```

Der Befehl fragt anschließend nach einem Kennwort; die Eingabe bleibt unsichtbar. Die Rolle
ist ohne weitere Angabe `admin`.

Danach unter `http://127.0.0.1:8080/anmelden` anmelden. Ein zweiter Faktor und Passkeys
lassen sich im Profil einrichten — empfohlen, sobald die Anwendung von außen erreichbar ist.

## Läuft es?

Drei Prüfungen, in dieser Reihenfolge:

```bash
docker compose exec app php bin/console app:health
```

Die Ausgabe nennt Datenbank, Verbindungen, Erfassung, Verdichtung, Warteschlange, Steuerung,
Benachrichtigung, Sicherung und Platte. Der Rückgabewert ist 0 bei grün, 1 bei einer Warnung
und 2 bei einem Fehler — damit lässt sich der Befehl in eine Überwachung hängen.

In der Oberfläche zeigt **Betrieb** dieselben Prüfungen. Der Endpunkt `/health` antwortet
ohne Anmeldung und sagt nur `ok` oder nicht — er verrät weder Fassung noch Pfade.

Dass eine frische Installation bei **Erfassung** rot meldet, ist richtig: Es ist noch keine
Verbindung eingerichtet.

## Wenn etwas nicht stimmt

| Beobachtung | Ursache und Abhilfe |
|-------------|---------------------|
| Die Seite lädt nicht | Läuft der Stapel? `docker compose ps`. Der Webserver hört nur auf `127.0.0.1:8080`. |
| „Es sind noch keine Messwerte da" bleibt stehen | Der Verbraucher läuft nicht. `docker compose logs worker`, ohne Docker die Prozessverwaltung prüfen. |
| Anmeldung schlägt fehl, obwohl das Kennwort stimmt | Nach zu vielen Fehlversuchen greift die Begrenzung. Sie löst sich nach einigen Minuten von selbst; `app:user:disable` und erneutes Anlegen ist **nicht** nötig. |
| „Datenbank nicht erreichbar" | Bei Docker: Der Datenbankdienst braucht beim ersten Start länger als die Anwendung. Einmal `docker compose restart app`. |
| Die Oberfläche ist da, aber ohne Gestaltung | `php bin/console asset-map:compile` wurde ausgelassen (nur ohne Docker nötig). |

Zum Aussperren siehe [Betrieb](betrieb.md#ausgesperrt).

## Aktualisieren

```bash
git pull
docker compose --env-file .env.docker up -d --build
```

Die Anwendung führt fehlende Migrationen beim Start selbst aus. **Vor einer Aktualisierung
gehört eine Sicherung angelegt** — wie, steht in [Betrieb](betrieb.md#sicherung).

Ohne Docker:

```bash
git pull
rm -rf var/cache/prod        # der alte Zwischenspeicher verträgt den neuen Code nicht
composer install --no-dev --optimize-autoloader
php bin/console doctrine:migrations:migrate --no-interaction
php bin/console asset-map:compile
php bin/console cache:warmup
```

Danach den Arbeiter neu starten — er hält den alten Programmstand im Speicher, bis er endet.
