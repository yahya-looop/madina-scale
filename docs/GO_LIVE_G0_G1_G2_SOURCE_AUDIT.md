> **Historical note (superseded):** This audit predates the G-0/G-1/G-2 implementation and the later payment-method cleanup. Its initial findings about missing SSLCommerz integration describe the earlier snapshot, not the current code. Use `G0-G3-IMPLEMENTATION-RUNBOOK.md` and `G0-G1-G2-PATCH-NOTES.md` for the current implementation scope.

# MADINA Scale — G-0 / G-1 / G-2 Source Audit
**Audit basis:** latest user-uploaded `madina-scale.zip` in this conversation.  
**Scope:** Laravel backend + Nuxt storefront; source inspection only. No live merchant credentials, production endpoints, or hosted environment were available to this audit.

## Executive status

The project has a substantial existing ERP and storefront foundation. The correct approach is to extend the current Laravel system of record and Nuxt storefront, not replace either.

This snapshot is **not yet certified for production launch**. In particular:
- The storefront checkout currently accepts `cash_on_delivery` and `bank_transfer`; it does not expose a full online gateway payment method.
- No SSLCommerz session creation, success/fail/cancel callback, IPN, transaction validation, refund or gateway reconciliation implementation was found in the inspected source.
- Checkout validation is Bangladesh-specific (`01[3-9]...`), address fields are division/district/area, and delivery-zone calculation uses Bangladesh zones.
- The public tracking endpoint exists and requires an order/tracking reference plus phone number. It is rate-limited at 5 requests/minute in `routes/api.php`.
- Delivery quote is calculated server-side using `CourierRateService`; client-supplied prices/charges are not used as authority.
- Checkout persists order, customer, delivery and weight snapshots and has an idempotency key; order creation and stock behavior should still be validated under concurrency and failure conditions.

## G-0 — Snapshot freeze and baseline

### Snapshot identity
- Uploaded archive: `madina-scale.zip`
- Laravel application, `routes/api.php`, `routes/backend.php`, Nuxt application under `storefront/`, migrations and feature tests are present.
- The archive also contains `.env`, `.git`, dependencies and generated build output. These are excluded from any patch payload and must never be copied into a release patch.

### Existing implementation inventory (source-confirmed)
- Nuxt pages: homepage, product listing/detail, cart, checkout, order success, login/register/account, order tracking, CMS pages.
- Laravel storefront API: public catalogue/CMS, session-backed cart, delivery quote, checkout, customer authentication and public order tracking.
- Sales order model includes payment method/status/details, delivery charge, delivery zone, courier preference/assignment, quote snapshot, parcel weight snapshot and idempotency key.
- Internal finance includes customer receipts, payment allocations and ledger services.
- Courier rate service and courier booking branches exist in the broader backend.
- CMS, SEO, product, inventory, customer, order and messaging modules are retained.

### Baseline verification still required on the user's Windows environment
This audit environment did not execute the project's PHP/Composer/Node toolchains. Therefore no new test/build pass is claimed.

Run and preserve output:
```powershell
cd C:\Projects\madina-scale
php artisan optimize:clear
php artisan test
vendor\bin\pint --test
```
If PHPStan is installed/configured:
```powershell
vendor\bin\phpstan analyse
```
Then:
```powershell
cd C:\Projects\madina-scale\storefront
npm run build
```
Also capture:
```powershell
cd C:\Projects\madina-scale
php artisan route:list --path=api/v1/storefront
php artisan migrate:status
```
Do not run `migrate:fresh`, `db:wipe`, or destructive resets.

### G-0 acceptance gate
- Exact release commit/archive and migration state recorded.
- Full Laravel tests, formatting/static analysis and Nuxt production build have reproducible results.
- Production/staging configuration inventory completed without sharing secret values.
- Business policies and active provider contracts confirmed.
- No destructive database reset used.

## G-1 — Customer storefront and checkout

### Existing source behavior
- Cart is session-backed and uses active visible products/variants.
- Checkout recalculates catalogue prices and delivery quote server-side.
- Product shipping weight is required before checkout; parcel weight is snapshotted.
- Checkout currently accepts only `cash_on_delivery` and `bank_transfer`.
- Bank transfer is a manual verification workflow, not an online gateway.
- Delivery preference and assigned/recommended courier fields are persisted.
- Order tracking matches order number or shipment tracking code together with normalized customer phone.
- Order success page is a confirmation UI; it does not itself prove payment settlement.

