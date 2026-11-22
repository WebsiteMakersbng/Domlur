# Deployment, backup/restore and rollback (marketplace)

Scope: the Laravel API (`api/`) and the web build (`webapp/dist`). Production is Hostinger shared hosting, and the deploy scripts are
environment-specific and not in this repository, so the commands below are the **required steps and checks**, not a replacement for
the team's own script. Items marked **confirm** depend on the host layout and must be confirmed before the first real run.
Nothing here has been rehearsed on a staging host (there is none yet).

## Principles

1. Production keeps the marketplace **off**. Deploying this code changes nothing for users until `MARKETPLACE_ENABLED=true` is set.
2. The 15 marketplace migrations only create marketplace tables, add columns to marketplace tables, or add rows to `roles`
   (support and billing staff roles). Property and rent tables (`listings`, `rent_payments`, leases, …) are not altered. Each
   migration has a `down()`.
3. Take a backup first, deploy with the flag off, verify, only then consider switching on.

## Before deploying

- [ ] The commit to ship is on `main` and CI is green on that exact commit (API, MySQL concurrency, webapp, e2e).
- [ ] Database backup taken and **restore-tested** (below). Storage backup taken.
- [ ] `php artisan marketplace:preflight production` passes (all three flags off, no sandbox secret).
- [ ] Maintenance window agreed; the previous release folder/tag is recorded.

## Deploy (flag stays off)

1. Put the app in maintenance mode: `php artisan down --retry=60`.
2. Keep the previous release (folder copy or git tag) so rollback is a switch, not a rebuild. **confirm** the layout
   (`api/public/index.php` assumes `../../../flatxhub_laravel/…` on Hostinger).
3. Upload the release; `composer install --no-dev --optimize-autoloader`.
4. `php artisan migrate --force` (additive; see below for reverting).
5. `php artisan config:cache && php artisan route:cache`.
6. Build and upload the web app with `VITE_MARKETPLACE_ENABLED=false` for production.
7. `php artisan up`.
8. Verify: home page, sign-in, property listing, a property contact reveal, `GET /api/v1/marketplace/billing/plans` answers **404**
   (flag off), `php artisan marketplace:preflight production` passes.
9. Make sure cron runs `php artisan schedule:run` every minute (the existing rent and lease reminders depend on it).

## Backup

- **Database (MySQL):** `mysqldump --single-transaction --routines --triggers --no-tablespaces -u <user> -p <db> | gzip > backup-<stamp>.sql.gz`
  (or the host's backup tool). Keep at least the last 7 daily and one pre-deploy copy, stored off the server.
- **Files:** `storage/app/private/` (banner images and other private uploads) and `storage/app/public/` (public uploads). Copy before every deploy.
- **Secrets:** `.env` is backed up separately in the password manager, never in git.

## Restore (rehearse this on staging before launch)

1. Create an empty database `<db>_restore_test` (never restore over production to "try it").
2. `gunzip -c backup-<stamp>.sql.gz | mysql -u <user> -p <db>_restore_test`.
3. Point a staging copy of the app at it and check: `php artisan migrate:status` matches, `php artisan marketplace:billing:reconcile`
   runs and matches the totals recorded at backup time, a demo customer can sign in.
4. Record how long the restore took (this is your recovery time) and the age of the backup (this is your data-loss window).
5. For a real restore: maintenance mode on, restore, restore `storage/` files from the same time, `php artisan up`, then reconcile.
   Payments received after the backup time are missing from the restored database: compare against the provider's settlement report and
   replay or refund them.

## Rollback

| Situation | Action | Data impact |
|---|---|---|
| Marketplace misbehaves after it was switched on | Set `MARKETPLACE_ENABLED=false`, `php artisan config:clear` (or re-cache). All marketplace routes answer 404; property and rent flows are untouched. | None. Paid windows and orders stay in the database. |
| Bad code release | Switch back to the previous release folder/tag, `php artisan config:cache`. The additive migrations can stay (older code ignores new tables). | None. |
| A migration must be reverted | Only if nothing was paid yet: `php artisan migrate:rollback --step=<n>` (each marketplace migration has a `down()`). **If any order or payment exists, do not roll back: dropping the tables destroys payment records.** Restore from backup into a side database instead and decide with finance. | Destructive. |
| Money taken but access wrong | Do not edit tables by hand. Run `marketplace:billing:reconcile`, then fix through the admin grant/stop actions (audited). | Audited. |

Rolling back the **web** build is independent: redeploy the previous `dist`. With the API flag off the marketplace pages just show nothing.

## Switching the marketplace on in production (not yet possible)

`php artisan marketplace:preflight production --launch` must pass. Today it fails by design: there is no live payment gateway. The
gate stays red until a gateway integration exists, has been reviewed, and `06-launch-checklist.md` has no open blocker.
