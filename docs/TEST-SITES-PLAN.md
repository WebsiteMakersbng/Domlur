# Test sites for PG360 and MyHomeEntry: plan (nothing built yet)

Status: files written on branch `feat/test-sites-pg360-myhome`. NOTHING has been run on the server. Approved plan, read-only checks done (see section 6).

## 1. Goal

| Project | Test URL | Database | Deploys from |
|---|---|---|---|
| PG360 | https://pg-test.renthub360.in/pg-manager | new empty MySQL (migrations only) | push to `dev/pg360` |
| MyHomeEntry | https://myhome-test.renthub360.in/flat-manager | new empty MySQL (`schema.sql` only) | push to `dev/myhomeentry` |

Same code and base paths as live (`/pg-manager`, `/flat-manager`), so a test build behaves like the live build. The test copies share nothing with live: not a container, a network name, a router name, a data folder, a secret or a database.

## 2. How each project runs today (from the repo)

- **PG360** (`property-portal/pg360/docker-compose.prod.yml`): project `renthub360-pg`, services mysql, mongodb + mongodb-init, backend (Node/Prisma, port 4000), frontend (nginx). Data in `/opt/renthub360-pg-data/{mysql,mongo,uploads}`. Traefik routers `pg360-api`, `pg360-web`, middleware `pg360-strip`, network `hostedapps_default`. Settings come from a server-only `.env`.
- **MyHomeEntry** (`property-portal/myhomeentry/myhomeentry/docker-compose.prod.yml`): project `renthub360-myhome`, services mysql, backend (PHP, alias `myhome-backend`), frontend (nginx proxying `/api` and `/uploads`). Data in `/opt/renthub360-myhome-data/{mysql,uploads}`. Router `myhome-web`, middleware `myhome-strip`. Schema is loaded by running `server-php/database/schema.sql` (CREATE TABLE IF NOT EXISTS).
- Live TLS: the main site's router uses `tls.certresolver=challenger`. PG360 and MyHome reuse the main domain's certificate (`tls=true`), which does not cover a new subdomain.

## 3. Isolation: every name that must differ

| Thing | Live | PG360 test | MyHome test |
|---|---|---|---|
| Compose project | `renthub360-pg` / `renthub360-myhome` | `pg360-test` | `myhome-test` |
| Services | mysql, backend, frontend | `pgt-mysql`, `pgt-backend`, `pgt-frontend` | `mht-mysql`, `mht-backend`, `mht-frontend` |
| Server folder | `/opt/renthub360-pg` | `/opt/pg360-test` | `/opt/myhome-test` |
| Data folder | `/opt/renthub360-pg-data` | `/opt/pg360-test-data` | `/opt/myhome-test-data` |
| Traefik routers | `pg360-api`, `pg360-web` | `pgt-api`, `pgt-web` | `mht-web` |
| Traefik middlewares | `pg360-strip` | `pgt-strip`, `pgt-noindex` | `mht-strip`, `mht-noindex` |
| Backend DNS name | (service name `backend`) | `pgt-backend` only | alias `myhome-backend`, scoped to the test project's own network (nginx.conf needs that name; it cannot resolve to the live backend) |
| Database | live MySQL volume | new volume, new user | new volume, new user |
| `.env` | live secrets | fresh random secrets | fresh random secrets |

Why the unique service names: `hostedapps_default` is shared by many apps. A second service literally called `backend` there would make bare hostnames ambiguous, the exact problem the MyHome compose file already warns about.

MongoDB is **not** included in the PG360 test stack. The backend uses Prisma + MySQL. About 50 legacy Mongoose model files exist, but a search finds no `mongoose.connect` or Mongo URI anywhere. If the first health check shows otherwise, Mongo is added then. (Saves about 768 MB of RAM.)

## 4. What gets added to the repo (a PR; I show it before merging)

