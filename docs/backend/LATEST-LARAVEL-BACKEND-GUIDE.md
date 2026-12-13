# MADINA Scale — Current Laravel Backend Guide

**Updated:** 12 December 2026  
**Scope:** Laravel system of record, staff ERP, APIs, database and integrations.  
**Purpose:** Compact current implementation guide; retain the existing modular monolith.

## 1. Architecture

- Laravel application lives at repository root.
- Laravel + Inertia/Vue/Vite serves the internal staff ERP.
- Laravel owns business rules, PostgreSQL data, authorization, inventory, customer identity, orders, finance, CMS, courier and payment integrations.
- Nuxt in `storefront/` is an independent public frontend consuming versioned Laravel APIs.
- Keep the existing Laravel application boundary and root project structure. Do not move the backend into a new directory or remove Inertia/ERP routes as part of Storefront work.

## 2. Backend domains already present

The current source contains catalogue/product/variant/media management, pricing/promotions, inventory and reservations, procurement, sales orders/fulfillment/returns, customers/CRM/B2B, finance/accounting, CMS/SEO, shipping/courier operations, messaging, authorization/system settings and reporting.

Use existing services and transactional boundaries. Posted financial journals and stock movement history are immutable; corrections must use controlled reversal/adjustment flows. Preserve existing orders, payments, inventory and customer history.

## 3. Storefront API contract

- Public endpoints are versioned under `/api/v1/storefront`.
- Backend/staff APIs are versioned under `/api/v1/backend`.
- Webhook routes use versioned webhook namespaces.
- Storefront session cart and CSRF/session behavior are intentional; do not replace them with an unrelated stateless cart without an approved architecture change.
- Laravel recalculates totals and validates stock, pricing, promotion, delivery and payment. Never trust client totals or provider browser redirects.
- Public order tracking must require matching order/tracking reference plus customer phone and return only customer-safe fields.

## 4. Payment and SSLCommerz

### Business contract

- Storefront checkout: SSLCommerz or COD only.
- bKash/Nagad are hosted SSLCommerz channels, not standalone MADINA methods.
- No new standalone Bank Transfer method. Keep historical bank-transfer records for legacy administration.
- BDT/Bangladesh only until an international operating matrix is approved.
- Delivery default: Dhaka City ৳70, outside Dhaka ৳135; backend-configurable.
- Eligible SSLCommerz prepayment receives free delivery; unsuccessful payment reverses the discount/charge snapshot safely.

### Current implementation

- Admin-managed SSLCommerz Store ID, Store Password and sandbox/live mode are authoritative once configured; credentials are encrypted and must remain masked/server-side.
- SSLCommerz hosted checkout v4 session, server-side validation, transaction query, callback/IPN lifecycle and payment-attempt records are implemented.
- Verified receipts post to SSLCommerz Clearing (1030) against Customer Advances (2100), with explicit order allocation.
- Full/fixed/percentage advance and remaining-balance collection are supported by the existing payment service.
- Refund initiation and refund-status query use SSLCommerz's merchant transaction endpoint. `refund_trans_id` is included per the provider's v4 documentation update dated 24 February 2025.
- Refund status is not complete until verified as `refunded`; initiation success/processing is not completion.
- Settlement CSV import, draft validation, matching and controlled reconciliation/posting are implemented in the settlement workflow. Real merchant CSV and bank statement UAT remains required.

### Batch 04 — refund reliability patch

- Refund amount is reserved under a locked payment attempt before calling SSLCommerz.
- Each refund API request requires a unique idempotency key; replaying the same key/payload returns the original refund and never calls SSLCommerz again. Reusing a key with a changed payload is rejected.
- A payment attempt cannot receive a second refund request while an earlier refund is `initiating`, `pending` or `manual_review`; resolve the earlier request first.
- `initiating`, `pending`, `manual_review` and `refunded` amounts remain reserved. Only explicit provider `failed` releases the reservation.
- Network timeout, connection failure, unqueryable/unknown response or ambiguous `cancelled` response becomes `manual_review`, never an automatic failure.
- If the provider accepts a request without returning `refund_ref_id`, it becomes `manual_review` because the status API requires `refund_ref_id`.
- Confirmed `refunded` and confirmed `failed` states cannot be downgraded by stale processing responses.
- Finance posting uses stable idempotency key `SSL-REFUND-{refund_reference}` and shares the transaction with refund state/allocation updates.
- Staff can manually resolve only unresolved `initiating`/`pending`/`manual_review` refunds as `failed` or `refunded`, with required evidence; a completed manual refund also requires the SSLCommerz refund reference. Resolution actor, timestamp, type and evidence are persisted.
- ERP Payments page now shows gateway payment attempts/refunds, supports provider status refresh and exposes the controlled manual reconciliation workflow.
- New additive migration: `2026_12_12_000001_add_manual_resolution_to_storefront_payment_refunds_table.php`. It adds resolution metadata only; it does not delete or rewrite historical payment data.

### Refund operating rule

Never click “Resolve manually” or submit another refund merely because the first request timed out. Check the SSLCommerz merchant portal using the merchant refund transaction reference and bank transaction details. Record the evidence. If provider completion is confirmed, resolve as refunded with the provider refund reference; if the portal confirms no refund was processed, resolve as failed. An ambiguous portal result must remain under review.

## 5. Courier and delivery

- Steadfast is the first courier integration target.
- Provider credentials are Admin-managed/encrypted where configured; sandbox must fail closed and never fall back to production host.
- Existing booking, retry, tracking/webhook and operational workflows should be extended, not rewritten without evidence.
- Live merchant webhook, booking, tracking, return-to-origin and COD settlement certification remain release gates.

## 6. Finance invariants

- Customer advance is a liability until revenue-recognition policy says otherwise.
- Every receipt/refund/settlement has a stable source reference and idempotency boundary.
- Gateway gross receipts, fees, refunds and net bank settlement must reconcile.
- Posted journals are immutable; corrections use reversals/adjustments.
- Order allocations and refund balances must not exceed the verified paid amount.
- Courier COD, fees, deductions and bank remittance must reconcile at order level.

## 7. Local backend workflow

```powershell
cd C:\Projects\madina-scale
php artisan serve --host=127.0.0.1 --port=8001
```

Optional workers/processes:

```powershell
php artisan queue:work --tries=3 --timeout=120
php artisan schedule:work
php artisan reverb:start --host=127.0.0.1 --port=8080
```

Apply additive migrations after backup/review:

```powershell
cd C:\Projects\madina-scale
php artisan migrate
php artisan optimize:clear
```

Never use `migrate:fresh` or `db:wipe` on the working database.

## 8. Verification commands

```powershell
cd C:\Projects\madina-scale
php -d memory_limit=1G .\vendor\bin\pest
vendor\bin\pint --test
php artisan route:list --path=api/v1/backend/payments
```

The direct Pest command is the verified full-suite invocation for this Windows setup; `php artisan test` previously spawned a child process that retained the 128 MB default limit.

For Batch 04, run focused tests first:

```powershell
php -d memory_limit=1G .\vendor\bin\pest tests/Feature/Payments/StorefrontPaymentLifecycleTest.php
php -d memory_limit=1G .\vendor\bin\pest tests/Feature/Payments/SslCommerzClientTest.php
```

Then run the full suite. Static PHP syntax checks passed for the Batch 04 changed PHP files in the patch workspace. The Batch 04 runtime tests and migration have not yet been executed against the user's local PostgreSQL database.
