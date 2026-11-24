# Functional audit — 2026-11-24

Starting origin/main: `5d0de62df89f26c377d5faa0c8ce37a426e71f92`. Clean isolated worktree; original checkout and demo DB untouched. Live checkout off; sandbox payments only; all accounts and data below are fictional.

## What was run

| Check | Result |
| --- | --- |
| `php artisan test` (API) | **414 passed, 9 skipped, 2284 assertions** |
| `npx playwright test` (E2E, marketplace ON, desktop + 390px mobile) | **49 passed** |
| `npm run lint` (oxlint) | pass — 6 pre-existing warnings, no errors |
| `npx tsc -b` | pass |
| `npm run build` | pass |
| MySQL row-lock concurrency | not run locally — covered by CI (see below) |

Everything above was re-run after the fixes below; the numbers are from the final run.

## Page and journey checklist

- [x] **Guest:** Home, header/footer/mobile navigation, property browse/detail/enquiry (`/listings` direct URL and refresh), directory home and all eight categories, search/filter URL state + refresh, login/reset, become PM; auth redirects.
- [x] **Customer:** Saved, interested, applications, visits, messages, notifications, profile, tenancy, pass (`/pass`); sandbox payment (created → paid), reveal/repeat/quota/expiry/renewal/reminders/report.
- [x] **Vendor:** Onboard, profile/verification, overview, services and moderation, banners and revisions, billing/renewal/downgrade, performance/date presets, notifications, support.
- [x] **Moderator:** Property applications/listings/users/reviews/coupons/settings/reports/audit-log; vendor verification, listing review, banner review. No billing grants or report resolution.
- [x] **Support:** Vendor read-only and marketplace report resolution; no private vendor contact, moderation or billing grant.
- [x] **Billing:** Vendor read-only, plan history and access grants; no private contact or content review.
- [x] **Super admin:** All staff functions, audit, category management API, ownership/conflict-of-interest restrictions.
- [x] **Property manager:** Overview, listings, leads, applications, tenants, dues, KYC, reviews, technicians, maintenance, announcements, visits, reports — all at 390×844 with no horizontal overflow.
- [ ] **Technician:** Not exercised in the browser. No technician fixture exists (`MarketplaceDemoSeeder` seeds none) and building one was out of scope for the smallest-change rule; the separate login and `/jobs/:id` routing are unverified here.

Route inventory from `webapp/src/App.tsx` (nested paths are relative to their parent):

`tech/login`, `admin/login`, `tech`, `jobs/:id`, `browse`, `listings`, `listings/:id`, `login`, `reset-password`, `become-pm`, `directory`, `directory/:categorySlug`, `directory/:categorySlug/:listingSlug`, `saved`, `interested`, `applications`, `visits`, `messages`, `messages/:id`, `notifications`, `profile`, `pass`, `vendor/onboard`, `vendor`, `profile`, `services`, `performance`, `banners`, `billing`, `notifications`, `support`, `tenant`, `pm`, `listings`, `leads`, `applications`, `tenants`, `dues`, `kyc`, `reviews`, `technicians`, `maintenance`, `announcements`, `visits`, `reports`, `admin`, `pm-applications`, `listings`, `users`, `reviews`, `coupons`, `settings`, `reports`, `audit-log`, `vendors`, `listing-review`, `banner-review`, `marketplace-reports`, `*`

## Confirmed defects and fixes

Each was reproduced in the browser or with a failing test **before** the fix, then re-run after.

1. **Guest, `/listings`: direct URL or refresh returned 404.** Expected property browse. Fixed by mapping the route to the existing `Browse` component (`webapp/src/App.tsx`); regression asserts the heading renders both on entry and after `page.reload()`.

2. **Property manager, `/pm/listings`, 390×844: horizontal document overflow.** Expected content fits the viewport. Fixed by letting the search/actions and listing header/actions wrap and constraining the card's flex child with `min-w-0` (`webapp/src/pages/pm/PmListings.tsx`). Regression asserts `scrollWidth <= innerWidth` at 390px.

3. **Moderator, `/admin/listing-review`: contact-leak warning failed normal-text contrast.** Measured in the browser at 12px: `rgb(214,69,69)` on white = **4.378:1**, below the 4.5:1 requirement. Fixed the warning component only (`webapp/src/components/marketplace/ui.tsx`, `text-brand-danger` → `text-red-700`). Regression computes the real contrast from computed styles and asserts ≥ 4.5.

4. **Vendor, `/vendor/services`: the first "Save" on a new service was a silent dead click.** The required Category `<select>` has no `<option>` until the category query resolves, so native validation blocked submission with no visible message and **no request was sent** (confirmed from the Playwright trace: the listing `POST` never appears). Nothing was persisted and the user got no feedback. Fixed in `webapp/src/pages/vendor/VendorServices.tsx` by disabling Save until the category list can supply a value; regression asserts `Draft saved. Submit it when you are ready.` and that exactly one draft row exists.

   A disabled button with no explanation is still bad feedback, so the blocked state now always states its reason next to the button (loading, or a category that no longer exists) and is linked to it with `aria-describedby`. If the category request fails, a "Try again" retry is offered instead of leaving the form permanently unusable; a separate regression aborts that request, asserts the reason and the retry, then resumes it and asserts Save re-enables.

