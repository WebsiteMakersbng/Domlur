# Domlur.com — demo runbook

Everything needed to get the app running in front of a client.

---

## 0. The release APK

A signed-for-sideload release build lives at:

```
build\app\outputs\flutter-apk\app-release.apk
```

Release build means **no debug banner and no yellow/black overflow stripes** — those only
appear in debug. Install it once and it stays on the phone:

```bash
adb install -r build\app\outputs\flutter-apk\app-release.apk
```

**It is built to talk to `http://localhost:8080` via the USB tunnel.** So before opening the
app from the launcher icon, the cable must be connected and the tunnel up:

```bash
adb reverse tcp:8080 tcp:80
```

`run.bat` does that for you — running it once per session is enough, even if you then open
the app by tapping its icon rather than through Flutter.

> If you want the app to work **without the cable**, add the firewall rule in section 1 and
> rebuild with `--dart-define=API_BASE=http://<your-ip>/flatxhub/api`.

---

## 1. Run it in development

Double-click **`run.bat`**, or from a terminal in the project folder:

```bash
run.bat
```

**Keep this terminal open.** After any code change press **`r`** to hot reload in under a
second, or **`R`** for a full restart. Closing it and re-running costs a ~3 minute rebuild.

That's the whole procedure. The launcher handles the rest:

1. Finds `adb` (SDK path, env vars, or PATH)
2. **Starts Apache and MySQL** if they aren't already running
3. Waits for a phone, and walks you through Developer options / USB debugging if needed
4. Picks a working connection and **proves it works** before launching
5. Starts the app pointed at the right address

If it can't proceed it tells you exactly what to fix rather than dying with a blank screen.

**Re-run `run.bat` whenever you change or replug the phone.** The USB tunnel dies with the
connection — that is the single most common cause of "cannot reach server".

### Connection modes

Auto mode tries these in order and uses the first that actually works:

| Mode | How it works | Needs |
|---|---|---|
| **usb** *(default)* | Tunnels the phone's `localhost:8080` to this PC's port 80 | Just the cable. No Wi-Fi, no firewall change. |
| **tether** | Phone shares a network over USB; PC gets an address on it | "USB tethering" ON in phone settings |
| **wifi** | Phone reaches this PC's Wi-Fi address | Same Wi-Fi **and** an inbound firewall rule |

Force one if you need to:

```bash
run.bat usb
```

```bash
run.bat tether
```

```bash
run.bat wifi 192.168.1.5
```

Preflight only, without launching:

```bash
run.bat check
```

### Untethered demo (client holding the phone)

USB mode needs the cable. To go wireless you have two options:

**Easier — USB tethering.** No admin rights, no firewall change. Turn on
*Settings → Connections → Mobile Hotspot and Tethering → USB tethering*, then `run.bat`.
Still needs the cable, but it survives Wi-Fi problems entirely.

**Fully wireless — Wi-Fi mode.** Needs a one-time firewall rule. Your Wi-Fi is classified
*Public*, and Windows blocks inbound port 80, so without this the phone cannot reach Apache.
Run **once** in an **Administrator** PowerShell:

```bash
New-NetFirewallRule -DisplayName "Domlur.com Apache 80" -Direction Inbound -Protocol TCP -LocalPort 80 -Action Allow -Profile Private,Public
```

Then `run.bat wifi`. Note the laptop's IP **changes on a different network** — at the client's
office, re-run `run.bat wifi` and it will re-detect.

---

## 2. Demo click-path

A route that shows the product's strengths in order:

1. **Explore feed** — 260 live listings, "Posted 12 minutes ago", real photos.
   Point out the three post types: *Flat Available*, *Flatmate Wanted*, *Room Available*.
2. **Move-in cost** on every card — rent + deposit + maintenance, already totalled.
   *NoBroker and FlatX both make you work this out yourself.*
3. **Tap a listing without signing in** — full detail, all photos, itemised cost breakdown
   showing **Brokerage: Zero**. *FlatX blocks this behind a login wall; we don't.*
