# Slice 1 — Catalog

Branch `feat/marketplace-catalog`. Additive only: three new tables, new routes, new frontend pages. No existing table, route, property contact rule or rent-payment code was changed.

## Feature flag (default OFF)

| Where | Setting | Effect when off |
|---|---|---|
| API | `MARKETPLACE_ENABLED=false` (`config/marketplace.php`) | Every `/marketplace/*` and `/admin/marketplace/*` route returns `404 not_found` |
| Web | `VITE_MARKETPLACE_ENABLED=false` (`src/lib/flags.ts`) | `/directory*` routes are not registered; Home category cards keep the original keyword-search behaviour |

## Local setup

```bash
cd api
php artisan migrate                                   # 3 additive migrations
php artisan db:seed --class=MarketplaceCategorySeeder # 8 categories, idempotent, safe anywhere
php artisan db:seed --class=MarketplaceDemoSeeder     # fictional demo listings; refuses to run in production
# api/.env       MARKETPLACE_ENABLED=true
# webapp/.env.local   VITE_MARKETPLACE_ENABLED=true
```

Rollback: `php artisan migrate:rollback --step=3` (verified on an isolated copy). Seeders never overwrite staff edits (rows are matched by slug / (category,key) and only created when missing).

## Data model

- `catalog_categories` — `slug` (unique, **immutable**), `name`, `description`, `icon`, `sort_order`, `archived_at`.
- `catalog_field_definitions` — typed attributes per category: `key`/`type` immutable; `type` ∈ `text|number|select|multiselect|boolean`; `options`, `is_required`, `is_filterable`, `archived_at`.
- `catalog_listings` — `category_id`, `city_id`, `locality_id`, `title`, `slug`, `summary`, `description`, `attributes` (JSON, validated by `AttributeValidator`), `status`, `published_at`, `expires_at`, `refreshed_at`. **Holds no contact data**; vendor ownership is added in slice 2.

**Eligible** (the only definition of "public", `CatalogListing::scopeEligible`): `status = published` AND `published_at <= now` AND (`expires_at` null OR in the future) AND category not archived. All public reads and all counts use it.

State transitions in this slice: none are exposed yet (listing writes arrive in slice 2). Categories: active ⇄ archived (reversible, never deletes).

## Public API (no auth, throttled 120/min)

All responses use the existing `{ok, data, meta, error}` envelope.

| Endpoint | Returns |
|---|---|
| `GET /marketplace/categories` | `[{slug,name,description,icon,listing_count}]` — real counts of eligible listings, active categories only |
| `GET /marketplace/categories/{slug}` | `{category, filters:[{key,label,type,options}], localities:[{id,slug,name,listing_count}]}` — only filterable fields and only localities that have eligible listings |
| `GET /marketplace/listings` | Paginated cards. Query: `category`, `locality` (slug), `q`, `sort=recent\|title`, `page`, `per_page` (capped at 48), `attr[key]`, `attr[key][min]`, `attr[key][max]` |
| `GET /marketplace/listings/{slug}` | One listing (adds `description`) |

Card/detail fields are an **explicit allowlist** (`CatalogPresenter`): `id, slug, title, summary, category, city, locality, attributes[{key,label,type,value}], published_at, refreshed_at` (+ `description` on detail). No contact, owner, vendor, internal status or expiry field exists in the payload.

Errors: `404 category_not_found`, `404 listing_not_found` (also for draft/pending/rejected/archived/expired/not-yet-live), `404 not_found` (flag off), `422 validation_error`.

## Admin API (super admin only; slice 2 introduces finer permissions)

`GET|POST /admin/marketplace/categories`, `PUT /admin/marketplace/categories/{id}` (slug not editable), `POST .../{id}/archive|restore`, `POST .../{id}/fields`, `PUT /admin/marketplace/fields/{id}`, `POST /admin/marketplace/fields/{id}/archive`. Moderators, property managers and tenants get `403`; guests `401`. Every change is written to the audit log (`marketplace.category_created|updated|archived|restored`, `marketplace.field_created|updated|archived`).

**Adding a ninth category needs no code change**: `POST /admin/marketplace/categories {"name":"Pet Care"}` → slug `pet-care` → appears in the public catalog and on the homepage with a real count of 0 (covered by `test_super_admin_adds_a_ninth_category_without_any_code_change`).

## Frontend

Home "Popular Categories" keeps the same eight cards/layout but, with the flag on, renders them from the catalog (stable slugs, real counts, any new category appears automatically) and links to `/directory/{slug}`. New pages: `/directory` (all categories), `/directory/:categorySlug` (keyword, locality, per-category attribute filters, sort, pagination; filters live in the URL), `/directory/:categorySlug/:listingSlug` (detail). Loading skeletons, empty, error-with-retry, labelled controls, `aria-live` result count, visible focus rings, mobile layout. **`/l` is not used.**

## Accessibility notes (shared layout)

Found during the keyboard-only run and fixed in `components/layout/Layout.tsx`: a **Skip to main content** link (header dropdowns open on focus and add ~12 Tab stops), and **focus moves to the page content after each client-side navigation** (otherwise it fell back to `<body>` and the next Tab restarted at the top of the header). The number-range filters no longer rewrite the URL or reset pagination when merely tabbed through. These affect every page that uses the shared layout, not only the directory.

## Known limits / next

- Attribute lists are provisional starters pending client sign-off (baseline Q2).
- Listing writes, vendor ownership, banners, permissions: slice 2. Plans/billing: slice 3 (blocked on baseline Q3–Q5). Protected contact reveal: slice 4. This slice deliberately exposes no contact information anywhere.
- Verified in a real browser against the local API (details in the PR description): flag OFF homepage (original keyword cards, `/browse` link, zero marketplace requests, `/directory*` → 404); flag ON homepage, category page + filters, detail page, draft → 404; `/directory` index and detail page at 375px (no horizontal overflow); a keyboard-only flow (Tab / Enter only) from the homepage to a listing detail; and a super admin adding a ninth category that then appears in `/directory`.
- Not exercised: screen readers, the browser Back shortcut inside the preview pane, and any production-like host.
