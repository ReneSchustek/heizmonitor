#!/bin/sh
# Prüft, ob die Anwendung antwortet — über den Webserver, nicht an ihm vorbei.
#
# Der Gastgebername muss stimmen. Ist SYMFONY_TRUSTED_HOSTS gesetzt, weist Symfony jede
# Anfrage mit einem fremden Namen mit 400 ab — auch die von 127.0.0.1. Der richtige Name
# steht bereits in DEFAULT_URI; er wird hier daraus gelöst, damit niemand zwei Werte
# gleichzuhalten hat.
set -eu

host="$(printf '%s' "${DEFAULT_URI:-http://127.0.0.1}" | sed -e 's|^[a-zA-Z][a-zA-Z0-9+.-]*://||' -e 's|[:/].*$||')"

wget -qO- --header="Host: $host" http://127.0.0.1/health > /dev/null
