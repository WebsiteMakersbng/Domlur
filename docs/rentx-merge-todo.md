# RentHub360: live/test merge status

All 34 files that changed on both sides are resolved (see git log). Still to verify on the test site after the first deploy:
- Live pages that call the hardened API (messages, interests, coupon) must send a token; admin.php already does via rhAuthFetch.
- Header has no "Earn & Refer" menu item (live has none).
- internal/crm/config/config.php APP_URL still points at test.renthub360.in; move it to an environment variable before promoting to main.

## Pre-live checklist (before running toolsdeploy-live.ps1 for renthub360)

Reaching live from dev/renthub360 (diff against main = what changes):
- Ads: new `api/v2/routes/ads.php` API, `ad_leads` hardening and the admin "Ads" tab (test-only today).
- API hardening: `getBearerToken` no longer takes `?token=` (only invoice downloads); `interests.php` admin-only; `users.php` role hierarchy and PM-creates-tenant; no default `admin123` password.
- Check live's MySQL accepts them: the new code creates missing columns/tables lazily (`ensureProfileColumns`, `rhRefEnsureSchema`, ads tables); take a DB backup first.
- Run on the test site: admin tabs, tenant + PM + owner login, post property, PG pages, referral pages.
- `.sql` migration files exist only on the servers (not in git, and excluded from deploys). Review and add the schema ones to git before relying on them.
- Deploys do NOT use rsync --delete: admins upload images and files straight to the server, and a mirror-delete would wipe them. Files removed in git must be removed on the server by hand.
- Server-only files never overwritten by deploys: `.env`, `config.local.php`, `*.sqlite`, `*.db`, `*.sql`, `storage/`, `uploads/`.

- 2026-10-24: deploy keys rotated to gh-deploy-test / gh-deploy-live (separate from the personal key).
- Dockerfile: dev/renthub360 carries the test Dockerfile (adds PHP GD for ad image crop); the live Dockerfile has no GD yet. The live deploy rebuilds the container with it, so confirm the image builds first.
