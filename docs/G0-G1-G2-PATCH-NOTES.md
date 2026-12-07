# G-0 / G-1 / G-2 implementation patch notes

## Included in this patch

### G-0 — release safety
- Added isolated, additive migrations; no existing tables are dropped or reset.
- Added focused SSLCommerz client tests.
- Existing ERP, inventory, order, customer, courier and CMS modules are retained.

### G-1 — storefront checkout
- Added a server-configured SSLCommerz payment option; the option is exposed
  only when Laravel has a Store ID, Store Password and valid mode configured.
- COD remains the default. Bank Transfer remains available.
- Online payment is initiated only after Laravel creates the order and derives
  the full payment amount from its persisted grand total. Partial advances are configurable by Admin using full, percentage or fixed
  BDT amount settings; the safe default remains full payment until the
  business approves a partial-advance policy.
- Added configurable storefront delivery tariffs: Dhaka City BDT 70 and
  outside Dhaka BDT 135 by default.
- Added an administrator-maintained Dhaka City area allowlist.
- Free delivery is applied only to the SSLCommerz full-prepayment option.
  If the payment fails or is cancelled, the regular delivery amount is
  restored to the order.
- International destinations and non-BDT settlement are intentionally not
  enabled: the project roadmap requires an approved country, carrier, customs,
  tax and currency launch matrix before doing so.

### G-2 — SSLCommerz and payment accounting
- Added provider client for SSLCommerz hosted checkout API v4, validation and
  refund query endpoints.
- Added persisted payment attempts, transaction references, session key,
  expiry, gateway state, encrypted hosted-checkout URL and verification metadata.
- Added configurable full/percentage/fixed advance collection (default full),
  remaining-balance collection and per-attempt financial allocation.
- Added stateless success/fail/cancel/IPN callbacks. Browser return alone
  never marks an order paid.
- Server-side validation checks transaction ID, VALID/VALIDATED status, exact
  amount and BDT currency before accepting a payment.
- Duplicate and out-of-order callbacks are guarded by persisted attempt state
  and financial idempotency keys.
- Risk-level 1 payments are held in `manual_review`.
- Verified receipts post to SSLCommerz Clearing (1030) against Customer
  Advances (2100), then allocate to the order.
- Added staff payment-attempt visibility and permission-protected refund
  initiation/status refresh.
- A verified refund posts the corresponding reversal to the clearing and
  customer-advance accounts.

## Not claimed as complete

The patch is not a production go-live certification. This runtime does not
contain the project's Composer or Node dependencies, merchant credentials,
or access to the merchant's actual sandbox account. Therefore the full Laravel
suite, Pint/PHPStan, Nuxt production build, live sandbox transactions and
settlement reconciliation must still be run in the project environment.

International checkout remains disabled pending the business launch matrix.
Gateway fee and net settlement reconciliation still requires importing or
recording the merchant settlement statement against the clearing account.
