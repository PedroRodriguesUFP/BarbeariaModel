# Barbearia

A full-stack web application for managing a barbershop with multiple barbers:
service booking, barber scheduling, online payments and subscriptions. Built
with Laravel for the PWLS (Programação Web do lado do Servidor) course project,
University Fernando Pessoa — 2026/27.

## Team

- Pedro Rodrigues — nº 2024114929
- Guilherme Taipa — nº 2024118263

## Features

- **Authentication** — email/password and Google (Socialite); roles: client,
  barber, admin.
- **Services** — managed by the admin (name, price, duration, category).
- **Appointments** — booking, listing, editing and cancellation, validated
  against barber availability, working hours, schedule blocks and public
  holidays.
- **Payments** — Stripe Checkout (card) or cash/manual, recorded with a
  webhook as a safety net for interrupted sessions.
- **Subscriptions** — recurring plans with a quota of included appointments,
  plus bulk booking.
- **Reviews** — clients can review completed appointments.
- **Google Calendar sync** — a barber's confirmed appointments sync to their
  own calendar.
- **REST API (v1)** — token-based, documented in [`docs/api.md`](docs/api.md).
- **Internationalization** — Portuguese and English.

## Tech stack

- Laravel 13, PHP 8.4
- PostgreSQL 16
- Stripe, Google OAuth / Calendar API, Nager.Date (public holidays)
- Docker Compose (FrankenPHP/Caddy + PostgreSQL)
- Pest for testing

## Running locally with Docker

```bash
git clone https://github.com/PedroRodriguesUFP/BarbeariaModel.git
cd BarbeariaModel
cp .env.example .env
php artisan key:generate --show   # paste the result into APP_KEY in .env
docker compose up -d --build
docker compose exec db createdb -U postgres barbearia_test
docker compose exec app php artisan migrate --seed
```

The application runs at `http://localhost:8080`.

## Running locally without Docker

Requires PostgreSQL 16 and PHP 8.4+.

```bash
createdb barbearia
createdb barbearia_test   # used by the automated tests
composer install
cp .env.example .env      # adjust DB_USERNAME / DB_PASSWORD if needed
php artisan key:generate
php artisan migrate --seed
npm install && npm run build
php artisan serve
```

## Environment variables

Every environment-dependent and sensitive value is read from `.env` (never
committed). See `.env.example` for the full list, including database,
session, queue, mail, Google OAuth/Calendar and Stripe settings.

## Background tasks (subscriptions) and Stripe webhook

- Server cron (one line): `* * * * * cd /path/to/app && php artisan schedule:run >> /dev/null 2>&1`.
  Runs `subscriptions:expire` (00:10) and `subscriptions:notify-window` (09:00).
- Stripe webhook endpoint: `POST /api/stripe/webhook`, listening to
  `checkout.session.completed`, `checkout.session.async_payment_succeeded` and
  `checkout.session.expired`.
- Seed the starter plans: `php artisan db:seed --class=SubscriptionPlanSeeder`.

## Testing

Tests run against the `barbearia_test` database (configured in `phpunit.xml`),
never the development database.

```bash
composer test
```

## Demo credentials

Demo credentials for each role (admin, client, barber) are provided in the
technical report submitted separately, not here — both the repository and the
published application are public.

## Deployment

Published application: **https://92-5-13-12.sslip.io**

Production environment: a self-managed Ubuntu VM on Oracle Cloud, running
Docker. Required: Docker, Docker Compose, Git, and ports 80/443 (TCP) open.

```bash
git clone https://github.com/PedroRodriguesUFP/BarbeariaModel.git
cd BarbeariaModel
cp .env.example .env
```

Set in `.env`:

```
APP_ENV=production
APP_DEBUG=false
APP_URL=https://92-5-13-12.sslip.io
SITE_ADDRESS=92-5-13-12.sslip.io
APP_PORT=80
HTTPS_PORT=443
SESSION_SECURE_COOKIE=true
DB_HOST=db
DB_PASSWORD=<strong password>
```

```bash
docker compose build
docker compose run --rm --no-deps app php artisan key:generate --show   # paste into APP_KEY
docker compose up -d
docker compose exec app php artisan migrate --force --seed
```

HTTPS certificates are requested and renewed automatically by Caddy.

---

## Part 2 — Database project (Bases de Dados)

_To be added._ The database coursework (PostgreSQL schema, seed data, queries,
views, roles, triggers and integrity tests) lives under [`BasedeDados/`](BasedeDados/)
and has its own [`README.md`](BasedeDados/README.md).
