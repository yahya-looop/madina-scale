# MADINA Scale — Current Project Status & Next Plan

**Updated:** 12 December 2026  
**Project architecture:** One monorepo, Laravel modular-monolith backend + independent Nuxt Storefront.  
**Purpose:** Single compact status and execution plan. This is the current programme index; older patch/audit notes are historical records, not competing roadmaps.

## 1. Architecture decisions — keep fixed

| Area | Decision |
|---|---|
| Repository | One Git monorepo |
| Backend | Laravel at repository root; system of record and staff ERP |
| ERP UI | Laravel Inertia/Vue/Vite; retain it |
| Public website | Independent Nuxt app under `storefront/` |
| Database | Existing PostgreSQL data retained; additive migrations only |
| First website scope | One Bangladesh / BDT website |
| Checkout | SSLCommerz + COD only |
| bKash / Nagad | Hosted channels within SSLCommerz, not separate MADINA methods |
| Courier | Steadfast first |
| Delivery default | Dhaka City ৳70; outside Dhaka ৳135; backend-configurable |
| Free delivery | Eligible SSLCommerz prepayment |
| International | Disabled until country/carrier/currency/tax/customs matrix is approved |

## 2. Current implementation snapshot

### ERP/backend foundation
Substantial source exists for catalogue, inventory/stock ledger and reservations, procurement, sales orders/fulfillment/returns, customer/CRM/B2B, finance/accounting, CMS/SEO, messaging, permissions/system configuration and reporting.

### Storefront
Nuxt pages exist for home, catalogue/product detail, flash sales, cart, checkout, order success, login/register/account, tracking, contact/warranty and CMS pages. Laravel remains authoritative for commerce data and calculations.

### Payments
Admin-managed encrypted SSLCommerz credentials, hosted checkout v4, server-side transaction validation/query, payment attempts, advance/balance collection, refund initiation/status and SSLCommerz settlement reconciliation code exist. Batch 04 hardens ambiguous refund outcomes and adds a staff reconciliation path.

### Delivery
Steadfast provider configuration, booking/retry and webhook/tracking foundations exist. Merchant-specific live certification and complete COD settlement UAT are not complete.

## 3. Batch 04 delivery contents

- Safer refund amount reservation, payment-attempt locking and duplicate-request idempotency.
- Timeout/unknown/no-reference/cancelled outcomes remain `manual_review`; a second refund is blocked while one is unresolved.
- Explicit provider failure alone releases the reserved amount.
- Stale provider status cannot downgrade terminal refunded/failed records.
- Finance refund posting remains idempotent and transactional with payment allocation/status updates.
- Staff manual reconciliation requires outcome, evidence and actor metadata; a manually confirmed refund requires provider reference.
- Payments ERP page exposes gateway refund monitoring, status refresh and manual reconciliation.
- Additive migration adds manual resolution metadata; historical records are retained.
- New regression tests cover timeout reservation, explicit failure/retry, ambiguous response, no refund reference, stale response, manual resolution, locked eligibility and one-time ledger posting.

**Validation boundary:** PHP syntax checks passed for all changed Batch 04 PHP files. The uploaded archive does not provide an executable local `vendor/` test runtime in this workspace, so Batch 04 feature tests, PostgreSQL migration and ERP browser behavior still require the user's Windows environment. The last confirmed pre-Batch-04 full-suite baseline was 548 tests / 2,400 assertions passed in 172.72 seconds. Do not report that baseline as a post-Batch-04 result.

## 4. Go-live programme and status

The master roadmap remains the source for the launch path. The correct phase sequence is G0–G7 below. Some older files label settlement as G3; that numbering is obsolete. In the current master programme, **G3 is courier operations and G4 is finance/settlement**.

