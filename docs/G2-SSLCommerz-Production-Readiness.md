# G-2 — SSLCommerz Production Readiness

This document describes the MADINA Scale G-2 implementation and the checks
that must be completed before enabling live checkout.

## Implemented application workflow

The storefront payment lifecycle depends on the provider-neutral
`PaymentGatewayClient` contract. `SslCommerzClient` is the currently bound
implementation; additional providers can implement the same server-side
session, verification, transaction-query and refund operations without moving
provider-specific HTTP details into checkout controllers.

### Admin configuration

Open **Backend → Payments → SSLCommerz gateway configuration**.

- Store ID and Store Password are saved through the protected backend API.
- The model uses Laravel's encrypted array cast for credentials at rest.
- The password is never returned by the API. The UI only shows whether one is saved.
- Leaving either credential field blank preserves the previously saved value.
- An Admin-managed configuration is authoritative once saved. The legacy
  `SSLCOMMERZ_*` environment values are only a migration fallback before the
  first Admin-managed record exists.
- `system.payments.view` is required to view the configuration;
  `system.payments.update` is required to change it.

Use Sandbox first. Live mode is rejected unless both `APP_URL` and
`STOREFRONT_URL` use HTTPS. Do not switch to Live until the merchant account
and all sandbox acceptance checks below are complete.

### Payment session and callbacks

- The amount is calculated by Laravel from the persisted order and configured
  full/fixed/percentage advance policy. Client-submitted amounts are not trusted.
- Every payment attempt has a unique merchant transaction ID and is linked to
  exactly one order while unresolved.
- SSLCommerz transaction validation must match transaction ID, BDT currency,
  exact attempt amount, and a `VALID` / `VALIDATED` provider status before a
  receipt is posted.
- Receipt posting and order allocation use an idempotency key.
- Browser success is not payment evidence by itself.
- Browser fail/cancel returns now trigger a server-side merchant transaction
  query. A browser return cannot mark a payment failed or restore the normal
  delivery tariff unless SSLCommerz confirms `FAILED` or `CANCELLED`.
- IPN and browser success both use server-side validation. Risk-flagged payments
  remain in manual review and are not treated as paid for order fulfilment.

### Uncertain session outcomes

A network timeout or incomplete session response does not prove that SSLCommerz
did not create a payment session. Such attempts remain in `manual_review` and
retain their active-order lock so a second payment cannot be created blindly.

In **SSLCommerz payment & refund monitoring**:

1. Select **Refresh payment** to query the provider.
2. If the provider confirms a successful transaction, the normal validation
   and receipt workflow runs.
3. If the provider confirms failure/cancellation, the attempt is closed.
4. If the provider reports no transaction, an authorized Payments operator may
   use **Resolve failed** only after checking the merchant portal and entering
   evidence. The API rechecks the provider and refuses the action if the status
   is pending, processing, or successful.
5. The manual resolution records the actor, timestamp, provider status and
   evidence in the payment attempt response, and writes an activity-log entry.

A risk-reviewed payment that already has a posted receipt cannot be manually
marked failed through this workflow.

### Refunds

- Refund requests reserve refundable value before the provider request.
- An idempotency key prevents duplicate submissions.
- Only an explicit provider failure releases the reservation automatically.
- Timeouts, unknown responses and accepted requests without a queryable
  provider reference remain in manual review.
- A refund is posted to the finance ledger only after provider confirmation or
  an evidence-backed manual reconciliation.
- Repeated refreshes do not post a second refund entry.

## Required environment and merchant setup

Configure the Laravel API's public HTTPS origin as `APP_URL` and the public
Nuxt storefront origin as `STOREFRONT_URL`. Register/enable the callback URLs
in the SSLCommerz merchant portal:

- `POST /api/v1/webhooks/payments/sslcommerz/success`
- `POST /api/v1/webhooks/payments/sslcommerz/fail`
- `POST /api/v1/webhooks/payments/sslcommerz/cancel`
- `POST /api/v1/webhooks/payments/sslcommerz/ipn`

Enable IPN in the merchant portal. The API must be reachable over HTTPS and
must accept provider callbacks. Never place merchant credentials in Nuxt
source code, frontend environment variables, screenshots, or logs.

## Sandbox acceptance checklist

Use the actual merchant Sandbox credentials and a real reachable HTTPS callback
origin. Record the merchant transaction/reference for each test.

- [ ] Create a full-payment checkout and complete it successfully.
- [ ] Create a fixed-advance checkout and collect the remaining balance later.
- [ ] Create a percentage-advance checkout and verify the remaining due.
- [ ] Verify BDT amount and transaction ID matching.
- [ ] Submit a forged/mismatched validation ID; no receipt or paid state is created.
- [ ] Replay success callback/IPN; only one receipt and one allocation exist.
- [ ] Send fail/cancel browser returns while the provider still reports pending;
      the attempt remains unresolved.
- [ ] Confirm provider failure/cancellation; only then is the attempt closed.
- [ ] Simulate a session request timeout; the attempt is held for reconciliation
      and a duplicate checkout is blocked.
- [ ] Refresh an uncertain attempt after provider success; it is validated and
      posted once.
- [ ] Test risk-level review and confirm fulfilment remains blocked until an
      authorized operator approves the risk review.
- [ ] Test a partial refund, full refund, duplicate request, timeout and
      repeated refund-status polling.
- [ ] Verify that only a confirmed refund creates a finance refund entry.
- [ ] Confirm COD checkout remains available when SSLCommerz is disabled.

## Commands for local verification

Run the focused payment tests first, then the full suite:

```powershell
php artisan optimize:clear
php -d memory_limit=1G .\vendor\bin\pest tests/Feature/Payments/StorefrontPaymentLifecycleTest.php
php -d memory_limit=1G .\vendor\bin\pest tests/Feature/Payments/SslCommerzClientTest.php
php -d memory_limit=1G .\vendor\bin\pest tests/Feature/Payments/PaymentGatewayConfigTest.php
php -d memory_limit=1G .\vendor\bin\pest tests/Feature/Payments/PaymentGatewayConfigApiTest.php
php -d memory_limit=1G .\vendor\bin\pest
```

Automated tests do not replace the real merchant Sandbox checklist. Do not
enable Live until the checklist is complete and the merchant's approval,
supported payment instruments, refund permissions and settlement terms have
been confirmed.
