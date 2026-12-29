# Marketplace launch checklist

Base: `main` at `9877b70` (Slices 1–4) plus the Slice 5 branch `feat/marketplace-staging-release`. Dates: 2026-11-22.
**Launch verdict: NOT READY.** Blockers are listed at the end. Owners are roles; fill in names before use.

Status key: **PASS** verified with evidence · **PARTIAL** verified in part, gap stated · **OPEN** not done · **BLOCKED** cannot be done without a decision or access.

## 1. Environment and safety

| # | Item | Owner | Status | Evidence / gap |
|---|---|---|---|---|
| 1.1 | Production defaults: marketplace, simulator, live checkout all off | Engineering | PASS | `config/marketplace.php` defaults; `MarketplaceOpsTest` (production preflight passes only with all off, fails if any is on) |
| 1.2 | Simulator can never run in production | Engineering | PASS | `MarketplaceOpsTest::test_simulator_works_in_staging_but_is_404_in_a_production_environment…` |
| 1.3 | Isolated staging host with demo data and test payments | Ops | BLOCKED | No staging host or pipeline exists for Domlur.com. Repo side is ready: `05-staging-release.md`, env templates, `MarketplaceStagingSeeder`, `marketplace:preflight staging`. Needs a host, DB, mail sink and DNS. |
| 1.3a | Staging preflight passes on the real staging host | Ops | OPEN | Run `php artisan marketplace:preflight staging` there and attach output. |
| 1.4 | Live payment gateway integrated and reviewed | Engineering + Finance | BLOCKED | None exists (`live_checkout` only returns 503). `marketplace:preflight production --launch` fails by design until this is done. |

## 2. Customer journey (browse → checkout → reveal → expiry → renewal)

| # | Item | Owner | Status | Evidence / gap |
|---|---|---|---|---|
| 2.1 | Browse public directory without any contact visible | QA | PASS | `e2e/marketplace-journey.spec.ts` (every non-reveal API response scanned for the phone/email) |
| 2.2 | Sign in, pending → failed → retry → confirmed payment, return to the listing, reveal contact | QA | PASS | same spec; real browser (Chrome) against a sandbox API |
| 2.3 | Unpaid and expired customers cannot reveal, even previously unlocked contacts | QA | PASS | e2e + `MarketplaceContactRevealTest` |
| 2.4 | 10 distinct unlocks; repeats free; 11th refused | QA | PASS | e2e + API tests |
| 2.5 | Early renewal adds 30 days after expiry; late renewal starts now | QA | PASS | e2e + `MarketplaceBillingTest` |
| 2.6 | Race for the last unlock leaves exactly one winner | Engineering | PASS (MySQL) | CI job `api-mysql-concurrency` on PR #5 head `3fa49f4`: "Two simultaneous reveals for the last unlock leave one winner" and "…of the same listing charge once" passed on MySQL 8.0 ([run](https://github.com/nandhuS007/domlur-com/actions/runs/45003901076)). The e2e SQLite smoke only checks one winner and 10 unlocks. |

## 3. Vendor journey (checkout → admin-approved listing and banner)

| # | Item | Owner | Status | Evidence / gap |
|---|---|---|---|---|
| 3.1 | Onboard → verified → unpaid cannot submit (402) → sandbox payment → listing and banner submitted → moderator approves → public | QA | PASS (API) | `MarketplaceVendorJourneyTest` (one chain using a real signed payment, not a manual grant; owner cannot approve own content; phone absent from public response) |
| 3.2 | The same journey clicked through the vendor and admin screens in a browser | QA | PARTIAL | Not automated: the vendor listing form, banner upload and admin review screens are not driven by the browser tests (only vendor billing/overview are loaded for the accessibility sweep). Do this by hand on staging with real images. |

## 4. Reminders

| # | Item | Owner | Status | Evidence / gap |
|---|---|---|---|---|
| 4.1 | In-app reminder at 7/3/1 days; no duplicates on re-run | QA | PASS | e2e `reminder delivery` (customer with 3 days left; job run twice → one notification) + `MarketplaceBillingTest` |
| 4.2 | One failing email does not stop the batch or mark it sent | Engineering | PASS | PR #3 regression test with a flaky transport |
| 4.3 | Real email arrives at the mail sink on staging; scheduler runs hourly | Ops | OPEN | Needs staging mail + `schedule:run` cron. Attach a screenshot of the received message. |

## 5. Regression of existing flows

| # | Item | Owner | Status | Evidence / gap |
|---|---|---|---|---|
| 5.1 | Full API suite with the marketplace flag off and on | QA | PASS | 288 passed, 9 skipped (MySQL-only), identical in both states |
| 5.2 | Property contact flow (`ContactRevealTest`) and rent payments (`RazorpayPaymentTest`, `RentDueDateTest`) in both states | QA | PASS | 34 targeted tests pass in both states; e2e confirms listings load and the rent webhook still rejects unsigned and marketplace-signed calls |
| 5.3 | Rent payment end to end with Razorpay **test** keys on staging | Engineering | OPEN | Not possible here (no keys, no network). |

