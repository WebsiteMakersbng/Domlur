# Slice 9 — Plan downgrades

Branch `feat/marketplace-plan-downgrade`. Same flag as every marketplace slice (`MARKETPLACE_ENABLED`, default **off**); live checkout is untouched and stays off. All plans are sandbox plans.

## When does a downgrade happen?

A vendor's limits come from the plan window that is running. A window with **lower limits** than what the business has live can start later (a smaller sandbox plan bought while a bigger one is running chains after it; a manual grant works too). Until slice 9 nothing reduced the live items when it did.

New sandbox plan **Vendor Lite** (`vendor_lite_30d`: 2 services, 0 banners, ₹499). The vendor billing page lists the active vendor plans and `POST …/billing/orders` accepts `{ "plan": "<code>" }`. With no code the **default is the audience's oldest active plan** (`vendor_30d`), so existing checkouts behave as before.

## Before the lower window starts: preview and choose

- `GET /vendor/businesses/{vendor}/plan-transition` (any member): `null` when nothing lower is coming, otherwise the starting date, limits now and then, and for services and banners the live items oldest-first with `will_keep` per item, `will_pause`, and whether a choice is saved.
- `PUT …/plan-transition/selection` `{listing_ids, banner_ids}` and `DELETE …/selection` (owner only, not while suspended). Only items that are live right now and belong to this business can be named, and no more than the new limit (`422 invalid_selection` / `selection_too_large`; `409 no_upcoming_change`). Stored in `vendor_entitlement_keeps`; audited.
- UI: Billing → **Upcoming plan change**, with checkboxes capped at the new limit and a "Use the automatic choice" button.

## When the window starts (server-side, once)

`PlanTransitionService::applyDueFor()` runs when a started window has not been applied (`vendor_entitlements.transition_applied_at`):
- on every vendor portal request (`vendor.member` middleware) and before every quota-checked action (`QuotaGuard`), so it cannot be skipped by a stale page;
- **on the public marketplace reads** (`marketplace.transitions` middleware: categories, listings, listing detail, banners and their images, protected contact, reporting), so a lower-limit window is in force for visitors the moment it starts even when the scheduler is idle and the vendor never opens the portal. One indexed existence query when nothing is due; a failure is logged and never breaks the page;
- from the scheduled command `marketplace:plans:apply-transitions` (every minute). Like every Laravel schedule it only runs where `schedule:run` is invoked, which is why it is no longer the only trigger.

**If applying fails the public site fails closed.** `Vendor::publiclyActive()` requires the running window to have been applied (`transition_applied_at`), so a business whose due window could not be applied serves none of its listings or banners until a later run succeeds (the page still loads; one business failing does not stop the others). The staff marketplace routes apply due windows first too, so their counts agree.

All three call the same `applyDueFor()` with the same selection and fallback, and a window is stamped when applied, so whichever caller gets there first decides and the others change nothing.

It locks the vendor, keeps the vendor's selection (trimmed to the limit) and fills any free slot with the **fallback: oldest approved first** (listings by `published_at`, banners by the new `approved_at`, which revisions never change; the **lower id breaks ties**), and pauses the rest. Pending and draft items are untouched; a waiting revision of something that gets paused is closed. Windows with equal or higher limits pause nothing. The run is audited (ids only) and the members are notified.

## Paused items

New status `paused` (listings and banners; `paused_at`, `pause_reason`, `edited_while_paused`). A paused item is hidden from the public, **uses no slot**, and stays **editable** in place.

Resume (`POST …/listings/{id}/resume`, `…/banners/{id}/resume`) is allowed only when:
- the business is not suspended, is verified and has an active plan (`403` / `402`);
- a slot is free (`409 quota_exceeded`);
- listings: the category is still active (`422 category_unavailable`); banners: the schedule has not ended (`422 schedule_ended`) and no other approved banner holds the placement (`409 banner_slot_conflict`, other business not named; same placement lock as staff approval);
- **approval still holds**: an item that was **not edited while paused** is exactly what staff approved and goes straight back live; one that was edited goes back to **review** (and counts like a submission).

## Not in this slice

Automatic resume when capacity returns, choosing the order of paused items, e-mail warnings before the change (the in-app card is the notice), and staff tooling to override a vendor's choice.
