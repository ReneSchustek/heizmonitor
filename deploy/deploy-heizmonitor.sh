#!/bin/sh
# Bringt den Zweig "live" aus dem bare repo in den Arbeitsbaum und den Stapel auf Stand.
#
# Aufruf auf dem Zielrechner, ohne Argumente. Abweichende Orte über Umgebungsvariablen:
#   REPO=/workspace/git/heizmonitor-prod.git
#   TREE=/workspace/live/heizmonitor
#
# Jeder Schritt ist wiederholbar. Bricht einer ab, endet das Skript — ein halb
# aufgespielter Stand ist schlimmer als der alte.
set -eu

REPO="${REPO:-/workspace/git/heizmonitor-prod.git}"
TREE="${TREE:-/workspace/live/heizmonitor}"
COMPOSE="docker compose --env-file .env.docker"

cd "$TREE"

# Zuerst sichern, dann anfassen. Läuft der Stapel noch nicht, gibt es auch nichts zu
# sichern — dann ist das kein Grund abzubrechen.
if $COMPOSE ps --status running --quiet app | grep -q .; then
    echo "Sicherung anlegen ..."
    $COMPOSE exec -T app php bin/console app:backup --no-interaction
fi

echo "Stand holen ..."
git --git-dir="$REPO" --work-tree="$TREE" checkout -f live
git --git-dir="$REPO" --work-tree="$TREE" log --oneline -1 live

echo "Abbilder bauen ..."
$COMPOSE build --pull

# Der Einstiegspunkt der Anwendung wandert das Schema selbst und legt die
# Warteschlangentabellen an. Hier bleibt nur, den Stapel auf den neuen Stand zu heben.
echo "Stapel starten ..."
$COMPOSE up -d --wait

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
