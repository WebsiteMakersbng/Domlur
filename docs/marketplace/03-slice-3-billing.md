# Slice 3 — Sandbox billing (customer and vendor plans)

Status: sandbox only. No live payment gateway exists in this slice. `MARKETPLACE_ENABLED`, `MARKETPLACE_LIVE_CHECKOUT`
and `MARKETPLACE_BILLING_SIMULATOR` all default to **off**.

## Plans (placeholder prices — to be agreed before launch)

| Code | Audience | Duration | Price (paise) | Allowance |
|---|---|---|---|---|
| `customer_30d` | customer | 30 days | 9900 | 10 **distinct** contact reveals per plan period |
| `vendor_30d` | vendor (per business) | 30 days | 99900 | 5 active listings + 1 active banner |

Plans live in `marketplace_plans`. A purchased window snapshots its limits, so a later price or allowance change never
alters access that was already paid for. Renewal is **manual**: nothing is charged automatically.

## Rules

- **Access only after server-verified payment.** Creating an order grants nothing. Only a signed provider event that
  `PaymentEventProcessor` accepts can mark an order paid, and that is the only code path that grants or extends access.
  The browser/app never reports payment success.
- **Early renewal adds 30 days to the existing expiry** (the new window starts when the last one ends). **Late renewal**
  (nothing running) starts at the moment payment is verified. The renewal preview is returned with the plan summary.
- **Separate from rent.** Own tables (`marketplace_*`), own routes, own secret (`MARKETPLACE_BILLING_WEBHOOK_SECRET`).
  The rent webhook and `rent_payments` are never touched; a test proves a marketplace event leaves `rent_payments` alone
  and that the rent webhook rejects the marketplace signature.
- **Reveal allowance is per plan period and per distinct listing.** Re-revealing the same listing in the same window is
  free; the 11th distinct listing is refused with `reveal_quota_exceeded` (402). Renewal starts a fresh allowance.
  `CustomerEntitlementService::consumeReveal()` is ready; the catalog contact-reveal endpoint itself is Slice 4.
- Vendor purchases: owner only, business must be verified, suspended businesses are read-only. Any member can view billing.

## Webhook processing (safe under repeats and reordering)

`POST /api/v1/marketplace/billing/webhooks/sandbox`, public, credential = `X-Marketplace-Signature` (HMAC-SHA256 of the raw
body with the billing secret). No secret configured → 503 `billing_not_configured`; bad/missing signature → 400.

1. Every event is stored once: unique `(provider, event_id)`, `insertOrIgnore` then `lockForUpdate`. A repeat of a
   finished event returns 200 `duplicate` with no side effects, including when two deliveries race.
2. An event for an order we do not know yet is kept as `unmatched` (202) and processed normally when the provider retries.
3. Order state machine: `created → pending → paid`, `created|pending → failed`, `failed → paid` (payer retried).
   `paid` is final: a later `failed` or `pending` is ignored. A late `pending` never overwrites `failed`.
4. A paid event must carry an integer amount and currency equal to the order's, else it is `rejected` and grants nothing.
5. A second payment (different payment id) on an already-paid order grants nothing and is audit-logged
   (`marketplace.duplicate_payment`) for a manual refund.
6. Fulfilment runs inside the event transaction under row locks (vendor row or payer row), and `order_id` is unique on both
   entitlement tables, so one order can never produce two windows.

## Endpoints

| Method | Path | Who |
|---|---|---|
| GET | `/marketplace/billing/plans` | public (flag on) |
| GET | `/marketplace/billing/customer` | signed-in: plan, access, renewal preview, recent orders |
| POST | `/marketplace/billing/customer/orders` | signed-in; optional `Idempotency-Key` |
| GET | `/marketplace/billing/orders/{order}` | the payer only |
| POST | `/marketplace/billing/orders/{order}/sandbox-payment` | payer only; 404 unless the simulator is on and a secret is set |
| POST | `/marketplace/billing/webhooks/sandbox` | signed event |
| GET | `/vendor/businesses/{vendor}/billing` | members |
| POST | `/vendor/businesses/{vendor}/billing/orders` | owner of a verified, non-suspended business |
| GET | `/vendor/businesses/{vendor}/billing/orders/{order}` | members |
| GET | `/admin/marketplace/billing/orders[/{order}]` | `marketplace.billing.view` |

`POST …/orders` reuses an open order (60 minutes) and honours `Idempotency-Key`, so double-taps and retries do not create
duplicate orders. With `MARKETPLACE_LIVE_CHECKOUT=true` creation returns 503 `live_checkout_unavailable`, because no live
gateway is built. The simulator does not mark anything paid itself: it signs an event and sends it through the exact
webhook path.

## Reminders

`marketplace:billing:remind-expiring` runs hourly (does nothing while the marketplace is off). For the **latest** window
of each customer and each business it sends an in-app notification and an email at 7, 3 and 1 day before expiry; vendor
reminders go to every member of the business.

- Once per threshold: `marketplace_expiry_reminders` is unique on `(kind, window, recipient, days_before)`, each channel has
  its own sent-at stamp, so reruns and overlapping runs never repeat a reminder, and a failed email step is retried
  without repeating the in-app one.
- A missed run catches up with the single current threshold, not several at once.
- Renewing early silences the old window; the renewal window gets its own reminders later.
- Recipients can switch off marketplace notifications via `notification_preferences.marketplace`.

## Tests

`tests/Feature/MarketplaceBillingTest.php` (42 tests): both plan types; pending, failed and retried payments; duplicate
webhooks; out-of-order events; amount/currency mismatch; second payment; unmatched events; signature handling;
simulator and live-checkout flags; early and late renewal for both plans; reveal allowance; vendor purchase rules;
staff permissions; rent separation; reminders at 7/3/1 including duplicates and catch-up.
`tests/Feature/MarketplaceBillingConcurrencyTest.php` races real processes on MySQL (same event twice, two paid events
for one order, paid vs failed). It is skipped without a disposable database and runs in the `api-mysql-concurrency` CI job.

## Not in this slice

- Billing UI in the webapp.
- The catalog contact-reveal endpoint (Slice 4), which must call `consumeReveal()`.
- A live gateway, refunds and automatic renewal.
- An order-expiry job: abandoned `created`/`pending` orders stay as they are (they grant nothing).
- Final prices.

## Before launch

1. Agree real prices and allowances, update `marketplace_plans`.
2. Build and review the live gateway adapter; set `MARKETPLACE_BILLING_WEBHOOK_SECRET` per environment.
3. MySQL concurrency job green on the PR head.
4. Decide refund handling for `marketplace.duplicate_payment` audit entries.
5. Keep `MARKETPLACE_ENABLED=false` until all of the above.
