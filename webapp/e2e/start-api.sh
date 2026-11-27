#!/usr/bin/env bash
# Starts a DISPOSABLE sandbox API for the browser tests: fresh SQLite file, fictional seed data, marketplace + payment
# simulator ON for this process only (the repository defaults stay off). Never point this at a real database.
set -euo pipefail
cd "$(dirname "$0")/../../api"
DB="${E2E_DB:-/tmp/domlur-e2e.sqlite}"
export E2E_TOKENS_FILE="${E2E_TOKENS_FILE:-/tmp/domlur-e2e-tokens.json}"
rm -f "$DB" && touch "$DB"
export APP_ENV=local APP_DEBUG=false DB_CONNECTION=sqlite DB_DATABASE="$DB" CACHE_STORE=file SESSION_DRIVER=array QUEUE_CONNECTION=sync MAIL_MAILER=log
# SQLite has no row locks, so the app's lockForUpdate() serialisation is a no-op here. Without these, parallel writers hit
# "database is locked" (HTTP 500) instead of queueing: IMMEDIATE takes the write lock up front and the timeout makes losers wait.
export DB_TRANSACTION_MODE=IMMEDIATE DB_BUSY_TIMEOUT=10000 DB_JOURNAL_MODE=WAL
export MARKETPLACE_ENABLED=true MARKETPLACE_BILLING_SIMULATOR=true MARKETPLACE_BILLING_WEBHOOK_SECRET=e2e-secret MARKETPLACE_LIVE_CHECKOUT=false
[ -f .env ] || cp .env.example .env
php artisan key:generate --force >/dev/null
php artisan cache:clear >/dev/null   # throttle counters live in the cache; start every run clean
php artisan migrate:fresh --force >/dev/null
php artisan db:seed --class=E2eMarketplaceSeeder --force >/dev/null
# The suite drives every public page from one IP far faster than a visitor would, so the per-minute directory limit is
# raised for this throwaway process only. MarketplaceThrottleIsolationTest covers the limit itself.
export MARKETPLACE_PUBLIC_PER_MINUTE=2000
# Likewise for the sign-in limit (see the router script).
export E2E_SEPARATE_LOGINS=1
export PHP_CLI_SERVER_WORKERS=4
exec php -S 127.0.0.1:8000 tests/Support/e2e_server.php
