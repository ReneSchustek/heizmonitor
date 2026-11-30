# Heizmonitor

A self-hosted web application for smart radiator thermostats: it keeps a long-term record of
what happens in your rooms, controls the devices, and sets the measured heating behaviour
against your heating cost statement.

**[Deutsche Fassung](README.de.md)**

![Overview with room temperatures, target values and key figures](docs/bilder/overview-light.jpg)

## Why

The FRITZ!Box interface shows how warm it is right now. It does not show how warm it was in
January, how long the bathroom heating actually ran, or whether the consumption on the annual
statement matches what was measured. Heizmonitor closes that gap:

1. **Observe:** fetch readings on a cycle and store them permanently.
2. **Understand:** derive heating intervals, statistics and findings.
3. **Control:** adjust several thermostats at once, with preview, log and undo.
4. **Check:** read in heating cost statements, compare them across years and recalculate them.

## Features

| Area | Scope |
|------|-------|
| Recording | FRITZ! devices through the home automation interface, several installations and properties, polling every 1 to 60 minutes |
| Evaluation | Room charts, heating intervals, free periods with comparison, heating degree days |
| Control | Adjust rooms together, schedules, heating profiles, holidays, automations |
| Billing | Read PDF and photos (Techem, DEW21), review screen, costs, instalments, projection |
| Findings | Anomalies with configurable thresholds, email, webhook, ntfy, Gotify |
| Data | API under `/api/v1`, export as CSV, JSON, Excel and PDF, backups with optional encryption |
| Access | Roles, second factor, passkeys, audit log |
| Interface | German and English, light and dark, usable on phones, no third-party servers |

## Principles

**No invented values.** Only what a device reports is shown. A missing reading stays empty, and
projections are marked as projections everywhere.

**Every number knows its origin.** A reading knows which device delivered it and when. A billing
value names file, page, original wording and corrections.

**Heating activity is not consumption.** The two stand side by side and are never converted into
one another.

## Screenshots

All screenshots come from the demo data that ships with the application: invented readings of an
invented flat. The interface shown is the German one.

![Room chart](docs/bilder/room-history-light.jpg)

![Control with preview](docs/bilder/control-light.jpg)

![Consumption comparison](docs/bilder/comparison-light.jpg)

![Billing review](docs/bilder/review-light.jpg)

<p>
  <img src="docs/bilder/mobile-overview.jpg" alt="Overview on a phone" width="300">
  <img src="docs/bilder/mobile-room.jpg" alt="Room view on a phone" width="300">
</p>

Dark appearance:
[Overview](docs/bilder/overview-dark.jpg) ·
[Room chart](docs/bilder/room-history-dark.jpg) ·
[Control](docs/bilder/control-dark.jpg) ·
[Consumption comparison](docs/bilder/comparison-dark.jpg) ·
[Billing review](docs/bilder/review-dark.jpg)

## Try it

You need Docker with Compose. No FRITZ!Box is required to try it out.

```bash
git clone https://github.com/ReneSchustek/heizmonitor.git
cd heizmonitor
cp .env.example .env.docker
```

Set your own values for `APP_SECRET` and `POSTGRES_PASSWORD` in `.env.docker`, and for a local
trial set `WEBAUTHN_RP_ID=localhost` and `DEFAULT_URI=http://localhost:8080`. Then:

```bash
docker compose --env-file .env.docker up -d --build
docker compose --env-file .env.docker exec app php bin/console app:demo:install
docker compose --env-file .env.docker exec app php bin/console app:user:create me@example.org "My Name" --role=admin
```

The application answers at `http://localhost:8080`. The port is bound to `127.0.0.1` on purpose;
running it on a network needs a reverse proxy with TLS in front.

## Documentation

The documents are written in German; the [glossary](docs/glossar.md) lists every term in both
languages.

[Installation](docs/installation.md) · [FRITZ!Box](docs/fritzbox.md) ·
[First steps](docs/erste-schritte.md) · [Manual](docs/handbuch.md) ·
[Billing](docs/abrechnung.md) · [Methods](docs/verfahren.md) · [Features](docs/funktionen.md) ·
[Reference](docs/referenz.md) · [Operation](docs/betrieb.md) ·
[Data protection](docs/datenschutz.md)

## Limits

- Not a smart home system: it deals with radiator thermostats and related sensors only.
- FRITZ!Box is currently the only integration; others can be added behind an interface.
- The billing part is tailored to German heating cost statements.
- It replaces neither the billing company's statement nor legal advice.
- No cloud service: whoever uses it, runs it.

## Technology

PHP 8.5, Symfony 8.2, PostgreSQL 17 with Doctrine, Twig with AssetMapper and Stimulus, Symfony
Messenger and Scheduler. Checked with PHPUnit, PHPStan (level 8) and PHP CS Fixer; shipped as a
Docker Compose stack. Offline text recognition through Tesseract.

## Contributing

Bug reports, suggestions and pull requests are welcome: see [CONTRIBUTING.md](CONTRIBUTING.md)
and the [code of conduct](CODE_OF_CONDUCT.md). These documents are in German, but issues in
English are read and answered. Please report security vulnerabilities as described in
[SECURITY.md](SECURITY.md), not as an issue.

## Licence

MIT, see [LICENSE](LICENSE).

Bundled third-party components: Roboto Flex and Roboto Mono (SIL Open Font License), icons from
Font Awesome Free 6 (CC BY 4.0), `smalot/pdfparser` (LGPL-3.0).