4. **Filters** — Looking-for, BHK, budget slider, furnishing, locality, amenities.
5. **Sort** — Relevance / Newest / Price.
6. **Show contact** → prompts sign-in. Phone `9876543210`, OTP **`123456`** (auto-filled in demo mode).
7. **Reveal 5 contacts, then a 6th** — the quota wall and upgrade prompt fire.
   *This is the revenue model: browsing free, contact reveals metered.*
8. **Smart Matches** — set lifestyle preferences, then show scored results:
   *"85% match · both vegetarian, both non-smokers, both early risers."*
9. **Post a listing** with photos → appears in My Listings → **Bump** → back at the top of the feed.

---

## 3. If something breaks

| Symptom | Cause | Fix |
|---|---|---|
| "Cannot reach the server" | Tunnel dropped after replug | Re-run `run.bat` |
| No device found | Cable is charge-only, or USB debugging off | Data cable; enable USB debugging |
| "unauthorized" | Prompt not accepted | Unlock phone, tap "Allow USB debugging" |
| Blank feed | MySQL stopped | `run.bat` restarts it automatically |
| Photos missing | Apache stopped | `run.bat` restarts it automatically |
| "OTP expired" | Code already used | Request a new one — each is single-use by design |
| Device drops mid-build | Flaky cable | Swap cable; keep the phone still and unlocked |

Reset the demo data at any time (drops and re-seeds everything):

```bash
C:\xampp\php\php.exe C:\xampp\htdocs\flatxhub\db\seed.php
```

---

## 4. What is real vs stubbed

**Real** — MySQL persistence, phone+OTP auth with bearer tokens, all filters/sort/pagination
server-side, photo upload to disk, favourites, contact-reveal quota enforcement, compatibility
scoring, bump, delete, ownership checks.

**Stubbed for the demo** — OTP is always `123456` (no SMS gateway; swap the driver in
`api/config.php`), Pro upgrade shows "coming soon" (no payment gateway), no map view, no chat.

**Not built** — public website / SEO pages, admin moderation panel (use phpMyAdmin), iOS.

---

## 5. Going to production later

PHP is not a blocker for release — only the hosting changes:

| Demo | Release |
|---|---|
| XAMPP on this laptop | Shared host or VPS — same files uploaded |
| `http://localhost:8080` | `https://api.yourdomain.com` |
| `usesCleartextTraffic="true"` | Removed — Play Store requires HTTPS |
| `--dart-define=API_BASE=...` | Same flag, different value |

Before a real launch you would also add: real SMS OTP (needs DLT registration in India),
rate limiting, image optimisation, and database backups.

---

## 6. Project layout

The repo is now a monorepo — this Flutter app is one of three sibling
projects (`api/`, `webapp/`, `mobile/`), not the repo root:

```
C:\Users\Sandy\Desktop\flatx\             Repo root
  api\                    Laravel 12 API — the CURRENT backend
  webapp\                 React/Vite SPA
  mobile\                 THIS Flutter app
    run.bat               launcher (double-click this)
    lib\core\             theme (brand), api client, config, formatters
    lib\models\           listing, user, preferences
    lib\services\         flatx_api.dart — every endpoint
    lib\providers\        riverpod state
    lib\screens\          home, detail, login, favorites, matches, post, profile
    lib\widgets\          listing_card, filter_sheet, common
    assets\branding\      Domlur.com logo + wordmark
  tools\launch.ps1        shared launcher logic (used by mobile\run.bat)
```

**Important — everything below this point describes the ORIGINAL demo setup**,
built against a standalone XAMPP/PHP backend (`C:\xampp\htdocs\flatxhub\`),
**not** the Laravel API now in `api\`. This Flutter app has not yet been
rewired to talk to the current API — `lib\core\config.dart` still points at
`http://localhost:8080/flatxhub/api`. Treat this section as historical until
that rewiring happens.

```
C:\xampp\htdocs\flatxhub\          Legacy demo backend (superseded by api\)
  api\index.php          front-controller router
  api\routes\            auth, listings, favorites, matches, me, misc
  api\lib\               db, auth, response, listings (serialization)
  db\schema.sql          schema
  db\seed.php            demo data generator
  uploads\seed\          30 interior photos, served locally
```
