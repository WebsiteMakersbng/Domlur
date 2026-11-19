# Git workflow

One repo (`hub360companyblr/rentxmain`), one protected `main`. Everything reaches `main` through a pull request.

## Branches

| Branch | Purpose |
|---|---|
| `main` | Always deployable. Protected: no direct pushes, no force-push. |
| `feat/<short-name>` | New feature |
| `fix/<short-name>` | Bug fix |
| `chore/<short-name>` | Tooling, deps, docs, refactors |
| `hotfix/<short-name>` | Urgent production fix, branched from `main`, merged fast |

Rules:
- Branch from an up-to-date `main`. Keep branches short-lived (days, not weeks).
- Lowercase, hyphenated names. Optionally scope: `feat/webapp-tenant-kyc`.
- Delete the branch after merge (GitHub does this automatically once enabled).
- Personal/AI-tool branches (`claude/*`, `codex/*`, `viswa`, `frontend_ram`) are fine locally but must be renamed to the convention above before opening a PR.

## Commits

[Conventional Commits](https://www.conventionalcommits.org): `type(scope): summary`

- types: `feat`, `fix`, `chore`, `docs`, `refactor`, `test`, `ci`
- scope = sub-project: `api`, `webapp`, `mobile`, `portal`, `tools`
- imperative, under ~72 chars: `fix(api): reject expired OTP codes`

## Pull requests

1. Push your branch, open a PR into `main` using the template.
2. CI must pass (only the checks for the sub-projects you touched run).
3. At least **1 approval**; the author never merges their own unreviewed PR.
4. Merge with **Squash and merge** so `main` stays linear: one PR = one commit.
5. Keep PRs focused on one sub-project where possible.

## Never commit

- Real `.env` files, keys, tokens, DB dumps, uploads. Only `.env.example` is tracked.
- `tools/deploy*.py|sh` (gitignored: they reference live servers).
- Deploys to production are done from a merged `main`, not from a feature branch.

## Releases / tags

Tag production deploys on `main`: `git tag -a release-YYYY-MM-DD -m "..."` then push the tag. Roll back by redeploying the previous tag.

## One-time GitHub settings (repo admin)

Settings → Branches → rule for `main`:
- Require a pull request before merging, 1 approval, dismiss stale approvals
- Require review from Code Owners
- Require status checks: `api`, `webapp`
- Require branches up to date, require conversation resolution
- Block force pushes and deletions; include administrators

Settings → General → Pull Requests: allow only **Squash merging**, enable **Automatically delete head branches**.

## Test and live deploys (per-project dev branches)

`main` is what runs on live. Each project has a `dev/<project>` branch (`dev/renthub360`, `dev/pg360`, `dev/myhomeentry`):

- Push to `dev/<project>` and it deploys that project to its test site automatically (no PR needed).
- When it works on test, open a PR `dev/<project>` to `main`. An admin reviews and merges.
- An admin then deploys to live by hand from the admin PC with `tools/deploy-live.ps1` (confirmation, server backup, release tag). The live key is never stored in GitHub.

Full guide: `docs/GIT-SETUP.md`.
