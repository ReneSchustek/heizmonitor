#!/bin/sh
# Prüft, ob eine laufende Installation die Aktualisierung übersteht. Eine Neuinstallation
# zeigt das nicht: Erst hier treffen neuer Code, alter Datenträger und gefüllte Datenbank
# aufeinander.
#
# Aufruf: sh deploy/probe-upgrade.sh <Ordner der alten Fassung> <Ordner der neuen Fassung>
# PROBE_PORT wählt den örtlichen Anschluss (Vorgabe 8095).
set -eu

old=$(cd "$1" && pwd)
new=$(cd "$2" && pwd)
port="${PROBE_PORT:-8095}"
work=$(mktemp -d)

random() {
    head -c 24 /dev/urandom | od -An -tx1 | tr -d ' \n'
}

# Einmalwerte nur für diesen Lauf, lesbar nur für den Aufrufer.
(
    umask 077
    printf 'APP_SECRET=%s\nPOSTGRES_PASSWORD=%s\nWEBAUTHN_RP_ID=localhost\nHTTP_PORT=%s\nDEFAULT_URI=http://localhost:%s\n' \
        "$(random)" "$(random)" "$port" "$port" > "$work/env"
)

# Gleicher Projektname für beide Fassungen: So erbt die neue die Datenträger der alten.
compose() {
    directory=$1
    shift
    docker compose -p heizmonitor-probe --project-directory "$directory" -f "$directory/compose.yaml" \
        --env-file "$work/env" "$@" < /dev/null
}

cleanup() {
    compose "$new" down -v --rmi local > /dev/null 2>&1 || true
    rm -rf "$work"
}
trap cleanup EXIT

fail() {
    compose "$new" logs --tail=40 app || true
    echo "FEHLGESCHLAGEN: $1"
    exit 1
}

echo "Alte Fassung starten ..."
compose "$old" build --quiet
# Ältere Fassungen fangen sich beim allerersten Start erst im zweiten Anlauf.
compose "$old" up -d --wait || compose "$old" up -d --wait
password=$(random)
printf '%s\n%s\n' "$password" "$password" | docker compose -p heizmonitor-probe --project-directory "$old" \
    -f "$old/compose.yaml" --env-file "$work/env" exec -T app \
    php bin/console app:user:create probe@example.org Probe --role=admin > /dev/null

echo "Auf die neue Fassung aktualisieren ..."
compose "$new" build --quiet
compose "$new" up -d --wait || fail "Der neue Stand startet nicht."
compose "$new" restart worker

page=$(curl -s -o /dev/null -w '%{http_code}' "http://127.0.0.1:$port/anmelden")
[ "$page" = "200" ] || fail "Die Anmeldeseite antwortet mit $page."
compose "$new" exec -T app php bin/console doctrine:migrations:status > /dev/null || fail "Das Schema ist nicht lesbar."

echo "Aktualisierung bestanden."