5. **Guest/customer, directory → login: valid credentials returned 429.** Reproduced with a failing API test: 12 successful public category reads, then a login that should succeed returned 429. Laravel's numeric throttle middleware keyed every `throttle:N,1` route to the same unprefixed signature, so unrelated route groups shared one bucket. Fixed in `api/routes/api.php` by naming each marketplace counter (`marketplace-public`, `-reveal`, `-contact`, `-report`, `-vendor`, `-onboarding`, `-plans`, `-billing`, `-webhook`, `-admin`) **without raising any limit**. `MarketplaceThrottleIsolationTest` confirms browsing no longer consumes login attempts, that ten failed logins still block the eleventh, and that vendor reads do not consume onboarding/report attempts.

## UI/UX pass (accessibility and dead controls)

Measured in the browser at 1440 and 390 with axe (wcag2a/wcag2aa) rather than judged by eye. Every issue below was reproduced first and re-measured after the fix; the same 12 pages × 2 viewports now report **zero** serious or critical violations.

6. **Brand accent failed WCAG AA wherever it carried text.** `#f26b1d` on white measured **3.045:1** (needs 4.5), affecting the active nav item, the primary "Search" and "Log in" buttons, and the `.com` wordmark. `#d9580d` was no better at 3.924:1. Fixed at the token level in `src/index.css`: `brand-amber` is now `#b8480a` (5.29:1 on white, and it also clears canvas and the amber-soft tint), with the bright hue preserved as `brand-amber-bright` for the footer wordmark, where it sits on navy and clears the 3:1 large-text bar. `BTN_ORANGE` switched from dark ink to white text, since dark ink on the new shade is only 3.19:1.

7. **The home "Near Me" area select was inert markup.** It had no `value`, no `onChange`, and four hardcoded options, so choosing a neighbourhood changed nothing. The page was already fetching localities for the "popular localities" section and simply never used them here. Now bound to that real data with an "Any area" default and included in the search query.

8. **Six selects and all login inputs had no accessible name.** The Browse filters (sort, budget, type, BHK, furnishing, gender) used `<label>` elements with no `htmlFor`/`id`, so they were visually but not programmatically labelled — an axe `select-name` violation on a critical path. The home hero search, category and area controls and every field on `/login` relied on `placeholder` alone. All now have explicit names; the login fields also gained `autoComplete` hints.

9. **The vendor performance "By day" table could not be scrolled by keyboard.** A `max-h-72 overflow-auto` container with no focusable content is unreachable without a mouse; it is now a labelled, focusable region.

10. **The ad placeholder text measured 4.25:1 on its tinted background.** Switched to `brand-charcoal-soft` (7.15:1).

The axe sweep previously covered only the marketplace directory and vendor pages, which is exactly how a 3.05:1 accent and unlabelled selects on the highest-traffic pages (`/`, `/browse`, `/login`) survived. Those pages are now in the sweep, so a regression fails CI. A separate test drives the home search and asserts the area choice reaches the browse URL.

## Test-harness note (not a product change)

`/auth/login` legitimately allows 10 attempts/minute per IP. The browser suite must not spend that budget on fixture accounts, so `FunctionalBrowserSeeder` now mints Sanctum tokens into `E2E_TOKENS_FILE` and the spec signs in with them — the same pattern `E2eMarketplaceSeeder` already uses. The login limit itself is untouched and still covered by test 5 above.

The seeder only mints tokens when `E2E_TOKENS_FILE` is set, and Playwright's environment does not inherit the value `start-api.sh` exports for the API process. Relying on the ambient value made the suite pass locally (where the variable was set) and fail in CI (where it was not) with thirteen confusing "no browser token seeded" errors. The spec now passes the path into the seeder subprocess explicitly and asserts the file contains a fixture account, so a silent skip fails at setup instead of mid-journey.

## Environment limitations

- Local PHP 8.4.23 lacks Sodium. The standard Composer install failed; dependencies were installed from the lockfile with only `ext-sodium` ignored. No lockfile update. Firebase/JWT Sodium-dependent integration is **not** validated by this workaround.
- Docker socket access denied and no passwordless sudo, so **MySQL row-lock concurrency could not be run locally**. SQLite has no row locks and does not prove MySQL behaviour; `MarketplaceQuotaConcurrencyTest` self-skips with a message saying so. Duplicate-click and parallel-checkout behaviour *was* exercised over HTTP against SQLite, which validates the app-level idempotency but not InnoDB locking. **CI covers this gap:** the `api-mysql-concurrency` job runs that suite against a real MySQL service and passed on head `f24b6c7`, so the locking path is validated there rather than here.
- Mobile checks use Chrome with emulated viewport widths (1440 and 390), not physical devices.
- Mail is local log only. No real deliveries or payments were made; live checkout stayed off throughout.
- Technician journeys are unverified (no fixture), as noted above.
