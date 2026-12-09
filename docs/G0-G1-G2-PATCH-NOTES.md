# MADINA Scale — G-0 / G-1 / G-2 implementation notes

This document is superseded and extended by `G0-G3-IMPLEMENTATION-RUNBOOK.md`.

## G-0 — release safety
- Payment/accounting schema changes are additive.
- Existing ERP, inventory, order, customer, courier, CMS and historical payment records are retained.
- No destructive migration or database reset is required.
- Focused payment, settlement parser and storefront tests are included.

## G-1 — Storefront checkout
- New Storefront orders expose only `sslcommerz` and `cash_on_delivery`.
- Retired `bank_transfer` checkout requests are rejected; historical bank-transfer records remain available for legacy administration/reporting.
- bKash and Nagad are not standalone MADINA payment methods; they remain available inside the SSLCommerz hosted gateway when enabled by the merchant.
- Delivery tariffs are server-configured: Dhaka City BDT 70 and outside Dhaka BDT 135 by default.
- A backend-maintained Dhaka City area allowlist controls the zone classification.
- Free delivery is configured for SSLCommerz prepayment. Failed/cancelled payments restore the regular delivery charge.
- Checkout is Bangladesh/BDT only. International destinations and non-BDT settlement remain disabled pending a documented country, carrier, customs, tax and currency launch matrix.

## G-2 — SSLCommerz and payment accounting
- SSLCommerz hosted checkout API v4 session creation, validation, transaction query and refund operations are server-side.
- Payment attempts persist transaction references, session state, expiry and verification metadata.
- Success/fail/cancel/IPN callbacks are idempotent; browser return alone does not mark an order paid.
- Verified amount, currency and transaction reference are checked against the persisted attempt.
- Risk-level 1 payments remain in `manual_review`.
- Verified receipts debit SSLCommerz Clearing (1030), credit Customer Advances (2100), and allocate to the matching sales order.
- Full/percentage/fixed advance collection, remaining balance collection, refund initiation and verified refund reversal are supported.

## G-3 — settlement reconciliation
- Imports an SSLCommerz merchant CSV statement into a draft settlement batch.
- Matches payment rows to verified MADINA payment attempts and refund rows to confirmed refunds.
- Prevents a payment attempt or refund from being included in more than one settlement.
- Computes gross collections, gateway fees, refunds and net settlement.
- Compares expected net settlement with the actual bank credit.
- Blocks reconciliation when totals do not balance or bank credit differs.
- Posts one balanced journal: debit bank net, debit gateway-fee expense, credit SSLCommerz Clearing for gross less refunds.
- Links the posted journal to the settlement and prevents repeat posting.

## Not a production certification
Source implementation does not certify the live merchant account. The final go-live gate still requires the user's environment to run the full Laravel test suite, Pint, PHPStan, root ERP checks, Nuxt typecheck/build, and actual SSLCommerz sandbox payment/callback/refund/settlement tests. Do not enable live mode before merchant approval and successful sandbox verification.