1. `property-portal/pg360/docker-compose.test.yml` and `property-portal/myhomeentry/myhomeentry/docker-compose.test.yml`: the names above, test data folders, `X-Robots-Tag: noindex,nofollow` middleware, and a Traefik router with `tls.certresolver=challenger` for the test host.
2. `property-portal/pg360/deploy/{init-test,test-up}.sh` and `property-portal/myhomeentry/myhomeentry/deploy/{init-test,test-up}.sh`. `init-test.sh` runs once on the server: creates the folders, writes `.env` with `openssl rand` secrets (printed nowhere, never committed), builds and starts the stack, runs `prisma migrate deploy` (PG360) or loads `schema.sql` (MyHome), and saves the first admin login in a root-only `ADMIN_LOGIN.txt` (PG360 takes its admin from `.env`; MyHome gets one `super_admin` row).
3. `.github/workflows/deploy-test.yml`: `pg360` and `myhomeentry` cases rsync the code to `/opt/pg360-test` and `/opt/myhome-test`, then run `bash deploy/test-up.sh` (rebuilds backend and frontend only; PG360 also applies new Prisma migrations, MyHome re-runs the idempotent `schema.sql`). Stacks get their own exclude list (`.env`, `node_modules`, `dist`): the RentHub360 list skips `*.sql` and `storage/`, which would drop Prisma migrations and MyHome's schema. If the site was not created yet, the run stops with an error telling you to run `init-test.sh`. The red "no test target yet" guard is gone.
4. `docs/GIT-SETUP.md`: the table of test URLs.

## 5. Needed from you (outside the server)

- **DNS:** two A records pointing to `129.121.141.7`: `pg-test.renthub360.in` and `myhome-test.renthub360.in`. Traefik requests the certificates itself once DNS resolves. Without DNS the sites cannot get certificates.
- **First admin login for each site:** generated by `init-test.sh` and saved in a root-only `ADMIN_LOGIN.txt` on the server. You read it there and delete the file. Never in git or chat.
- **Approval** of the read-only checks (section 6) and of each server step (section 7).

## 6. Read-only checks (DONE, no changes made)

Results: 7.5 GB RAM, 2.8 GB available, no swap; disk 85% used (15 GB free); Traefik uses the `challenger` resolver and the test clone shows the exact label pattern copied here. DNS for the two test hosts was not visible yet. Original check list:

On the server, only reading: free memory and disk (`free -m`, `df -h`), `docker ps`, the Traefik static config to confirm the `challenger` resolver and the `web` entrypoint, and the label pattern of the existing test clone (`/opt/renthub360-test-clone/docker-compose.yml`). Expected extra memory: about 1.4 GB (PG360 test: MySQL 768 MB + backend 512 MB + frontend 128 MB) and about 1.0 GB (MyHome test: 512 + 384 + 128). If the free memory is lower, I lower the MySQL limits for test or build one site first.

## 7. Order of work (each server step waits for your OK)

1. You add the two DNS records.
2. I run the read-only checks and report the numbers.
3. PR with the compose files, init scripts and workflow change. You review, then merge.
4. MyHome test first (smaller): run `init-test.sh`, then check the health endpoint, the login page and the admin login.
5. PG360 test: same.
6. Push to each `dev/*` branch once to confirm Deploy TEST goes green.

## 8. Rollback and what I will never do

- Remove a test site: `docker compose -p <project> down`, delete `/opt/<name>-test` and `/opt/<name>-test-data`, delete the DNS record. Live is not affected because nothing is shared.
- I will not touch live containers, `renthub360-mysql`, live `.env` files, `/opt/renthub360-pg*` or `/opt/renthub360-myhome*`, and will not reuse any live secret.
- No real customer data is copied. The databases start empty.
- The sites are noindex, so search engines ignore them.

## 9. Open points

- PG360 SMS, WhatsApp, Razorpay and KYC settings stay blank on test (providers off), as on `test.renthub360.in`.
- SSO from the main site to PG360 or MyHome is not wired on test. Log in on the test site directly.
- MyHome's `schema.sql` creates no user, so `init-test.sh` inserts one `super_admin` (`admin`, bcrypt hash made inside the backend container).
