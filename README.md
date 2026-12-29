# Domlur.com

Find flats, rooms and flatmates without a broker fee.

This is a monorepo of three independent sub-projects, plus shared tooling:

```
api/       Laravel 12 API — the single backend all clients talk to
webapp/    React + Vite + TypeScript SPA (public site, tenant/PM/admin portals)
mobile/    Flutter app (Android/iOS/desktop)
tools/     Shared dev/ops scripts (device launcher, deploy scripts)
```

Each sub-project owns its own dependencies, config, and `.gitignore` — treat
them as separate apps that happen to live in one repo, not one shared build.

## Where to start

- **Backend work** — `api/`. Laravel 12, Sanctum auth, `{ok,data,meta,error}`
  response envelope. `php artisan test` runs the suite.
- **Web frontend** — `webapp/`. `npm run dev` for local dev, `npm run build`
  for production. Talks to the API via `VITE_API_BASE_URL`.
- **Mobile app** — `mobile/`. Double-click `mobile/run.bat` to build and run
  on an attached Android device (handles the USB tunnel, XAMPP/Apache, and
  device detection automatically — see `mobile/DEMO.md`).

  ⚠️ **Not yet wired to `api/`.** The Flutter app currently targets a
  separate, older XAMPP/PHP backend (`lib/core/config.dart`'s default
  `API_BASE`). Rewiring it to the current Laravel API is planned but not
  done — see `mobile/DEMO.md` for the full context.

## Deployment

Production runs on Hostinger shared hosting. Deploy scripts live in `tools/`
as `deploy*.py` (gitignored — they're environment-specific and not meant to
be shared or committed).
