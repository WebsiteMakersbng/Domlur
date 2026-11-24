# One-off database scripts

Not migrations and not seeders — small, explicit repairs run by hand when a local database is in a state a seeder
cannot fix. Nothing here runs automatically.

## `import-property-listings.php`

The local demo database at `api/database/local-demo.sqlite` was built with the marketplace seeders only, so the
property `listings` table was empty and `/browse` correctly reported "0 results" against it. `DatabaseSeeder` cannot
simply be re-run to fix that: it calls `City::create()`, which collides with the rows already present.

This imports just the missing property data — amenities, localities, one demo owner and the 3,399 listings plus their
photos from `database/seeders/data/flatx_data_unique.json` — leaving every marketplace table untouched.

```bash
cd api
DB_CONNECTION=sqlite DB_DATABASE=/absolute/path/to/local-demo.sqlite \
  php database/scripts/import-property-listings.php
```

Safe to re-run: each listing is keyed by its slug, so a second run imports 0 and skips everything. Verified against a
copy of the demo database before it was applied, and re-run afterwards to confirm it is idempotent.

Take a copy of the database first if it holds anything you care about.