### G-1 launch gaps
1. International customer identity and address model: country, country-specific phone validation, postal code, state/province, city, address lines and supported service regions.
2. Currency policy: storefront display currency, order currency, gateway-supported currency, FX source/rate snapshot and rounding rules. Never silently convert amounts.
3. Shipping coverage and pricing: explicit supported country/region matrix, weight/dimension rules, customs/duties responsibility, delivery estimates and unavailable-region handling.
4. Checkout UX must show the server-authoritative final total and currency, including delivery/tax/discount.
5. Customer account/order history and guest checkout must be tested as a single journey.
6. Product variant, stock, price and promotion must be revalidated atomically at order submission.
7. Public tracking must remain non-enumerable, rate-limited, no-store and reveal only the minimum necessary order/shipment data.
8. Customer-facing cancellation, return/refund and delivery exception expectations must match actual ERP state transitions.

### G-1 acceptance tests
- Desktop/mobile guest checkout and signed-in checkout.
- Tampered price, discount, shipping charge, currency and stock are rejected.
- Duplicate/replayed checkout idempotency key does not create a second order.
- Cart changes across tabs/navigation remain consistent.
- Unsupported destination cannot place an order.
- Tracking works for valid reference+phone and gives indistinguishable failure for invalid pairs.
- No personal/address/payment secrets appear in public tracking response or logs.

## G-2 — SSLCommerz / online payments

### Source finding
The current snapshot has no detected SSLCommerz-specific implementation. `StorefrontCartController` validation currently restricts `payment_method` to `cash_on_delivery` and `bank_transfer`. Internal finance receipts and allocations are not equivalent to a gateway checkout integration.

The business has stated SSL Commerce is already working on its current website. Before implementing G-2, establish whether that means:
- the same MADINA Scale Laravel/Nuxt codebase and this exact snapshot, or
- a separate/older website or another branch.

If the working integration is outside this snapshot, obtain its relevant source files (with all credentials removed) and official merchant integration details. Reuse only code that can be verified against the current Laravel architecture.

### Required G-2 implementation contract
- Provider-independent payment interface; SSLCommerz adapter behind server-side services.
- Server-side session creation using server-calculated order amount/currency and unique transaction reference.
- Persist payment attempt before redirect; store gateway references and state transitions.
- Success/fail/cancel browser returns are informational only; never mark paid based only on browser redirect.
- Verify transaction with SSLCommerz server-to-server validation and verify IPN authenticity/status according to the merchant's official integration contract.
- Idempotent callback/IPN processing; duplicate, replayed and out-of-order events cannot double-post a receipt or mark an order paid incorrectly.
- Compare verified amount, currency, transaction ID and order reference with the persisted payment attempt.
- Handle pending, paid, failed, cancelled, expired, partially paid, refunded and partially refunded states where supported.
- Refund initiation/status and gateway reference; do not imply refund completion until verified.
- Reconcile gateway gross amount, fees, refunds and net settlement against bank settlement.
- Payment ledger posting and order allocation must be transactional, idempotent and auditable.
- Secrets remain server-side, encrypted at rest and absent from Nuxt public runtime config, browser responses and logs.

### G-2 acceptance tests
Successful, failed, cancelled, pending, delayed, duplicate, replayed, out-of-order and forged callbacks; amount/currency mismatch; invalid transaction ID; timeout during initiation; duplicate checkout; partial advance and balance (if merchant policy/provider supports it); refund; settlement reconciliation. No false paid status, duplicate receipt or double charge.

## International launch decision required

The current checkout and courier zones are Bangladesh-specific. "International market" must be translated into an operational launch matrix before changing schema or payment behavior:
- Countries that can actually be served on day one.
- Currency per country/order and settlement currency.
- SSLCommerz merchant-approved currencies and payment instruments.
- International carrier/fulfilment partner and customs/duties policy.
- Tax/VAT treatment and invoice requirements.

Do not enable worldwide shipping or currencies merely by adding a country dropdown.

## Recommended implementation order

1. Complete G-0 reproducible baseline and release inventory.
2. Confirm the exact source of the existing SSLCommerz integration.
3. Complete G-1 international commerce contract and country/serviceability rules before schema/UI changes.
4. Implement G-1 customer checkout/tracking improvements while preserving existing Bangladesh flows.
5. Implement G-2 SSLCommerz adapter only after confirming merchant integration source and supported currency/policies.
6. Add feature, API contract, concurrency and browser E2E tests; run sandbox payment tests before production credentials.
7. Stage, backup/restore drill, monitoring, rollback and production smoke test.

**Release decision:** Hold production launch until G-1 and G-2 acceptance gates and production operational checks pass. Existing ERP breadth is not a substitute for a verified customer-to-cash workflow.
