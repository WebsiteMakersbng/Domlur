# Marketplace end to end audit (2026-11-25)

Tracking document for the full marketplace audit. Each chunk is owned by one worker. A worker updates only its own section.
Status values: TODO, IN PROGRESS, PASS (works, nothing changed), FIXED (bugs found and fixed), FAIL (broken, not fixed), BLOCKED (needs credentials or a decision).

## Baseline before the audit

| Check | Result |
| --- | --- |
| API suite (`php artisan test`) | 430 passed, 9 skipped (MySQL only) |
| Browser suite (`npm run e2e`) | 74 passed |
| Lint (oxlint) | 7 existing warnings, no errors |
| Typecheck (`tsc`) | clean |

## Architecture (Chunk 1)

- `api/`: Laravel API, Sanctum tokens, roles (user, vendor via business ownership, moderator, admin). Marketplace code under `Marketplace`, `Vendor` and `Admin/Marketplace` controllers. Behind the `marketplace.enabled` flag.
- `webapp/`: React, Vite, Tailwind v4, TanStack Query. Vendor pages in `pages/vendor`, admin in `pages/admin`, public directory in `pages/directory`.
- Payments: Razorpay style orders plus a signed webhook (`BillingWebhookController`). Vendors buy plans, customers buy a contact pass that reveals vendor contact details (`ContactRevealController`).
- Design docs per slice: `docs/marketplace/01..11`. Earlier audit: `docs/testing/functional-audit-2026-11-24.md`.

## Ownership

| Chunks | Area | Worker model |
| --- | --- | --- |
| 8, 9, 12 | Payments, premium contact access, security | Opus |
| 2, 3, 4 | Vendor registration, login, profile, dashboard, services | Fable |
| 5, 6, 7 | Admin vendors, service approval, plans, transactions | Sonnet (admin) |
| 10, 11 | Public marketplace, search, filters, notifications | Sonnet (public) |
| 1 (database), 13 | Database integrity review, responsive UI review (report only) | Haiku |
| 14 | Full regression and end to end scenarios | Main session |

## Findings by chunk

<!-- Each worker adds its section below: status, issues found, changes made, tests run, results, still open. -->

## Chunks 10, 11 (Sonnet public)

**Chunk 10, public marketplace: PASS (one hardening fix).** Reviewed `Marketplace/ListingController`, `CategoryController`, `BannerController`, `CatalogPresenter` and the `directory/CategoryResults` page. Eligibility goes through `CatalogListing::eligible()` everywhere (published, not expired, active category, publicly active vendor), including featured, detail and photo. Category and locality filters, wildcard-safe search, attribute filters, `sort`, pagination meta and the per-page cap behave correctly; all directory and card links point at routes that exist in `App.tsx`.
- Fixed: `ListingController.php` title sort had no tiebreaker, so listings with equal titles could repeat or vanish across pages. Added `orderBy('id')`.
- Tests added (`MarketplaceCatalogTest`): sort by title and recent with a pending listing never leaking, unknown sort returns 422, search plus locality combined, empty result, and a page beyond the last.
- Not changed and open: there is no search-suggestions endpoint (the UI has none either). The public listing payload has no vendor name or featured/premium badge field. Adding either changes the public allowlist and touches contact and entitlement logic owned by the Opus worker.

**Chunk 11, notifications: FIXED.** In-app notifications existed for admin review decisions (listing approved, needs changes, taken down, change approved or rejected), vendor review decisions, payment received and failed, expiry reminders (7, 3, 1 days; in-app plus mail) and downgrade pauses. Missing and now added:
- Vendor members get "Listing submitted" when a draft is submitted (`Vendor/ListingController::submit`).
- Staff alerts through the new `NotificationDispatcher::notifyStaff($permission, ...)`, which targets roles holding that permission (moderator and super_admin for content, billing and super_admin for payments):
  - new business submitted for verification (`Vendor/BusinessController::submit`);
  - new listing submitted;
  - a live listing edited (revision);
  - a listing resubmitted after pause;
  - a plan payment received (`PaymentEventProcessor::fulfil`).
- Tests: `MarketplaceVendorTest::test_submitting_a_listing_notifies_the_vendor_and_alerts_reviewers_only`, plus a billing-staff assertion in `MarketplaceBillingTest::test_verified_payment_grants_a_30_day_customer_window_with_10_reveals`.

**Result:** `php artisan test --compact --filter='Marketplace|NotificationDispatch'` gave 259 passed, 9 skipped (MySQL only), 0 failed.

**Open:**
- Notifications carry no link field, so there is nothing to break. A deep link per type would need a schema change.
- A separate "plan renewed" notice is not sent. A renewal payment fires "Payment received" with the new end date.
- A failed payment does not alert staff.
- `NotificationController::index` returns broadcast rows (`user_id` null) to everyone, and `markRead` on one marks it read for all users. It is pre-existing, and nothing creates such rows today.
- Pint also reformatted unrelated lines in the test files and the three controllers or services I touched (style only).

