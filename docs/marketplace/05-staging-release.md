# Slice 5 — Isolated staging release

Status: **prepared in the repo, not deployed.** There is no staging host or pipeline for FlatXHub/Domlur yet (`docs/GIT-SETUP.md` lists the
test target as "TBD"), and production deploy scripts are environment-specific and not in the repo. Everything below was exercised locally
on SQLite and in the browser tests; see `06-launch-checklist.md` for what that does and does not prove.

**Production stays as it is:** `MARKETPLACE_ENABLED=false`, `MARKETPLACE_BILLING_SIMULATOR=false`, `MARKETPLACE_LIVE_CHECKOUT=false`
(defaults in `api/.env.example`, unchanged). Live checkout cannot be turned on by configuration: no live gateway exists.

## What staging is

A separate copy that shares nothing with production:

| Thing | Staging | Must never be |
|---|---|---|
| Hostname | its own (API + web) | the production hostname |
| Database | its own MySQL 8 database and user | the production database |
| Storage | its own `storage/` (banner images are private files) | shared with production |
| `APP_KEY`, webhook secret | freshly generated | copied from production |
| Mail | a sink (Mailpit/Mailtrap) | a real SMTP relay |
| Payments | marketplace **sandbox** (signed test events); rent: Razorpay **test** keys or blank | live keys |
| Data | fictional demo data only | a copy of production |
| Search engines | `noindex` on the host | indexable |

Templates: `api/.env.staging.example` and `webapp/.env.staging.example`.

## Safeguards in the code

- `BillingController::simulate()` answers 404 whenever `APP_ENV=production`, even if the simulator flag is on.
- `php artisan marketplace:preflight staging|production [--launch]` checks flags, secret length, mail driver, debug off. Exit code 1 on any failure.
  - `production` (default): marketplace, simulator, live checkout all **off**; no sandbox secret.
  - `production --launch`: fails by design until a live gateway is built and reviewed.
- `MarketplaceStagingSeeder` refuses production and refuses to run without `STAGING_DEMO_PASSWORD` (16+ chars). It replaces the well-known
  demo passwords with that one.
- `marketplace:billing:reconcile` (read-only) and `marketplace:launch-report` (read-only) support operations and client sign-off.

## Set-up steps (run on the staging host only)

```bash
cp api/.env.staging.example api/.env        # fill DB, mail sink, secrets; never reuse production values
composer install --no-dev --optimize-autoloader
php artisan key:generate
php artisan migrate --force
STAGING_DEMO_PASSWORD='<16+ chars>' php artisan db:seed --class=MarketplaceStagingSeeder --force
php artisan marketplace:preflight staging    # must print "All checks passed."
# cron: * * * * * cd <api> && php artisan schedule:run   (reminders run hourly from the scheduler)
cd webapp && cp .env.staging.example .env.production.local && npm ci && npm run build
```

Demo logins (password = `STAGING_DEMO_PASSWORD`): staff `mod.demo@`, `support.demo@`, `billing.demo@domlur.test`; vendors
`<state>.vendor@domlur.test` (unpaid, active, expired, renewed, suspended, submitted); customers `customer.nopass@` and
`customer.shopper@domlur.test`. Test payment: sign in, open **/pass**, **Get contact pass**, then use the sandbox buttons
(Simulate pending / failure / payment). Vendors do the same under **/vendor/billing**.

## Verification run (from a clean checkout)

```bash
cd api && php artisan test                              # 288 passed, 9 skipped (MySQL-only race tests)
MARKETPLACE_ENABLED=false php artisan test              # same result with the marketplace off
cd webapp && npm run e2e                                # 21 browser tests on a disposable SQLite sandbox
php artisan marketplace:billing:reconcile --strict      # on staging after a manual test round: should exit 0
php artisan marketplace:launch-report > launch-config.md   # send to the client for approval
```

CI additionally runs the MySQL concurrency job (`api-mysql-concurrency`), which proves the last-unlock race, duplicate payment events and
the new double-click checkout race on InnoDB.
