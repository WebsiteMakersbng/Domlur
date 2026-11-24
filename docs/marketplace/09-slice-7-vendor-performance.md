# Slice 7 — Vendor Performance (listing views and contact reveals)

Branch `feat/marketplace-vendor-performance`. Same flag as every marketplace slice (`MARKETPLACE_ENABLED` / `VITE_MARKETPLACE_ENABLED`, default **off**); live checkout is untouched and stays off. Additive: two new tables, nothing existing altered.

## Endpoint

`GET /api/v1/vendor/businesses/{vendor}/performance?from=YYYY-MM-DD&to=YYYY-MM-DD` (default: last 30 days ending today, UTC; at most 366 days; dates cannot be in the future).

Ownership is the existing `vendor.member` middleware: a business you are not a member of is **404** (never 403), and staff roles do not get portal access. Every query is pinned to the listing ids of that one vendor. The response is **aggregate counts only**: totals, a per-day series and a per-listing breakdown. It never contains customer ids, names, emails, phones or the business's private contact.

## What is counted

| Metric | Source | Meaning |
|---|---|---|
| **Contact reveals** | existing `customer_contact_reveals` (slice 4), grouped by `revealed_at` day | A customer unlocked this business's contact, **once per customer per pass period** (repeat opens are free and not recorded). It does **not** mean they called, messaged or booked, and the UI says so. Reliable for all dates since slice 4. |
| **Listing views** | new `catalog_listing_daily_views` (listing, day, counter) | Public page loads of `GET /marketplace/listings/{slug}` for a publicly visible listing. Reloads count again (not unique visitors). Not counted: HEAD requests, obvious crawlers/link previews (UA match), the business's own members, unavailable listings. Stored as a daily counter (atomic upsert): no visitor id, IP or user agent is kept. A tracking failure is logged and never breaks the public page. |

Views were **not tracked before this slice**. `marketplace_metric_starts` records the day counting began (the migration date). Days before it are returned as `views: null` ("not recorded") and left out of the total; a range wholly before it is flagged `range_fully_untracked` and the page shows an explanatory empty state instead of zeros. Contact reveals are still shown for those dates.

## Web

Vendor portal → **Performance**: date presets (7/30/90 days) and custom from/to, two totals, a per-listing table and a per-day table.

## Not in this slice

Unique-visitor counts, search impressions, click-throughs, exports, and comparing periods. Counts are UTC-day based.
