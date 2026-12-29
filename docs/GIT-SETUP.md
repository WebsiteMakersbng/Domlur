# Git setup: 5 employees, 5 projects, test + live

One GitHub repo (`hub360companyblr/rentxmain`). Everyone can read everything. Each employee owns one project folder.

## The flow

```
employee works on  dev/<project>   --push-->  auto-deploys THAT project to test.renthub360.in
                         |
                 owner checks the test site
                         |
                 PR  dev/<project> --> main      (admin reviews + merges)
                         |
         admin runs tools/deploy-live.ps1 on the admin PC --> renthub360.in   (confirmation + backup)
```

- `main` = what is on live. Only the admin merges into it. Nobody pushes to it directly.
- `dev/<project>` = one long-lived branch per project/employee. The employee pushes **directly** (no PR). Pushing = deploying to test.
- Optional short branches `feat/<project>-<thing>` can be merged into `dev/<project>`.
- Why one dev branch per project (not one shared `test` branch): 5 people never block each other, and `main` only receives the project that was actually verified on test. A shared `test` branch would force you to promote everyone's unverified work together.

## Projects / branches / owners

| Project | Folder | Branch | Owner (fill in) | Test target |
|---|---|---|---|---|
| RentHub360 PHP site | `property-portal/rentx` | `dev/renthub360` | emp1 | test.renthub360.in |
| PG360 (Prisma/MySQL) | `property-portal/pg360` | `dev/pg360` | emp2 | https://pg-test.renthub360.in/pg-manager (own stack, see `docs/TEST-SITES-PLAN.md`) |
| MyHomeEntry | `property-portal/myhomeentry/myhomeentry` | `dev/myhomeentry` | emp3 | https://myhome-test.renthub360.in/flat-manager (own stack, see `docs/TEST-SITES-PLAN.md`) |
| Domlur.com web + API | `webapp/`, `api/` | `dev/flatxhub` | emp4 | TBD |
| 5th project | TBD | `dev/<name>` | emp5 | TBD |

When the list is final, edit the project map in `.github/workflows/deploy-test.yml` and `tools/deploy-live.ps1`, plus `.github/CODEOWNERS`.

## One-time setup (admin, about 30 min)

1. **Baseline first (critical).** The real source of truth for live and test is the *server* (`/opt/renthub360-app`, `/opt/renthub360-test-clone/app`), hand-edited. The local `property-portal/rentx` is stale. Pull the server code into git as the first commit **before** enabling any pipeline, otherwise the first deploy rolls live back.
2. **Team permissions** (GitHub org, Teams): add the 5 employees with **Write** role (read all, push branches). Admin keeps **Admin**.
3. **Branch protection** (Settings, Branches):
   - `main`: require PR, 1 approval, Code Owner review, no force-push, no deletion, include administrators, restrict pushes to admin.
   - `dev/*`: no PR requirement; block force-push and deletion only.
   - Note: branch protection on private repos needs a paid GitHub plan (Team). On the free plan, make the repo public or upgrade.
4. **Create branches**: `bash tools/setup-branches.sh`.
5. **Secrets** (Settings, Secrets and variables, Actions, *Repository secrets*): `SERVER_HOST` and `TEST_SSH_KEY` only. The live key (`gh_deploy_live`) stays on the admin's PC and is **never** put in GitHub: the free GitHub plan has no required-reviewer gate, so a live key in GitHub would be usable by anyone with Write access.
6. **CODEOWNERS**: replace the placeholder handles in `.github/CODEOWNERS`.

## Daily commands (employee)

```bash
git clone https://github.com/hub360companyblr/rentxmain.git && cd rentxmain
git checkout dev/<project>
# edit only your own project folder
git add -A && git commit -m "fix(<project>): what changed"
git pull --rebase origin dev/<project>
git push origin dev/<project>        # auto-deploys to test
```

When it works on test: open a PR `dev/<project>` to `main` and tell the admin.

## Release to live (admin only, from the admin PC)

1. Review the PR `dev/<project>` to `main` and the test site, then merge the PR.
2. Take a database backup.
3. Run the script (a dry run first shows the plan and changes nothing):

```
powershell -ExecutionPolicy Bypass -File tools\deploy-live.ps1 -Project renthub360 -DryRun
powershell -ExecutionPolicy Bypass -File tools\deploy-live.ps1 -Project renthub360
```

4. The script exports the merged `main` commit from git, asks you to type the project name and confirm the DB backup, backs up the server folder (`<folder>.bak-<stamp>`), unpacks the code on top (never `.env`, `config.local.php`, `*.sqlite`, `*.db`, `*.sql`, uploads, storage), rebuilds the container, checks the site returns 200, and tags `release-<project>-<stamp>`.
5. Rollback: restore the `.bak-<stamp>` folder on the server (copy it back over the live folder and rebuild), or re-run the script with `-Ref release-<project>-<older-stamp>`.

Only RentHub360 is supported by the script. PG360 must keep using `property-portal/pg360/deploy/deploy_pg360.py`.

Employees can push to `dev/*` and reach test, but nothing they push can change live: only the admin PC has the live key.

## Hard rules

- Never commit `.env`, keys, DB dumps or uploads.
- Never touch `renthub360-mysql` (it holds other software's data).
- Test and live never share containers, DB or uploads.
- Employees stay inside their own folder (CODEOWNERS flags anything else).
- Old `tools/deploy*.py` scripts stay gitignored. Test deploys use Actions secrets; live uses the admin-only script. The old 360pg deploy script must never be used (it overwrites the live PG app).