## Chunk 1 database and Chunk 13 UI review (Haiku)

Scope: marketplace migrations 2026_11_21 to 2026_11_25, the matching models, and the billing/approval services. Read-only. No migration tests exist (`grep -rl Migration api/tests` is empty), so findings are from reading the code.

### Chunk 1: database integrity

What holds up (verified):
- Payments are never cascaded. `marketplace_orders.vendor_id` and `user_id` have no onDelete (restrict), `customer_entitlements.plan_id` is restrict, `vendor_entitlements.order_id` and `customer_entitlements.order_id` are nullOnDelete.
- Webhooks are idempotent: `marketplace_payment_events` has `unique(provider, event_id)`, and `PaymentEventProcessor::process` does insertOrIgnore, then lockForUpdate, then skips final statuses (`MarketplacePaymentEvent::isFinal`).
- Paid activation is inside one DB::transaction and locks the vendor row (`PaymentEventProcessor.php:156`). Amount and currency are checked against the order snapshot before any grant. `vendor_entitlements.order_id` is unique, so the grant is idempotent per order.
- Checkout is serialized per payer (`BillingOrderService.php:45`) with a unique `(user_id, idempotency_key)` backstop.
- Money is integer paise everywhere (`amount_paise`, `price_paise`, both cast to integer).
- Report "one open per person per listing" uses a unique `open_key` that is nulled on close (`ReportReviewController::close`), so handled reports don't block new ones.

Findings:

1. **medium** `api/app/Services/Marketplace/EntitlementService.php:91-124` (grant), reached from `api/app/Http/Controllers/Api/V1/Admin/Marketplace/EntitlementController.php:49`. The admin manual grant checks for overlapping windows with a read, then inserts. It has no DB::transaction and no `Vendor::lockForUpdate()`, unlike `grantFromOrder` and `fulfil`. Two concurrent admin grants (or an admin grant racing a paid order) can both pass the overlap check. Fix: wrap grant() in DB::transaction and lock the vendor row first, as `QuotaGuard` does. Verified by reading the code, not by a concurrent test.

2. **medium** `api/database/migrations/2026_11_23_100100_create_marketplace_orders_table.php:24`. `provider_payment_id` is indexed but not unique. The processor's guard (`PaymentEventProcessor.php:121-127`) is application-level only. Fix: add a unique index (nullable unique is fine on MySQL and Postgres). Low practical risk today because the processor compares against the order row under lock.

3. **low** `api/database/migrations/2026_11_22_100100_create_vendors_tables.php:39` and `2026_11_22_100200_create_vendor_entitlements_table.php:19`. `vendor_entitlements.vendor_id` and `vendor_contacts`, `vendor_members` are cascadeOnDelete. Today this is safe only because `marketplace_orders.vendor_id` is restrict, so a vendor with paid orders cannot be deleted. Fix: make vendor_entitlements restrict too, so manual entitlements can't vanish silently. Unverified whether any delete path exists (none found in controllers or services).

4. **medium (pre-existing, rental domain)** `api/database/migrations/2026_08_22_200006_update_rent_payments_for_leases.php:25` and `2026_08_21_170010_create_rent_payments_table.php:14`. `rent_payments` cascades from `leases` and `tenant_profiles`, and `leases.listing_id` cascades from `listings` (`2026_08_22_200005`). Deleting a rental listing therefore deletes its rent payment ledger. Fix: restrict on `rent_payments.lease_id` (or soft-delete listings). Verified from migrations; not checked against any delete endpoint.

5. **low** `api/database/migrations/2026_11_21_100200_create_catalog_listings_table.php:33-34`. No index on `catalog_listings.status` alone or `city_id`. Admin queues filter by `status` only (`Admin/Marketplace/ListingReviewController.php:39`). Public listing sorts on `COALESCE(refreshed_at, published_at)` with no supporting index (`Marketplace/ListingController.php:63`). Fix: add `(status, published_at)` or accept scan at current volume. Unverified at real volume.

6. **low** `api/app/Services/Marketplace/Billing/BillingOrderService.php:43-70`. `$this->gateway->createOrder()` is an external call made inside DB::transaction, so a slow provider holds the payer's user row lock. Fine for sandbox; move it out of the transaction before live checkout. Unverified against a real gateway.

7. **low** Slug generation (`Vendor/BusinessController.php:180-184`) is check-then-insert, so a concurrent create gets a unique-constraint 500 instead of a retry. Fix: catch UniqueConstraintViolationException and retry.

8. **low** Duplicate report tables: `listing_reports` (rental, FK to `listings`, migration 2026_11_25_100000) and `marketplace_reports` (FK to `catalog_listings`). `ListingReport::REASONS` reuses `MarketplaceReport::REASONS`, which couples the two domains. Not wrong, but worth noting.

Not checked: `users`/`roles` tables and their FKs beyond the marketplace migrations (`2026_11_22_100000`), and any real concurrency test.

### Chunk 13: responsive UI review

