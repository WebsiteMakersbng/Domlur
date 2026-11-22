# Slice 4 — Checkout UI and protected contact reveal

Status: sandbox only. `MARKETPLACE_ENABLED`, `MARKETPLACE_LIVE_CHECKOUT` and `MARKETPLACE_BILLING_SIMULATOR` stay **off by default**.
The webapp pages only exist when the build sets `VITE_MARKETPLACE_ENABLED=true`.

## Contact reveal API (marketplace only)

| Method | Path | Behaviour |
|---|---|---|
| POST | `/marketplace/listings/{slug}/reveal-contact` | Spends one distinct unlock (free if this listing is already unlocked in the current period) and returns the contact |
| GET | `/marketplace/listings/{slug}/contact` | Re-opens a contact already unlocked this period. Never charges and never unlocks (409 `not_revealed` otherwise) |

Every request, including repeats, re-checks: signed in (401), an active customer pass (402 `plan_required`), and a listing that is
eligible right now (published, live, not expired, vendor verified and inside a paid window; otherwise 404). A listing whose business
has no contact answers 409 `contact_unavailable` **before** anything is charged. The 11th distinct unlock in a period is 402
`reveal_quota_exceeded` with the quota; contacts already unlocked in that period still reopen. A new pass period starts a fresh allowance.

Responses carry `Cache-Control: private, no-store, max-age=0`, `Pragma: no-cache`, `Vary: Authorization, Cookie`, on success and on
every error. The contact is never in any public catalog response (tests assert this for the listing, list and category endpoints).
The existing property contact flow (`POST /listings/{id}/reveal-contact`) is untouched and has its own quota.

Concurrency: `CustomerEntitlementService::consumeReveal()` locks the pass row, so two requests for the last unlock cannot both succeed.
`MarketplaceRevealConcurrencyTest` proves it with real parallel processes on MySQL (runs in the `api-mysql-concurrency` CI job).

## Webapp

- `/pass` (signed in): pass state, expiry, usage (x of 10), payment history, and **Get pass / Renew** button; sandbox checkout panel
  showing the server-reported status: awaiting, **pending**, **failed** (retry allowed) and **confirmed**. Early renewal text explains that
  30 days are added after the current expiry, with a fresh allowance from then.
- Directory listing: signed-out visitors see a sign-in prompt (nothing contact-related is fetched); signed-in customers without a pass are
  sent to `/pass?return=<listing>`. After a **confirmed** checkout started from a listing, the customer is returned to that listing.
  The return path is accepted only if it is a `/directory/<category>/<listing>` path (no open redirect). Opening a page never spends an unlock;
  only the Reveal button does. The contact is held in memory only (no persisted query cache).
- `/vendor/billing`: plan, expiry, usage meters (listings x of 5, banner x of 1), Renew button (owner only, verified, not suspended),
  checkout panel and payment history.
- Sandbox payments use the server's simulator (signed events through the real webhook path). With the simulator off the panel says so.

## Tests

- API: `MarketplaceContactRevealTest` (17): auth, unpaid, expired, scheduled pass, ineligible listings (draft, future, expired, suspended
  vendor, unpaid vendor), no-contact refusal without charge, 10 distinct + repeat free, per-customer allowances, renewal fresh period,
  no-store headers, no contact in public responses, flag off, property flow unaffected.
- MySQL: `MarketplaceRevealConcurrencyTest` (last unlock race, same-listing race, both-fit).
- Browser (Playwright, `npm run e2e`): browse -> sign in -> pass needed -> checkout (pending, failed, retry, confirmed) -> return to listing ->
  reveal -> reload -> free reopen; unpaid; expired; 10-then-refused with free reopen; parallel last-unlock requests; no-store headers;
  customer and vendor early renewal; return-link safety. Runs against a disposable SQLite API (`webapp/e2e/start-api.sh`) with the
  marketplace and simulator on for that process only. CI job: `e2e`.

## Not in this slice / before launch

- Real prices, a live gateway, refunds, automatic renewal.
- Contact reveal on other surfaces (category cards); native mobile app.
- Product call: an expired pass also hides contacts unlocked earlier (current rule). Decide whether past unlocks should stay readable.
- Existing behaviour noticed, not changed: unnamed `throttle:N,1` routes share one per-IP bucket, so `/auth/login` (10/min) is also
  consumed by browsing requests from the same IP. The e2e suite avoids it with seeded tokens.