| Phase | Scope | Current status |
|---|---|---|
| G0 | Snapshot, baseline, release safety | Baseline captured; post-Batch-04 verification pending |
| G1 | Storefront, checkout, stock lifecycle, tracking | Foundation implemented; checkout reservation/expiry and full browser UAT remain |
| G2 | SSLCommerz, advance/balance, refunds | Core integration exists; Batch 04 patch prepared; local tests/sandbox merchant UAT pending |
| G3 | Steadfast courier booking, tracking, exceptions, COD | Integration foundation exists; live provider certification and COD settlement remain |
| G4 | Finance, gateway/courier settlement, bank reconciliation, statements | Core ledger, statements, fiscal-year close, classified cash-flow and manual bank-reconciliation workflows implemented; full Windows/PostgreSQL regression and accountant UAT remain |
| G5 | Canonical customer identity, lead/order sync | CRM/customer foundation exists; guest/account/concurrent identity acceptance remains |
| G6 | GA4, GTM, Meta Pixel/CAPI and attribution | Tracking foundations only; full governed event delivery/deduplication not complete |
| G7 | Security, monitoring, backup/restore, performance, UAT and release | Not certified; operational controls and signed UAT remain |

No percentage-complete claim is made here. Code presence is not equivalent to a production acceptance gate.

## 5. Immediate next execution order

### Step 1 — Apply and verify Batch 04
1. Back up the database.
2. Extract the replacement patch into the project root.
3. Run `php artisan migrate` (additive migration only).
4. Run the focused payment tests listed in `LATEST-LARAVEL-BACKEND-GUIDE.md`.
5. Run the full Pest suite, Pint and route check.
6. Open ERP → Payments; verify a manual-review refund can be refreshed or resolved only with evidence.
7. Run SSLCommerz sandbox tests for initiation accepted, timeout, pending, refunded and explicit failure. Never test ambiguous outcomes against live customer money.

### Step 2 — Close G1/G2 acceptance gaps
- Implement/verify safe Storefront stock reservation, expiry and concurrency policy at the correct order-confirmation boundary.
- Complete mobile/desktop checkout UAT for COD, full SSLCommerz, advance and remaining balance.
- Verify delivery charge/free-prepayment reversal and secure order tracking.
- Verify duplicate callback, timeout/retry, refund and settlement behavior.

### Step 3 — Complete delivery and finance
- Certify Steadfast booking → tracking → delivered/failed/RTO in staging.
- Reconcile courier COD, fees, returns and bank remittance.
- Reconcile SSLCommerz gross, fees, refunds and net bank deposit against the merchant statement.
- Confirm trial balance, customer advances and refund allocation behavior.

### Step 4 — Customer, marketing and production readiness
- Verify guest checkout, OTP/account registration and lead conversion resolve to one canonical customer.
- Implement governed GA4/GTM/Meta events with consent, event IDs, deduplication and server-side retry.
- Complete security review, monitoring/alerts, queue/scheduler health, backup restore drill, load/concurrency tests, rollback rehearsal and signed business UAT.

## 6. Release rules

- Do not enable SSLCommerz Live until merchant credentials, callback/IPN, refunds and settlement have passed controlled sandbox/UAT.
- Do not blindly retry a timed-out refund. Check the SSLCommerz merchant portal and use the manual reconciliation workflow with evidence.
- Never mark an order paid from browser redirect alone.
- Never trust client-supplied prices, discounts, delivery charges or stock.
- Never remove historical order/payment/inventory data or run `migrate:fresh` / `db:wipe`.
- Never include `.env`, credentials, `vendor/`, `node_modules/`, `.git` or generated build output in patch ZIPs.
- No launch-ready claim until all applicable acceptance gates pass in the target environment.

## 7. Current document map

- Storefront implementation/design: `docs/storefront/LATEST-STOREFRONT-GUIDE.md`
- Laravel/backend implementation: `docs/backend/LATEST-LARAVEL-BACKEND-GUIDE.md`
- Overall status/next plan: this file
- Full approved Storefront design tokens and UX: `docs/storefront/MADINA-Storefront-Design-System-Source-of-Truth-v1.1.0.md`
- Full historical Go-Live strategy: `docs/backend/Madina-Scale-Final-Go-Live-Roadmap-v3.2.md`
- Root architecture: `README.md`

Older patch notes, source audits, readiness audits and UX upgrade notes are retained as historical evidence. Where they disagree with current source or this status map, use the current source and these three latest guides.

## 8. G-4 Batch 02 source implementation

**Source patch prepared:** `docs/backend/G4-Finance-Accounting-Batch-02.md` records the delivered period-close controls, ledger-backed statements and subledger views. Target-environment migrations, automated tests, frontend build and accountant/UAT sign-off remain required; this source patch is not a production certification.
