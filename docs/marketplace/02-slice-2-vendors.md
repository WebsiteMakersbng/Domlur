# Slice 2 — Vendors, vendor portal, review queues, staff permissions

Branch `feat/marketplace-vendors` (draft PR #2, targeting `main`). Slice 1 (PR #1) has already merged, so this branch contains slice 2 only. Everything is behind the same flag as slice 1 (`MARKETPLACE_ENABLED` / `VITE_MARKETPLACE_ENABLED`, default **off**): with it off every new route answers 404, `/vendor` is a 404 page, and the homepage and admin area look exactly as before.

Additive only: 6 migrations, no existing table is altered except 5 new nullable columns on `catalog_listings` (slice 1's table). The sixth migration adds two nullable columns (`pending_profile`, `pending_profile_at`) to `vendors`. Property listings, property contact reveal, leads and rent payments are untouched.

## Staff permissions (separate by design)

Defined in `config/permissions.php`; enforced by the `permission:` route middleware (`EnsurePermission`) **and** mirrored in the UI from `permissions` on `GET /me`. The legacy `admin` middleware (super_admin + moderator) is unchanged and still guards the old property admin.

| Permission | super_admin | moderator | support | billing |
|---|:-:|:-:|:-:|:-:|
| `marketplace.categories.manage` (slice 1 API) | ✔ | | | |
| `marketplace.vendors.view` (list/details, **no contact**) | ✔ | ✔ | ✔ | ✔ |
| `marketplace.vendors.review` (verify / reject; sees private contact) | ✔ | ✔ | | |
| `marketplace.vendors.suspend` (preview, suspend, reinstate) | ✔ | ✔ | | |
| `marketplace.content.review` (approve / reject listings, revisions, banners) | ✔ | ✔ | | |
| `marketplace.content.stop` (take live listings / banners down) | ✔ | ✔ | | |
| `marketplace.reports.handle` (customer reports — arrive later) | ✔ | | ✔ | |
| `marketplace.billing.view` (plan history) | ✔ | | | ✔ |
| `marketplace.billing.grant` (manual access grant) | ✔ | | | ✔ |

**Separation of duties.** Staff cannot verify, reject, reinstate, approve or reject content (listings, revisions, banners), approve or reject a profile change, or grant access for a business they are a member of (`403 conflict_of_interest`); another reviewer must act. Taking content down is still allowed (stop, suspend), since that only removes content. A vendor holds **no** staff permission and cannot approve, suspend or grant anything for itself. New roles `support` and `billing` are added by migration (idempotent). Every reject / suspend / stop needs a written reason (≥5 chars), shown to the vendor and written to the audit log.

## Business ownership and isolation

`vendor_members` is the only thing that grants access to a business. `EnsureVendorMember` resolves `{vendor}` from the caller's own memberships; route **scoped bindings** resolve `{listing}` / `{banner}` through that vendor. Anything else is **404 (never 403)**, so another business's existence is not even confirmed. Staff roles do **not** grant portal access to a business.

## Plan access (entitlements) — test data only until slice 3

`vendor_entitlements` holds dated windows with a snapshot of limits (`listing_limit`, `banner_limit`; sandbox defaults 5 and 1 in `config/marketplace.php`). Window is `[starts_at, ends_at)` in UTC. Plan state: `unpaid` (never had access), `active`, `expired`, `scheduled`; `has_renewed` when more than one window exists. In slice 2 windows are created by an **audited manual grant** (`billing.grant`: reason required; a grant with no start date made while a plan is running **chains from its end**, i.e. early renewal adds time). **A window that overlaps an existing active window is refused (`422`, field `starts_at`)** until an explicit replacement policy is defined, because plan limits come from a single window and by the demo seeder. Slice 3 will write the same rows from verified payments. *A "payment pending" state cannot exist until slice 3 introduces orders.*

## Public visibility (single rule, `CatalogListing::scopeEligible` / `CatalogBanner::scopeShowable`)

A vendor-owned listing is public only while: status `published` **and** its vendor is `verified` (not suspended) **and** inside an active entitlement window (plus the slice 1 date/category rules). So suspension and expiry hide content immediately, nothing is deleted, and renewal / reinstatement restores it. Listings with no vendor (slice 1 demo data) behave as before. Banners additionally need `approved` status and to be inside their own schedule.

## Status flows

- **Vendor:** `draft → submitted` (owner submits; needs a contact channel + consent) `→ verified | rejected` (staff, reason on reject; `rejected → submitted` again) · `verified ⇄ suspended`. **Public text edits:** once a business is verified, a change to its `name` or `description` is staged in `vendors.pending_profile`; the public keeps the approved text until staff with `vendors.review` approve (`POST …/vendors/{id}/profile/approve`) or reject with a reason (`…/profile/reject`). Staff see the new text with contact-leak flags. Edits to a draft, submitted or rejected business apply directly (they are not public yet). A suspended business is fully read-only: every write, including withdrawing or deleting a banner, answers `403 vendor_suspended`.
- **Listing:** `draft → pending` (submit) `→ published | rejected` (staff) · `rejected → draft` (on edit) · any → `archived` · `archived → draft` (restore) · staff `published → archived` = *stop*. **Editing a live listing creates a `pending` revision**; the public keeps the approved version until staff approve/reject the revision. `pending` is locked for editing.
- **Banner:** `draft → pending → approved | rejected` · `rejected → draft` (edit) · `pending|approved → stopped` (vendor withdraw or staff stop).

## Quotas

Server-enforced in `QuotaGuard`: the vendor row is locked in a transaction (`lockForUpdate`), it requires verified + active plan, then compares usage with the plan snapshot. A live listing slot = `published`; a live banner slot = `approved` and not yet ended. **Drafts consume nothing.** At *submission* items already waiting for review also count (so a vendor cannot queue more than the plan could publish); at *approval* only live slots count. Errors: `403 vendor_not_verified`, `402 no_active_plan`, `409 quota_exceeded` (with `quota` details), `403 vendor_suspended`. Overlapping approved banners in one placement are refused with `409 banner_slot_conflict` (+ the conflicting ids); staff resolve it by stopping the other campaign. Because that rule spans vendors, banner approval takes a **placement-wide cache lock** (`marketplace:banner-placement:<placement>`, waits `marketplace.banners.approval_lock_wait` seconds, then `503 busy`) before the transaction, and re-reads the banner under a row lock. Listing, revision and banner approve/reject/stop also re-check the status atomically, so a vendor archiving or withdrawing at the same moment cannot be overwritten. The lock needs a cache store with atomic locks (`database`, `redis`; the default `database` store qualifies).

## Banners: media and links

Upload (multipart) is validated for type (JPG/PNG/WebP — **not SVG**), size (≤1 MB), width 600–2000 px, wide-strip ratio 5–12× (home strip ≈ 970×90), alt text (≥5 chars, required), schedule (ends in the future, ≤90 days). Links (`SafeBannerUrl`): https only, public hostname, no credentials, not an IP in any spelling (`127.1`, `0x7f.1`, `2130706433`), localhost or `.local`, and the last label must start with a letter, and **not a messaging/contact service** (`wa.me`, WhatsApp, Telegram, Signal, Messenger) so an ad cannot bypass protected contacts. Creatives live on the **private** disk and are streamed only by endpoints that re-check eligibility (public: `showable()`; vendor: owner only; staff: `content.review`), with `nosniff`; vendor/staff previews are `private, no-store`. The storage path is never serialised. Public rendering: one placement (`home_top`), labelled **Sponsored**, `rel="sponsored noopener noreferrer"`.

## Contact privacy

`vendor_contacts` is a separate table, `hidden` on the model, returned only to the owning vendor and to staff with `vendors.review`; support and billing never see it. Public marketplace responses are tested not to contain it. `ContactLeakDetector` flags phone numbers, emails and messaging/external links in listing and banner text so reviewers see a warning in the queue (a moderation aid, not an automatic block). Audit entries never store contact values. The paid reveal itself is slice 4.

## API

Vendor (auth + `vendor.member`, 120/min; onboarding 10/min): `GET|POST /vendor/businesses`, `GET|PUT /vendor/businesses/{id}`, `POST …/submit`, `GET /vendor/categories/{slug}/fields`, listings `GET|POST …/listings`, `GET|PUT …/listings/{id}`, `POST …/listings/{id}/submit|archive|restore`, banners `GET|POST …/banners`, `GET|POST|DELETE …/banners/{id}` (POST = update, multipart-friendly), `POST …/banners/{id}/submit|withdraw`, `GET …/banners/{id}/image`.

Public: `GET /marketplace/banners?placement=home_top`, `GET /marketplace/banners/{id}/image`.

Staff (`/admin/marketplace`, 240/min, permission per group): vendors `GET /vendors`, `GET /vendors/{id}`, `POST …/verify|reject|suspend|reinstate`, `POST …/profile/approve|reject`, `GET …/suspension-preview`; listings `GET /listings/queue`, `GET /listings/{id}`, `POST …/approve|reject|stop`, revisions `POST /listing-revisions/{id}/approve|reject`; banners `GET /banners/queue`, `GET …/{id}/image`, `POST …/approve|reject|stop`; billing `GET|POST /vendors/{id}/entitlements`. Queues are oldest first and include `age_hours`, `flags`, vendor + plan state and a `next_action`.

## Frontend

Vendor portal at `/vendor` (own routes, no conflict): onboarding (`/vendor/onboard`), Overview (status, plan, quota meters, checklist), Business Profile, My Services (typed attribute form from the category's fields), Banner Ads (upload + protected preview), Billing (plan state; "pay online" is a disabled placeholder), Notifications (existing page), Support. Staff sections in the existing admin area, each shown only to roles holding the permission (billing/support are routed to `/admin/vendors`; legacy sections are hidden from them and still 403 server-side). The vendor sidebar collapses on phones (shared `SidebarLayout`).

## Local setup and demo data

```bash
cd api && php artisan migrate && php artisan db:seed --class=MarketplaceDemoSeeder   # local only; refuses production
# api/.env  MARKETPLACE_ENABLED=true     webapp/.env.local  VITE_MARKETPLACE_ENABLED=true
```

The demo seeder (idempotent; passwords are the constants at the top of `MarketplaceDemoSeeder`) creates staff `mod.demo@` / `support.demo@` / `billing.demo@domlur.test` and vendor owners `unpaid|active|expired|renewed|suspended|submitted.vendor@domlur.test` covering every plan state, a pending listing with a phone number in its text, a pending revision, one running banner and one scheduled pending banner. Rollback: `php artisan migrate:rollback --step=6` (verified on an isolated copy, slice 1 data kept).

## Decisions made (provisional) and their consequences

- Ownership is by membership; only the creator becomes `owner` — **no team invitations yet**, so "staff" members cannot be added. The portal shows the first business if a user somehow has several.
- **No downgrade handling**: limits apply to new approvals; a lower limit does not pause already-live items (client rule Q5 needed).
- Contact (phone/email) and locality edits of a verified business apply immediately; only the public name and description are staged for review. Listing localities must belong to the business's city; changing a business's own locality to another city does not move its existing listings.
- Banners cannot be edited in place (delete a draft/rejected one and recreate); live banners cannot be edited.
- The portal has no **Performance** tab (no view/reveal tracking yet — arrives with slice 4) and no customer **reports** queue (support permission reserved).
- Category/attribute admin remains API-only (slice 1); no admin UI for it yet.
- The locality picker lists every locality in the data set (~350).

## Follow-ups (not in this slice)

- **Plan downgrade handling** — what happens to live items when a renewal has lower limits (needs the client's downgrade rule, baseline Q5). Today limits apply to new approvals only.
- **Banner editing** — edit a draft/rejected banner in place (today: delete and recreate) and a controlled change flow for live banners.
- **Vendor performance** — views and (later) contact reveals aggregated per business, without subscriber identities (needs tracking from slice 4).
- **Team invitations** — invite and manage `staff` members of a business (today only the creator is a member).

## Launch checks still outstanding

- **Quota concurrency on MySQL.** The "last slot taken once" guarantee relies on `lockForUpdate()` on the vendor row inside a transaction. SQLite (tests and local dev) serialises writes, so the tests prove the sequential limit but **cannot prove the row lock under truly parallel requests**. It must be verified against MySQL with concurrent requests before launch. **Status: pending.** A repeatable test now exists (`api/tests/Feature/MarketplaceQuotaConcurrencyTest.php`): it starts two separate PHP workers against one disposable MySQL/MariaDB database, releases them at the same instant, and asserts that two approvals competing for one remaining listing slot leave exactly one listing published (one `200`, one `409 quota_exceeded`), and that two overlapping banners from different vendors leave exactly one approved. It repeats 5 rounds per scenario, is skipped unless configured, and **drops and recreates every table** of the database it is given (the name must contain `test`, `tmp` or `disposable`):

```bash
cd api
CONCURRENCY_DB_CONNECTION=mysql CONCURRENCY_DB_HOST=127.0.0.1 CONCURRENCY_DB_PORT=3306 \
CONCURRENCY_DB_DATABASE=domlur_concurrency_test CONCURRENCY_DB_USERNAME=root CONCURRENCY_DB_PASSWORD=secret \
php artisan test --filter=MarketplaceQuotaConcurrencyTest
```

It has not been run against MySQL yet (no MySQL was available when it was written); SQLite cannot be used for it.
- Real screen-reader and physical-phone testing; client approval of the placeholder category fields (see PR #1).

## Production safety (verified)

`MarketplaceDemoSeeder` returns immediately when `APP_ENV=production` (checked by running it against a throwaway database: nothing was created; the same seeder created data locally), is not called from `DatabaseSeeder`, and both facts are covered by a test. `MARKETPLACE_ENABLED` defaults to `false` (code and `.env.example`); the web flag `VITE_MARKETPLACE_ENABLED` defaults to off.

## Not verified / outstanding

Screen readers, real iOS/Android devices, and the slice 1 checks still listed on PR #1. No payment, checkout, refund or webhook code exists in this slice. CI (`api`, `webapp`, `changes`) passed on the previous head of this branch; it has to be re-run on the commits that add the review fixes.
