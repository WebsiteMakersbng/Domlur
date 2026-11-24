# Slice 8 — Editing banners (live edits go through review)

Branch `feat/marketplace-banner-edit`. Same flag as every marketplace slice (`MARKETPLACE_ENABLED`, default **off**); live checkout is untouched and stays off. Additive: one new table, `catalog_banners` is not altered.

## Vendor: Edit on Banner Ads

`POST /vendor/businesses/{vendor}/banners/{banner}` (existing route) now handles every editable state. You can change the artwork (optional), alt text, destination link and schedule (title too).

| Banner status | What Edit does |
|---|---|
| draft | edits in place (unchanged) |
| rejected | edits in place and returns it to draft (unchanged) |
| **approved (live)** | **stages a revision**; the public keeps the approved version |
| pending first review, stopped | locked (`409 locked`) |

Revision rules:
- At most **one pending revision per banner** (unique `pending_for`, race-safe). Editing again replaces the waiting one (and deletes the replaced artwork file).
- Same validation as a new banner (`rules()` / `extraChecks()` are reused: https public link, no messaging/IP links, alt ≥5 chars, JPG/PNG/WebP ≤1 MB, 600–2000 px wide strip, schedule ends in the future and ≤90 days).
- `422 no_changes` when nothing differs from the live banner.
- Business rules checked on the server: suspended business → `403 vendor_suspended`; not verified → `403 vendor_not_verified`; no active plan → `402 no_active_plan`. The banner already holds its plan slot, so editing never uses another one (a new banner still cannot exceed the limit).
- A schedule overlapping another approved banner in the placement is refused early (`409 banner_slot_conflict`, without naming the other business) and checked again at approval.
- `POST …/banners/{banner}/revision/withdraw` cancels a waiting change. Withdrawing/ending the banner or a staff stop also closes a waiting change.

Ownership is unchanged: the `vendor.member` middleware plus scoped bindings make another business's banner (or its artwork) a **404**; staff roles get no portal access. Revision artwork is on the private disk and is streamed only to the owner (`…/revision/image`) or to content reviewers (`/admin/marketplace/banner-revisions/{id}/image`); paths are never serialised.

## Staff approval

The banner review queue now also lists **changes to live banners** (`kind: "revision"`, with a "Live now" comparison). `marketplace.content.review` can approve or reject them:
- `POST /admin/marketplace/banner-revisions/{id}/approve`: same placement-wide lock and conflict rule as a new banner, re-read under row lock; applies the new values (and swaps the artwork, deleting the old file). Separation of duties applies (members of the business get `403 conflict_of_interest`). A second decision is `409`.
- `POST …/reject` needs a written reason; the vendor is notified and sees the reason. The live banner is untouched.

While a change waits or after it is rejected, the public strip keeps showing the last approved banner for as long as it stays eligible (`showable()` is unchanged).

## Rejected → correct → resubmit

The vendor's banner list returns `revision` (pending or rejected, with `review_reason`). Editing again starts from the rejected values (the rejected artwork carries over unless a new file is uploaded) and files a fresh pending revision. The UI offers "Correct and resubmit".

## Not in this slice

Editing a banner that is still waiting for first review (withdraw it, then edit), changing the placement, and revision history views.