Method: Playwright script, Chrome channel, widths 390/768/1024/1440, pages /, /directory, /directory/pg-rentals, /directory/restaurants, /browse, /login, and the first pg-rentals detail page (`/directory/pg-rentals/showcase-the-courtyard-co-living`). 28 page-width runs. Results at `/tmp/claude-1000/haiku-ui/results.json`. Screenshots at `/home/nandha007/.t3/userdata/browser-artifacts/marketplace-audit/` (full page, named `<page>-<width>.png`). The script was copied into webapp only to run and then deleted.

Results (verified):
- Horizontal overflow: none. scrollWidth equals width on all 28 runs.
- Broken images: none.
- Interactive elements with no accessible name: none.
- Console errors: only `[MSG91 OTP] Failed to initialize: AuthenticationFailure`, from the third-party OTP widget on every page. This is an environment or sandbox issue, not an app bug. Verified as a console error; the cause is unverified.
- Phone bottom bar (`nav.fixed`, `Header.tsx:268`) present at 390 and 768 only, hidden at 1024 and up (lg:hidden), as intended. It does not cover content at page bottom (hit count 0).
- Header is `sticky`, not fixed (`Header.tsx:188`), so the fixed-header overlap check had nothing to measure. Unverified whether sticky header covers in-page anchors or sticky filters.

Findings:

1. **low** Text below 12px, mobile bottom bar labels at 390 and 768: 11px font. Source `webapp/src/components/layout/Header.tsx:184` (`text-[11px]`). Fix: `text-xs` (12px) for the bar labels.
2. **low** "Your Local Guide" tagline 11px on every page, all widths. Source `webapp/src/components/BrandLogo.tsx:34`. Fix: 12px.
3. **low** 10px labels: "Traffic" tag on home cards (1024, 1440 and 390), "Ad" badge on directory and browse (1024 and up). Fix: raise to 12px or keep as decorative with aria-hidden. Source not located; unverified which component.
4. **low** Sponsor banner at 1440 on /browse shows "Demo Renewed Repairs â  book a service today". The em dash appears to render as "â", which suggests double-encoded UTF-8 in the seeded banner text (`api/database/seeders/MarketplaceDemoSeeder.php:187`) or a font gap in the banner. Unverified which one. Check by reading the banner title from the API and the DB value bytes.
5. **low** Listing cards without photos show a generic house icon placeholder on /directory and /browse. This is intended, not a defect; noted for the design review.

Visual review of screenshots: home-390, pg-rentals detail-390 and browse-1440 have no clipped text, no misaligned grid, and reasonable spacing. Only the items above were visible.

## Chunks 5, 6, 7 (Sonnet admin)

Plus the admin side of chunk 10 (transactions and subscriptions).

| Chunk | Status |
| --- | --- |
| 5 Admin vendor management | FIXED |
| 6 Admin service approval | FIXED |
| 7 Subscription plan management | FIXED (backend and UI built; was missing) |
| 10 (admin transactions, manual access) | FIXED |

### Issues found

- 5: `Admin/Marketplace/VendorReviewController::index` searched the name only, ignored an invalid `status`, had no category filter, and the page showed only the first 25 vendors with no paging. There was no edit and no delete.
- 6: staff could only see the pending queue (`ListingReviewController::queue`): no list of all services, no search or filter by status, category or vendor, no staff edit, no direct publish, no delete, and `show` returned no vendor or public link. "Reject" was the only way to send a listing back (no distinct "request changes").
- 7: `marketplace_plans` had no admin API or UI at all, so plans were editable only in the database.
- 10: `BillingOrderController::index` filtered only by status and audience (no search, vendor, plan or date filters). Manual access could be granted but never switched off. The audit log endpoint always returned the latest 200 rows with no filter.

### Changes

API (`api/app/Http/Controllers/Api/V1/Admin/**`, `routes/api.php`, `config/permissions.php`):
- Vendors: validated `status`, `category` and `q` (name or slug) filters; `PUT /admin/marketplace/vendors/{vendor}` (name and description, reason required, audited with before and after, vendor notified); `DELETE /vendors/{vendor}` (safe delete, permission `vendors.suspend`, reason required): refused for verified or suspended businesses and for any business with listings, banners or orders (409 `has_history` with counts).
- Services: `GET /listings` (any status, filters `status`, `category`, `vendor_id`, `q` on title or vendor, paginated), richer `show` (vendor, locality, public URL), `PUT /listings/{id}` (staff edit, reason, audited), `POST /listings/{id}/request-changes` (pending only, reason reaches the vendor as `review_reason` plus notification), `POST /listings/{id}/publish` (pending, rejected or unpublished listings, same quota lock as approval), `DELETE /listings/{id}` (permission `content.stop`; live listings must be unpublished first via the existing `stop`).
- Plans: new `PlanController` with `GET/POST/PUT/DELETE /admin/marketplace/plans`, new permission `marketplace.plans.manage` (super admin only through `*`, not given to billing). Validation: integer paise, min 100, duration 1 to 3650 days, audience specific limits, unique slug code, code and audience immutable. The last active plan of an audience cannot be deactivated or deleted. Plans with orders cannot be deleted (deactivate instead). All changes audited. Purchases already snapshot price and limits, so edits affect new purchases only. The vendor pricing and public plans endpoints already read the table, so changes appear there (covered by tests).
- Orders: filters `q` (order id, provider ids, vendor name, payer name or email), `vendor_id`, `plan`, `from`, `to`, validated.
- Manual access: `POST /vendors/{vendor}/entitlements/{entitlement}/revoke` (billing.grant, reason, manual windows only, audited, vendor notified); purchased windows are refused.
- Audit log: `?action=` prefix filter and `?limit=` (max 500).