## 6. Money

| # | Item | Owner | Status | Evidence / gap |
|---|---|---|---|---|
| 6.1 | Duplicate checkout prevented (double-click, parallel calls, same Idempotency-Key) | Engineering | PASS | The browser test found a real defect (two open orders on a double-click); fixed with a payer-level lock in `BillingOrderService::create` plus a UI in-flight guard. e2e 21/21 twice. On MySQL 8.0, `MarketplaceBillingConcurrencyTest::test_a_double_click_checkout_started_twice_at_once_creates_one_open_order` (two real processes, 5 rounds: both get the same order, exactly one order exists) passed in CI on head `3fa49f4`; the job ran 9 tests, 204 assertions ([run](https://github.com/nandhuS007/domlur-com/actions/runs/45003901076)). Not yet shown: that the test fails without the fix. |
| 6.2 | Duplicate/out-of-order payment events | Engineering | PASS | Slice 3 tests + MySQL job |
| 6.3 | Payment that clears after the vendor is suspended | Engineering + Client | PARTIAL | Behaviour now: payment recorded, window created, audit `marketplace.payment_while_not_verified`, payer notified, nothing public until reinstated; shows in reconcile. **Policy decision needed:** refund, or extend the window on reinstatement? (Today the 30 days keep running while suspended.) |
| 6.4 | Refunds | Finance + Engineering | BLOCKED | No refund feature exists. Interim: refund in the provider dashboard, then note it on the order. Decide the policy (who, when, how recorded) before launch. |
| 6.5 | Reconciliation | Finance | PARTIAL | `marketplace:billing:reconcile [--strict] [--json]` (read-only; tested). Finance must compare its paid total with the provider settlement report daily; no settlement import exists. |

## 7. Reported legacy exposures

| # | Item | Owner | Status | Evidence / gap |
|---|---|---|---|---|
| 7.1 | "The two reported legacy exposures" | Client + Engineering | BLOCKED | The two items were not identified in the task or the repo, so none are marked fixed. **Unconfirmed candidates** seen while reading the code: (a) public `POST /leads` has no throttle; (b) the legacy property listing response includes the poster's id and name beside a masked name. Confirm which two were reported. Now tracked as separate issues, not fixed: #6 (unapproved listing readable by ID), #7 (public `POST /api/test_multipart`), #8 (public lead endpoint, review item). The original audit was not available to verify them against. |

## 8. Accessibility and devices

| # | Item | Owner | Status | Evidence / gap |
|---|---|---|---|---|
| 8.1 | Automated axe sweep (WCAG 2.0/2.1 A and AA) of directory, listing, pass, vendor pages | Engineering | PASS | 7 pages, no serious or critical violations after fixes (button text contrast, status badge contrast, invalid `<dl>` markup). Automated checks cover roughly a third of accessibility issues. |
| 8.2 | Real-device testing: Android Chrome, iOS Safari, a low-end phone, slow network | QA | OPEN | Cannot be done by Claude. Run the customer journey on each; attach screenshots. |
| 8.3 | Screen readers: TalkBack, VoiceOver, NVDA (Windows) | QA / accessibility reviewer | OPEN | Cannot be done by Claude. Check the checkout status announcements (pending / failed / confirmed), the progress bars, and the reveal result. |

## 9. Client approvals

| # | Item | Owner | Status | Evidence / gap |
|---|---|---|---|---|
| 9.1 | Prices | Client | OPEN | Placeholders only: customer ₹99 / 30 days, vendor ₹999 / 30 days (`marketplace:launch-report`). |
| 9.2 | Quotas | Client | OPEN | 10 distinct reveals per customer period; 5 live listings + 1 active banner per vendor period. |
| 9.3 | Category fields | Client | OPEN | Per-category field list in `marketplace:launch-report`. Signature and date to be recorded here. |

## 10. Operations

| # | Item | Owner | Status | Evidence / gap |
|---|---|---|---|---|
| 10.1 | Deployment steps | Ops | PARTIAL | `07-deploy-backup-rollback.md`; Hostinger layout details to confirm; not rehearsed. |
| 10.2 | Backup and **restore rehearsal** | Ops | OPEN | Restore a dump into a side database, run reconcile, record time taken. |
| 10.3 | Rollback rehearsal (flag off; previous release) | Ops | OPEN | Steps in `07`; rehearse on staging. |
| 10.4 | Support runbook for "paid but no access" | Support | OPEN | Use `marketplace:billing:reconcile`, then an audited admin grant; never edit tables by hand. |

## Blockers to launch

1. No live payment gateway (1.4). The production launch preflight fails until one exists.
2. No staging host (1.3), so nothing here has run on a real server, with real mail or real devices.
3. Refund process and the suspended-vendor payment policy are undecided (6.3, 6.4).
4. The two legacy exposures are unidentified (7.1).
5. Client has not approved prices, quotas or category fields (9.x).
6. Real-device and screen-reader testing not done (8.2, 8.3).
7. Legacy findings #6, #7 (and review item #8) are tracked outside Slice 5 and remain open.
