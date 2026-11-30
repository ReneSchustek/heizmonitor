#!/bin/sh
# Bringt den Zweig "live" aus dem bare repo in den Arbeitsbaum und den Stapel auf Stand.
#
# Aufruf auf dem Zielrechner, ohne Argumente. Abweichende Orte über Umgebungsvariablen:
#   REPO=/workspace/git/heizmonitor-prod.git
#   TREE=/workspace/live/heizmonitor
#
# Jeder Schritt ist wiederholbar. Startet der neue Stand nicht, setzt das Skript die zuvor
# laufenden Abbilder wieder ein und endet mit Fehler — außer der Stand bringt neue
# Migrationen mit: Dann passt der alte Code womöglich nicht mehr zum Schema, und das
# entscheidet ein Mensch.
set -eu

REPO="${REPO:-/workspace/git/heizmonitor-prod.git}"
TREE="${TREE:-/workspace/live/heizmonitor}"
COMPOSE="docker compose --env-file .env.docker"
SERVICES="app worker web"

cd "$TREE"

running=""
old_migrations=""

# Zuerst sichern, dann anfassen. Läuft der Stapel noch nicht, gibt es auch nichts zu
# sichern und nichts zurückzusetzen — dann ist das kein Grund abzubrechen.
if $COMPOSE ps --status running --quiet app | grep -q .; then
    echo "Sicherung anlegen ..."
    $COMPOSE exec -T app php bin/console app:backup --no-interaction
    old_migrations=$($COMPOSE exec -T app ls migrations)

    echo "Laufende Abbilder für den Rückweg merken ..."
    for service in $SERVICES; do
        container=$($COMPOSE ps --quiet "$service")
        image=$(docker inspect --format '{{.Image}}' "$container")
        name=$(docker inspect --format '{{.Config.Image}}' "$container")
        docker tag "$image" "${name%%:*}:rollback"
        running="$running ${name%%:*}"
    done
fi

rollback() {
    echo "Der neue Stand startet nicht." >&2
    $COMPOSE logs --tail=30 app >&2 || true

    if [ -z "$running" ]; then
        echo "Es lief vorher nichts; nichts zurückzusetzen." >&2
        exit 1
    fi

    if [ "$(ls migrations)" != "$old_migrations" ]; then
        echo "Der Stand bringt andere Migrationen mit. Kein selbsttätiger Rückweg." >&2
        echo "Die vorigen Abbilder tragen die Marke 'rollback', die Sicherung liegt unter var/backups." >&2
        exit 1
    fi

    echo "Voriges Abbild wieder einsetzen ..." >&2
    $COMPOSE stop app worker
    for name in $running; do
        docker tag "$name:rollback" "$name:latest"
    done
    # Der Zwischenspeicher stammt schon vom neuen Stand; der alte Code verträgt ihn nicht.
    $COMPOSE run --rm --no-deps -T --entrypoint sh app -c 'rm -rf /app/var/cache/*' < /dev/null
    $COMPOSE up -d --wait --no-build || $COMPOSE up -d --wait --no-build
    echo "Zurückgesetzt auf den vorigen Stand." >&2
    exit 1
}

echo "Stand holen ..."
git --git-dir="$REPO" --work-tree="$TREE" checkout -f live
git --git-dir="$REPO" --work-tree="$TREE" log --oneline -1 live

echo "Abbilder bauen ..."
$COMPOSE build --pull

# Der Einstiegspunkt der Anwendung wandert das Schema selbst und legt die
# Warteschlangentabellen an. Hier bleibt nur, den Stapel auf den neuen Stand zu heben.
echo "Stapel starten ..."
$COMPOSE up -d --wait || rollback

# Ein Arbeiter mit altem Code arbeitet sonst weiter, bis sein Zeitlimit greift.
echo "Arbeiter erneuern ..."
$COMPOSE restart worker

echo "Schema prüfen ..."
$COMPOSE exec -T app php bin/console doctrine:migrations:status

# Der Rückgabewert der Zustandsprüfung darf das Aufspielen nicht nachträglich als
# fehlgeschlagen ausweisen: Eine frische Anlage warnt, solange sie noch nichts gemessen hat.
# Gezeigt wird sie trotzdem — sie ist der erste Blick nach dem Start.
echo "Zustand prüfen ..."
$COMPOSE exec -T app php bin/console app:health || true