Web (`webapp/src/pages/admin`, `api/marketplaceAdmin.ts`, nav and routes):
- `AdminMarketplaceVendors`: search, paging, Edit details, Delete, and "Switch off" on manual access windows.
- New `AdminMarketplaceServices` (route `/admin/services`): search, status and category filters, paging, details, edit, approve and publish, request changes, unpublish, delete.
- `AdminListingReview`: added "Request changes".
- New `AdminMarketplacePlans` (`/admin/marketplace-plans`): create, edit, activate or deactivate, delete.
- New `AdminMarketplaceOrders` (`/admin/marketplace-orders`): search, status, audience and date filters, event details.
- Nav entries and routes gated by permission in `AdminLayout.tsx` and `App.tsx`.

### Tests

New `api/tests/Feature/MarketplaceAdminTest.php`, 14 tests, 201 assertions: guests get 401 and unpermitted staff get 403 on every new endpoint; vendor search and filters; edit audited and conflict of interest blocked; safe delete rules; suspend and reinstate change the public count and are audited; listing filters; request changes reaches the vendor view; edit, publish, unpublish, delete flow with audit rows; publish respects quota; plan CRUD validation, audit, last-active guard, delete block, and public plans endpoint reflecting create, price edit and deactivate; orders filters and vendor pricing price change; manual grant and revoke change the public count; audit log filter.
Results: `php artisan test --compact --filter="Marketplace|AdminPm|Audit"` passed with 9 skipped (MySQL only), no failures. `tsc --noEmit -p tsconfig.app.json` clean; oxlint clean on the changed files. Browser tests were not run (not permitted).

### Still open / product decisions

- Plan "features" as free text: the table has only price, duration and limits; no features column was added (needs a migration and public pricing copy).
- Billing role cannot manage plans (super admin only) and cannot read the audit log (`/admin/audit-log` is behind the legacy admin middleware). Decide whether billing staff need either.
- Revoking paid (purchased) access and refunds are not supported; needs a refund policy.
- Vendor delete is hard delete of the empty business only; businesses with history can only be suspended.
- The "request changes" action reuses the rejected state (vendor edits it back to draft); there is no separate "changes requested" status.
- `pint` also re-sorted the imports in `api/routes/api.php` (style only).
- Orders list has no totals or revenue summary and no CSV export.

## Chunks 8, 9, 12 (Opus)

### Status

| Chunk | Area | Status |
| --- | --- | --- |
| 8 | Payment integration (sandbox orders, signed webhook, fulfilment, renewal) | FIXED (live gateway BLOCKED) |
| 9 | Premium contact details (customer pass, reveal) | FIXED |
| 12 | Security audit across the marketplace | FIXED |

### Verified as working (no change needed)

- Price is server side: an order takes `amount_paise`/`currency` from the plan; request fields such as `amount_paise`, `status`, `plan_id`, `user_id`, `vendor_id`, `fulfilled_at` are ignored. A customer order cannot pick a vendor plan.
- Only a signed event (`X-Marketplace-Signature`, HMAC-SHA256 of the raw body, `hash_equals`) can mark an order paid (`PaymentEventProcessor`). No secret means 503, a bad signature means 400. The amount and currency in a paid event must match the order. Duplicate and replayed event ids are acknowledged with no side effects. `paid` is final. `pending` and `failed` grant nothing. One order makes at most one window (unique `order_id`).
- Orders and history: a customer sees only their own orders (`showOrder` 404s for anyone else, the simulator 404s for anyone but the payer). A vendor order is scoped to its business through scoped bindings. Members can read; only the owner of a verified, non-suspended business can buy. Idempotency keys are per payer and refuse a key reused for a different purchase.
- Contact pass: every reveal and reopen re-checks sign-in, an active window (status `active`, started, not ended) and listing eligibility. Expired, revoked and future passes get 402. Responses are `no-store`. The public listings index, show, featured, search, categories, category detail and banners return no contact field (presenters use an allowlist). The vendor and contact rows are never serialised wholesale, and `VendorContact` hides phone and email.
- IDOR and roles: `{vendor}` resolves only from the caller's memberships (another business is 404), and child records use scoped bindings. Staff routes need explicit permissions. Customers and vendors get 403 on every `admin/marketplace` route tested.
- Mass assignment: business create and update, and listing create and update, build their attributes from explicit validated keys. `status`, `published_at`, `vendor_id`, `reviewed_by` and `is_featured` sent by a vendor are ignored.
- Uploads: listing photos and banners accept only `jpg/jpeg/png/webp` with size and dimension limits. Laravel 12's `image` rule rejects SVG. Files go to the private `local` disk (`storage/app/private`) and are served through controllers with `nosniff`. Banner links must be https on a public host, and messaging hosts are blocked.
- Rate limits: reveal is 30 per minute per user, contact reopen 60, billing 60, webhook 300 per IP, and auth routes 5 to 20.
- Sensitive data: `User` hides `password`, `remember_token` and `firebase_uid`. Portal and billing responses carry no other person's email, password hash, idempotency key or secret.
- XSS: the webapp has no `dangerouslySetInnerHTML` or `innerHTML`, and the pass return link only accepts a `/directory/<category>/<listing>` path.

