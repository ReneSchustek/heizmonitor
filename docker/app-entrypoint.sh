#!/bin/sh
# Startschritt der Anwendung: räumt den Zwischenspeicher, bringt Schema und
# Warteschlangentabellen auf Stand und übergibt dann an den eigentlichen Dienst.
# Jeder Schritt ist wiederholbar — ein Neustart darf nichts kaputt machen.
set -eu

echo "Zwischenspeicher aufbauen ..."
# Er liegt im Datenträger und stammt nach einer Aktualisierung von der vorigen Fassung. Auch
# cache:clear lädt ihn zuerst und scheitert an Klassen, die es nicht mehr gibt.
rm -rf "var/cache/${APP_ENV:-prod}"
php bin/console cache:warmup --no-interaction

echo "Datenbankschema auf Stand bringen ..."
php bin/console doctrine:migrations:migrate --no-interaction --allow-no-migration

echo "Warteschlangentabellen sicherstellen ..."
php bin/console messenger:setup-transports --no-interaction

echo "Start."
exec "$@"
