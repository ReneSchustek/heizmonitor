# syntax=docker/dockerfile:1

# Gemeinsame Grundlage für Anwendung und Arbeiter. Dieselben Fassungen wie die
# Entwicklungsumgebung: PHP 8.5, PostgreSQL 17.
FROM php:8.5-fpm-alpine AS base
# Das Grundabbild erscheint seltener als die Sicherheitskorrekturen von Alpine.
RUN apk upgrade --no-cache

# OPcache fehlt in der Liste mit Absicht: In PHP 8.5 ist sie fest in den Übersetzer
# eingebaut. Ein Übersetzungsversuch erzeugt kein Modul und bricht den Bau mit einer
# irreführenden Meldung über ein fehlendes Modulverzeichnis ab. Eingestellt wird sie
# über docker/php/app.ini.
# postgresql17-client bringt pg_dump und psql mit. Ohne beide kann die Anwendung weder
# sichern noch wiederherstellen — und das fällt erst auf, wenn eine Sicherung gebraucht wird.
# Die Fassung muss zur Datenbank passen: Ein älterer pg_dump verweigert einen neueren Server.
# icu-data-full gehört dazu: `icu-libs` bringt allein `icu-data-en` mit. Ohne die vollen
# Daten fällt nichts aus — es wird nur still falsch: „Sep 6, 2026" statt „06.09.2026" und
# „1,234.5" statt „1.234,5", in jeder Auswertung und in jedem Export.
# tesseract-ocr liest abfotografierte Abrechnungen. Ohne das deutsche Sprachpaket erkennt
# es zwar Zeichen, aber keine deutschen Wörter — und „Abrechnungszeitraum" ist genau das
# Wort, an dem der Auswerter den Zeitraum findet. Wer nur PDF einliest, braucht beides nie;
# die Betriebsseite meldet deshalb ein Fehlen als Warnung und nicht als Ausfall.
RUN apk add --no-cache icu-libs icu-data-full libpq libzip postgresql17-client \
    tesseract-ocr tesseract-ocr-data-deu \
    && apk add --no-cache --virtual .build-deps $PHPIZE_DEPS icu-dev postgresql-dev libzip-dev \
    && docker-php-ext-install -j"$(nproc)" bcmath intl pcntl zip pdo_pgsql \
    && apk del .build-deps

COPY docker/php/app.ini /usr/local/etc/php/conf.d/zz-app.ini
COPY docker/php/pool.conf /usr/local/etc/php-fpm.d/zz-app.conf

# Der Dienst läuft ohnehin als "app". Die Benutzerangaben der Vorgabekonfiguration greifen
# nur, wenn er als root startet — sonst meldet er sie bei jedem Start als Hinweis.
RUN sed -i '/^user = /d; /^group = /d' /usr/local/etc/php-fpm.d/www.conf

WORKDIR /app

# Der Benutzer bekommt eine feste Kennnummer, damit ein eingehängter Datenträger auf jedem
# Wirtssystem dieselben Besitzrechte trägt.
RUN addgroup -g 1000 app && adduser -u 1000 -G app -s /bin/sh -D app

# --------------------------------------------------------------------------------------
# Abhängigkeiten und übersetzte Assets
# --------------------------------------------------------------------------------------
FROM base AS build

COPY --from=composer:2 /usr/bin/composer /usr/local/bin/composer
ENV COMPOSER_ALLOW_SUPERUSER=1

COPY composer.json composer.lock symfony.lock ./
RUN composer install --no-dev --no-scripts --no-autoloader --prefer-dist --no-progress

COPY . .

RUN composer dump-autoload --no-dev --optimize --classmap-authoritative \
    && { APP_ENV=prod APP_SECRET=build-only php bin/console importmap:install \
        || { sleep 15; APP_ENV=prod APP_SECRET=build-only php bin/console importmap:install; } \
        || { sleep 45; APP_ENV=prod APP_SECRET=build-only php bin/console importmap:install; }; } \
    && APP_ENV=prod APP_SECRET=build-only php bin/console asset-map:compile \
    && rm -rf var/cache/* var/log/*

# --------------------------------------------------------------------------------------
# Anwendung: PHP-FPM, läuft als "app", nicht als root
# --------------------------------------------------------------------------------------
FROM base AS app

COPY --from=build --chown=app:app /app /app
COPY --chown=app:app docker/app-entrypoint.sh /usr/local/bin/app-entrypoint.sh
RUN chmod +x /usr/local/bin/app-entrypoint.sh

USER app

EXPOSE 9000
CMD ["php-fpm", "-F"]

# --------------------------------------------------------------------------------------
# Webserver: liefert die statischen Dateien und reicht PHP an die Anwendung weiter
# --------------------------------------------------------------------------------------
FROM nginx:alpine AS web
# Das Grundabbild erscheint seltener als die Sicherheitskorrekturen von Alpine.
RUN apk upgrade --no-cache

COPY docker/nginx/default.conf /etc/nginx/conf.d/default.conf
COPY docker/nginx/healthcheck.sh /usr/local/bin/healthcheck.sh
RUN chmod +x /usr/local/bin/healthcheck.sh
COPY --from=build /app/public /app/public

EXPOSE 80