### Issues found and fixed

1. **Medium, chunk 8.** `api/app/Http/Controllers/Api/V1/Marketplace/BillingController.php:31` (`customer`) and `api/app/Http/Controllers/Api/V1/Vendor/BillingController.php:24` (`show`) asked for the default plan with `BillingOrderService::plan()`, which throws. When staff switched the plan off, `/marketplace/billing/customer` and `/vendor/businesses/{id}/billing` answered **500**. A customer with a paid pass, or a vendor with a running plan, could no longer see their status or payment history, and the listing reveal box lost its pass state.
   - Fix: new `BillingOrderService::defaultPlan()` (nullable). Both summaries now return `plan: null, renewal: null` and still show access and orders. Creating an order still answers 503 `plan_unavailable`.
   - Webapp: `ContactPass.tsx` and `VendorBilling.tsx` show "not on sale right now" and hide the buy button. The `CustomerBilling` and `VendorBillingSummary` types are now nullable (`webapp/src/types/marketplace.ts`).
2. **Low, chunk 8.** `BillingOrderService::create` (around line 72) reused any open order for the same plan from the last 60 minutes, even after staff changed the price. A customer could still pay the old price. Fix: an open order is reused only if its amount and currency equal the plan's current ones.
3. **Low, chunk 8.** A vendor order naming an unknown, inactive or wrong-audience plan code answered **503** `plan_unavailable`, which reads as an outage. It now answers **422** `invalid_plan`. The existing assertion in `MarketplacePlanDowngradeTest` was updated.
4. **Medium, chunks 9 and 12 (contact leak).** `ContactLeakDetector::scan()` covered only title, summary and description. Free-text category attributes are also public, so a vendor could type "Call 98111 22233" into a field such as `brand` and reviewers saw no flag.
   - Fix: `scan()` now also accepts the attributes array and checks its string values. Numbers are skipped so prices are not flagged as phone numbers. Values are joined with `" | "` so digits from two fields never form one fake number.
   - Call sites updated: `VendorPresenter::listing`, and the listing and revision rows of `Admin/Marketplace/ListingReviewController::queue`.

### Tests added (all pass)

