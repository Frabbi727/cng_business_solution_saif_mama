# CNG Shop

A shop app for CNG sales on kisti, parts, expenses and accounts. Built with Laravel, Livewire, Tailwind and PostgreSQL.

## Set up

You need PHP 8.5, Composer, Node.js and PostgreSQL.

1. Create two databases: `createdb cng_shop` and `createdb cng_shop_test` (the second is for tests).
2. `composer install`, then `npm install`
3. `cp .env.example .env`, then `php artisan key:generate`
4. In `.env`, set `DB_USERNAME`, `DB_PASSWORD`, `OWNER_PHONE` and `OWNER_PASSWORD` (8 or more characters).
5. `php artisan migrate --seed`. This also creates the first owner.
6. `php artisan storage:link`, then `npm run build`

## Start

`composer shop`, then open http://localhost:8000 and log in with the owner's mobile number.

After getting new code: `composer install`, `npm install`, `php artisan migrate` and `npm run build`.

## Useful commands

| Command | What it does |
|---|---|
| `php artisan test --parallel` | Runs all tests |
| `php artisan accounts:check` | Checks that all accounts match |
| `php artisan shop:create-owner` | Adds another owner |

The accounts are also checked on the owner's first visit each day. On a server, run `php artisan schedule:run` every minute for the nightly check.

## Going live

How to put an update on the server is in `docs/DEPLOY.md`.

## Documents

The approved design is in `docs/superpowers/specs/`. The business rules are in `documents/`.
