# Slice 6 — Report this listing and the Marketplace Reports queue

Branch `feat/marketplace-listing-reports`. Behind the same flag as every marketplace slice (`MARKETPLACE_ENABLED` / `VITE_MARKETPLACE_ENABLED`, default **off**): with it off the new routes answer 404 and nothing in the UI changes. Live checkout is untouched and stays off. Additive: one new table (`marketplace_reports`), no existing table altered.

## Customer: report a listing

`POST /api/v1/marketplace/listings/{slug}/report` (signed in, `throttle:10,1`). Body: `reason_code` (see `GET /marketplace/report-reasons`: spam, wrong_info, scam, unavailable, inappropriate, contact_issue, other) and optional `details` (≤1000 chars, **required** for `other`).

- Only a listing the public can see right now (`CatalogListing::eligible()`) can be reported; anything else is `404`.
- **One open report per person per listing** (`409 already_reported`). It is enforced by a unique `open_key` that is cleared when staff handle the report, so a database race cannot create duplicates and a handled report never blocks a new one.
- A vendor member cannot report their own business (`403 own_listing`).
- A report never changes the listing and never hides it. The audit entry (`marketplace.report_created`) stores ids and the reason code only; free text stays in the report row.
- Web: "Report this listing" under the contact box on the listing page. Signed-out visitors see a sign-in link.

## Staff: Marketplace Reports queue

Permission `marketplace.reports.handle` (super_admin and support; moderator and billing do not have it). Sidebar item "Marketplace Reports".

| Endpoint | What |
|---|---|
| `GET /admin/marketplace/reports?status=open\|resolved\|dismissed\|all` | Queue, oldest first for open; shows reporter **name only**, the listing, its vendor status and how many open reports that listing has. Never returns vendor contact, or reporter phone/email. |
| `POST /admin/marketplace/reports/{id}/resolve` | Needs a note (≥5 chars). |
| `POST /admin/marketplace/reports/{id}/dismiss` | Needs a note (≥5 chars). |

Handling is a conditional update, so two staff acting at once cannot both succeed (`409 invalid_state`). Both actions write `marketplace.report_resolved` / `marketplace.report_dismissed` with the actor and note.

**Separation of duties.** Resolving or dismissing a report does **not** take the listing down. Stopping live content remains `marketplace.content.stop` (moderators, super_admin); support cannot do it (tested). The queue shows the listing status and links to Listing Review for staff who hold that permission.

## Not in this slice

Reporter/vendor notifications, report counts shown to vendors, automatic hiding after N reports, and banner reports. Add them deliberately: each changes who learns what.