- `MarketplaceBillingTest`, 6 tests: client cannot set price, status or plan (plus a paid event at the client's price is rejected); a vendor can only buy an active vendor plan (422 `invalid_plan`); no reuse after a price change; billing pages load with every plan off (regression for the 500); history never shows another payer's orders; a captured paid event re-pointed at another order or signed with a guessed secret is refused, and the exact replay is a duplicate.
- `MarketplaceContactRevealTest`, 3 tests: featured, banners, search and category lists never contain the contact, signed out or signed in with a pass; searching by phone or email finds nothing; a non-member gets 404 on the vendor portal. A revoked or ended pass reveals nothing by direct API call. A contact typed into a free-text attribute is flagged for reviewers.
- New `MarketplaceSecurityAuditTest`, 9 tests: mass assignment on business create and update and on listing create and update; another business's billing, plan-transition and performance screens are 404; a customer order cannot be read through a business URL; customers and vendors get 403 on staff APIs; reveal throttle (31st request is 429); checkout throttle (61st is 429, and the earlier taps reuse one order); portal and billing responses carry no secrets or other people's emails.
- Results:
  - `php artisan test --filter='MarketplaceBillingTest|MarketplaceContactRevealTest|MarketplaceSecurityAuditTest|MarketplacePlanDowngradeTest'`: 99 passed (860 assertions).
  - `--filter=Marketplace`: 287 passed, 9 skipped (MySQL only).
  - `tsc` is clean. `oxlint` on the changed files reports nothing.

### Still open / BLOCKED

- **BLOCKED:** a live gateway (Razorpay order creation, checkout signature `razorpay_signature`, live webhook secret) does not exist by design (slice 3). `MARKETPLACE_LIVE_CHECKOUT=true` answers 503. This needs real credentials and a gateway adapter. Everything else is tested with the sandbox signer.
- **Statuses:** subscription states are `unpaid / active / scheduled / expired` (derived from windows), and orders are `created / pending / paid / failed`. There is no `cancelled` status and no cancel action, because renewal is manual and nothing auto-charges. Adding cancel or refund needs a product decision (see slice 3 "Before launch").
- **Not changed, flagged for chunk 5:** `Admin/Marketplace/VendorReviewController::show` scans only a *pending* profile change for contact details. The first submission's business name is shown publicly as the banner `advertiser` and is not scanned.
- **Not changed, product call already recorded in slice 4:** an expired pass also hides contacts unlocked earlier.
- The vendor billing renewal preview uses the default plan's duration even when another plan is selected. All plans are 30 days today, so the preview is correct for now.

## Chunks 2, 3, 4 (Opus vendor)

The ownership table lists Fable for these chunks. This pass was done by Opus.

| Chunk | Area | Status |
| --- | --- | --- |
| 2 | Vendor registration, onboarding, login, logout, forgot/reset password, session, suspended accounts | FIXED |
| 3 | Vendor dashboard: overview, profile, services list, statuses and reasons, plan, notifications | FIXED |
| 4 | Add, edit, delete a service: fields, validation, photos, draft vs submit, resubmit | FIXED |

### Verified as working (no change needed)

- Isolation: `{vendor}` comes only from the caller's memberships and listings use scoped bindings. Another vendor's business, listing, photo, submit, archive and delete all answer 404, and nothing changes.
- Publishing needs a verified business with an active plan (`QuotaGuard`). Draft, submitted and rejected businesses get `403 vendor_not_verified`. A suspended business gets `403 vendor_suspended` on every write.
- Draft, pending, rejected, archived and paused listings never appear publicly (detail, category list or counts).
- A pending listing is locked for editing. Editing a live listing creates a revision, and the public keeps the approved version.
- Photos: JPG, PNG and WebP only, up to 5 MB and 6000 px. PDF, SVG, GIF, files over 5 MB and images over 6000 px are refused. A refused replacement keeps the current photo. Photos are on the private disk.
- Registration refuses weak passwords, mismatched confirmation and a duplicate email. Login does not say which part was wrong. Forgot-password gives the same answer for unknown emails. Logout revokes the token.

### Issues found and fixed

1. **Medium, chunk 3.** `api/app/Http/Controllers/Api/V1/Vendor/BusinessController.php` (old lines 123-135). A profile edit that cleared both phone and email was saved first and then answered 422. The vendor saw an error, but the contact was already gone. A staged name was also written. Fix: the resulting contact is checked before anything is written (now line 106).
2. **Medium, chunk 4.** `webapp/src/pages/vendor/VendorServices.tsx`. When a live listing already had a change in review, the edit form started from the live text. Saving replaced the waiting change with the live values plus the new edit, so earlier edits were silently lost. Fix: `EditListing` (line 216) loads `GET …/listings/{id}` and starts from `pending_revision.data`, with a notice that the waiting change is being edited.
3. **Medium, chunk 3.** `webapp/src/pages/vendor/VendorProfile.tsx`. The profile form started from the approved name and description, even when a change was waiting for review. The owner could not see or edit what they had submitted. Fix: the form starts from `pending_profile` (line 29). In the API, sending the approved value again withdraws the staged change for that field (`BusinessController.php:116`). Before, a staged change could never be withdrawn.
4. **Medium, chunk 2.** `api/app/Http/Controllers/Api/V1/PasswordAuthController.php:105`. Resetting the password left every existing token valid, so a leaked session stayed signed in. Fix: all tokens are revoked on reset. The reset page now says so.
5. **Medium, chunk 2.** `api/app/Http/Controllers/Api/V1/AuthController.php:55,141,218`. A suspended account could still get a token through Firebase, MSG91 OTP or the phone-signup step. Only the email/password login checked the status. Fix: all three now answer `403 account_suspended`.
6. **Medium, chunk 2/3.** `api/app/Http/Controllers/Api/V1/MeController.php:24`. Changing the profile email to another account's email had no uniqueness rule and hit the database unique index (500). Fix: `Rule::unique` ignoring self, so it now answers 422.
7. **Low, chunk 2.** `PasswordAuthController.php:118`. Emails were case-sensitive on SQLite and Postgres, so `Vendor@x.test` and `vendor@x.test` could be two accounts, and login depended on the case typed. Fix: email is trimmed and lower-cased on register, login, forgot and reset. The registration name now needs at least 2 characters.
8. **Low, chunk 2.** `webapp/src/auth/AuthContext.tsx:33`. Any failure of `/me` at page load (network blip, 500) deleted the stored token and signed the user out. Fix: the token is cleared only on 401 or 403.
9. **Low, chunk 4.** `Vendor/ListingController.php:84`. The 100-listing cap counted archived listings, while its message said "archive some listings first", which did not help. Fix: archived listings do not count, and the message mentions delete.
10. **Low, chunk 4.** There was no way to delete a service, only archive it. Fix: new `DELETE /vendor/businesses/{id}/listings/{listing}` (`ListingController.php:337`, route in `api/routes/api.php`). It works for draft, rejected and archived listings that have no contact reveals, reports or recorded views. Anything with history answers `409 has_history`, because the foreign keys cascade and would erase customers' reveal history. The delete is audited, and the photo and any revision photos are removed from disk. The UI asks "Delete permanently?" inline.
11. **Low, chunk 4.** A photo could be replaced but never removed. Fix: `remove_photo` on update (`ListingController.php:144`) works for draft, rejected and paused listings. A live listing gets a clear 422, because a revision cannot express "no photo" (admin approval keeps the live photo). It cannot be combined with a new photo. UI: "Remove current photo" with "Keep it".
12. **Low, chunk 4.** A draft whose category was archived after it was saved could still be submitted, and stale required fields were not re-checked. Fix: submit answers `422 category_unavailable` and re-validates the attributes (line 241). Submitting a rejected listing now explains that it must be edited first.
13. **Low, chunk 3.** When staff rejected a change to a live listing, the vendor list showed nothing, and the reason was only in the notification. Fix: the presenter has a new additive field, `revision_review_reason` (`VendorPresenter.php:65`), shown on the live listing. It clears when a new change is sent.
14. **Low, chunks 3 and 4 (UX and feedback):**
    - `VendorServices.tsx`:
      - submit, archive, restore and resume gave no success message (the message was cleared);
      - rejected listings showed the raw "rejected" with no next step;
      - the "do not use a live slot" hint was wrong, since pending items count at submission;
      - the category-fields load had no error state;
      - required attribute inputs were not marked `required`.
      All fixed. There is also a "Save and submit for review" button (`canSubmitNow`, line 128), shown only when the business is verified with an active plan. Otherwise the form says why saving keeps a private draft. The existing "Save" and "Submit for review" labels and the "Draft saved…" text are unchanged, so the e2e selectors still match.
    - `VendorProfile.tsx`: the verification submit message appeared in the other card, a staff member was not told only the owner can edit, and there was no client check for the phone-or-email rule.
    - `VendorOnboard.tsx`: there was no error or retry when categories or localities failed to load, and no client check for the phone-or-email rule.
    - `VendorOverview.tsx`: added a notice for the draft business state and a "N services need changes" link. The counts now show items that need changes and paused items.
    - `ResetPassword.tsx`: it showed the generic "Please check the fields" instead of the field error, had no password rules hint, no labels and no link to request a new link.
    - `Login.tsx`: added busy labels, `role="alert"` on errors and a client-side check that the passwords match.

### Tests added (all pass)

- `MarketplaceVendorTest`, 13 tests:
  - a refused profile edit changes nothing, plus profile field validation;
  - withdrawing a staged name;
  - another vendor cannot read, edit, submit, archive or delete a listing, or edit the profile;
  - draft, pending, rejected, archived and paused listings are never public;
  - request-changes reason, then edit, resubmit and approve;
  - a rejected revision's reason is shown on the live listing;
  - listing required fields and lengths;
  - photo type, size and dimension limits;
  - photo removal (draft yes, live no);
  - a suspended vendor cannot create, edit, submit, restore or delete;
  - unverified vendors cannot publish;
  - delete rules (history kept);
  - the cap ignores archived listings;
  - an archived category blocks submit.
- `PasswordAuthTest`, 6 tests:
  - email case cannot create a duplicate, and login ignores case;
  - registration validates every field, including four weak password shapes;
  - a suspended account cannot log in and gets no token;
  - a suspended account cannot use a phone code;
  - a reset signs out every session, refuses a weak password and a wrong token, and the link works only once;
  - the profile email cannot take another account's email.
- Results:
  - `php artisan test --compact --filter='Marketplace|PasswordAuth|AuthTest|Msg91|ListingPhoto|NotificationDispatch|PhoneRequired'`: 337 passed, 9 skipped (MySQL only).
  - `--filter='Tests\\Feature'`: 485 passed, 9 skipped, 0 failed.
- `npx tsc --noEmit -p tsconfig.app.json`: clean.
- `oxlint` on the changed web files: no new findings. The 2 warnings in `AuthContext.tsx` were already there.
- Browser tests were not run (not permitted).
- Pint was run on `PasswordAuthTest.php` only. `AuthController.php` and `MeController.php` already failed pint on lines I did not touch, so pint was not run on them, to keep the diff small.

### Still open

- **Session after a mid-session 401** (for example after suspension revokes tokens): pages show an error state, but the app does not redirect to login until reload. A global 401 handler in `api/client.ts` would fix it (shared file, not changed).
- **Vendor landing after login:** `Login.tsx` `homeFor` sends vendors to `/`, because `/me` carries no business membership. A deep link still works. Fixing it needs `/me` to expose memberships.
- **Editing a waiting change shows the live photo,** not the photo staged in the revision (no vendor endpoint for revision photos). Saving without a new photo keeps the staged one.
- **Admin side (not my files):**
  - `Admin/Marketplace/ListingReviewController::approveRevision` uses `$d['summary'] ?? $live->summary`, so a vendor who clears the summary or description in a change cannot clear it.
  - An approved photo replacement leaves the old file on disk.
- **No separate "changes requested" status** (it reuses `rejected`). The UI shows both as "Needs changes".
- **Profile:** changing phone, email or locality of a verified business applies immediately without review (slice 2 decision). There is no email verification on registration.

### Product decisions needed

- Whether a vendor's business phone or email must be unique across businesses (today duplicates are allowed; user phone is unique).
- Fields the model lacks and that were not invented here: GST or business registration number, verification documents, more than one photo per service or a gallery, video, SEO title and description, pricing or service area, opening hours.
- Whether a vendor may delete services that customers have already seen (today these are archived and kept for reveal history), and whether a vendor may close their own business account.
- Team members: only the owner can edit the profile; the `staff` member role exists but there are no invitations.
- Email verification for email/password sign-ups, and whether unverified accounts may onboard a business.

## Chunk 14 and follow ups (main session)

Fable could not run (no usage credits), so chunks 2, 3, 4 went to Opus (section above).

Fixed from the Haiku review:
- `EntitlementService::grant` now runs in a transaction with the vendor row locked, so two manual grants (or a grant racing a paid order) cannot both pass the overlap check.
- New migration `2026_11_25_120000_make_marketplace_order_payment_ids_unique.php`: one gateway payment id can settle only one order. Test: `MarketplaceBillingTest::test_the_database_refuses_one_gateway_payment_settling_two_orders`.
- Phone bottom bar labels and the "Your Local Guide" tagline raised from 11px to 12px.
- Demo banner artwork drew "â" for the dash (GD built in font is not UTF-8). `MarketplaceDemoSeeder` now draws plain ASCII.

Browser tests updated or added:
- `marketplace-photo-publishing.spec.ts`: vendor status is now shown as "Live" (intended label change).
- `z-functional.spec.ts`: route sweep covers `/admin/services`, `/admin/marketplace-orders`, `/admin/marketplace-plans`; new test edits a plan price in the admin UI, checks the public plans endpoint, restores it, and checks the services status filter.

Final regression:

| Check | Result |
| --- | --- |
| API suite | 486 passed, 9 skipped (MySQL only) |
| Browser suite | 75 passed |
| Typecheck | clean |
| Lint | 7 existing warnings, no errors |

Scenario coverage in the browser suite: A and B `z-functional` "vendor onboarding, verification, paid plan, service rejection/correction/publication"; C `marketplace-journey` "a verified business buys the 30-day plan"; D `marketplace-journey` "a new customer browses, signs in, pays in the sandbox"; E "an expired pass cannot reveal" and early renewal tests; F role route sweeps plus `MarketplaceSecurityAuditTest` (API).

## Premium location lock, owner card, visits and offers

Two Opus workers started this and stopped part way (account usage limit); the main session finished and integrated it.

Business rules (owner's decision): anyone with an ACTIVE contact pass sees every listing's exact location without using a reveal. Owner name and number still use a reveal, as before. Book site visit and Make an offer are free for signed-in users; no contact details are exchanged through them. No chat this round.

- Location: `catalog_listings.lat/lng` (migration `2026_11_25_160000`), optional pin set in Post your ad (Location step) and in My Services (`ListingPinPicker`). Live edits stage the pin for review. Public detail returns `location.approx` (a deterministic point 250 to 600 m from the pin, radius 800 m; or the area centre, radius 1500 m) and `location.exact` only for an active pass; cards, search, featured and banners never carry coordinates. `ListingLocation` shows a blurred, inert map with the circle and "Unlock with Premium" when locked, and an interactive map with the pin and "Open in Google Maps" when unlocked.
- Owner card and Call: `OwnerCard` (blurred placeholder text only, never real data, "Unlock owner name and number") and `ListingActions` (Book site visit, Offer, Call) share one unlock state (`useContactUnlock`). Call sends people without an active pass to the pass page, otherwise reveals then dials. `ContactReveal.tsx` is replaced and removed.
- Requests: `marketplace_enquiries` (migration `2026_11_25_170000`), `POST /marketplace/listings/{slug}/enquiries`, `GET /marketplace/enquiries`, vendor `GET /vendor/businesses/{id}/enquiries` and `POST .../enquiries/{id}/respond`; contact-leak check on notes and replies, one open request per kind per listing, throttled, notifications both ways. Vendor page "Enquiries" (`/vendor/enquiries`, New/Accepted/Declined/All, accept or decline with a reply, mark done). Customers see their requests and replies on `/interested#requests`.
- Demo data: `DemoListingPinSeeder` (not production) gives demo areas their public centres and demo listings fictional pins; `E2eMarketplaceSeeder` calls it and adds `enquirer@e2e.test`.
- Fixed while integrating: Call did nothing useful for a customer without a pass (now goes to the pass page); the locked map failed the axe `nested-interactive` rule (now inert, described in hidden text).
- Tests: `MarketplaceListingLocationTest`, `MarketplaceEnquiryTest` (API); `e2e/listing-premium.spec.ts` (guest lock with no real contact in the page, pass holder sees the pin without using an unlock, visit and offer requests, duplicate refused, business accepts with a reply, customer sees it).
