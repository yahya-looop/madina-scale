# SSLCommerz integration — MADINA Scale

This integration uses the SSLCommerz hosted checkout API v4. The browser is
redirected to the gateway; credentials and transaction verification remain in
Laravel.

Provider reference: https://developer.sslcommerz.com/doc/v4/ (session, transaction query, validation and refund API contracts).

## Environment

Add these values to the Laravel server `.env` only:

```dotenv
SSLCOMMERZ_STORE_ID=
SSLCOMMERZ_STORE_PASSWORD=
SSLCOMMERZ_MODE=sandbox
SSLCOMMERZ_TIMEOUT=30
STOREFRONT_URL=https://your-storefront-domain.example
```

Set `SSLCOMMERZ_MODE=live` only after a successful sandbox certification and
merchant approval. Never add these values to Nuxt runtime config, a frontend
`.env`, Git, support tickets or browser code.

After updating environment variables:

```bash
php artisan optimize:clear
php artisan migrate --force
php artisan db:seed --class=SettingsSeeder --force
```

`SettingsSeeder` preserves existing administrator values. It inserts the
initial storefront shipping tariffs only when those keys do not already exist.

## SSLCommerz merchant configuration

After migration `2026_12_09_000001_create_payment_gateway_configs_table.php`,
the Admin-managed merchant configuration API is available to staff with
`system.payments.view` / `system.payments.update` permissions:

- `GET /api/v1/backend/payments/gateway-config/sslcommerz`
- `PUT /api/v1/backend/payments/gateway-config/sslcommerz`

The update payload accepts `is_enabled`, `environment` (`sandbox` or `live`),
`store_id`, and `store_password`. The Store ID and Store Password are stored
using Laravel's encrypted array cast. The API returns only credential-presence
flags and a masked Store ID; it never returns the password. Omitting a password
on an update preserves the previously saved value. A saved Admin-managed record
is authoritative, including when disabled. Legacy `.env` values are used only
until the first Admin-managed record is saved.

Example request (send over HTTPS and never place the password in frontend
source or logs):

```json
{
  "is_enabled": true,
  "environment": "sandbox",
  "store_id": "YOUR_STORE_ID",
  "store_password": "YOUR_STORE_PASSWORD"
}
```

The following callback URLs are registered with the gateway automatically
from `APP_URL`:

- `POST /api/v1/webhooks/payments/sslcommerz/success`
- `POST /api/v1/webhooks/payments/sslcommerz/fail`
- `POST /api/v1/webhooks/payments/sslcommerz/cancel`
- `POST /api/v1/webhooks/payments/sslcommerz/ipn`

`APP_URL` must be the public HTTPS Laravel API origin. `STOREFRONT_URL` must
be the public storefront origin used for customer return navigation. Enable
IPN in the SSLCommerz merchant configuration and ensure the API host supports
TLS 1.2 or later.

## Finance treatment

Migration `2026_12_07_000000_add_sslcommerz_clearing_account.php` creates
system asset account `1030 — SSLCommerz Clearing`. Verified payments are
posted as customer receipts:

- Debit: SSLCommerz Clearing (1030)
- Credit: Customer Advances (2100)
- Allocation: the matching sales order

This deliberately records a customer advance, not sales revenue. A provider
refund is not treated as complete until the refund query confirms it; the
verified refund posts the reverse entry:

- Debit: Customer Advances (2100)
- Credit: SSLCommerz Clearing (1030)

Gateway payment attempts and refunds are visible through the staff API:
`GET /api/payments/storefront-gateway` and refund operations require the
`system.payments.update` permission. The attempt list requires
`system.payments.view`. Customer retry/balance collection is available through
`POST /api/v1/storefront/payments/sslcommerz/retry` and is bound to the last
checkout order and phone in the current Laravel session.

## Provider transaction limits and transaction queries

SSLCOMMERZ v4 documents a BDT transaction range of **৳10.00 to ৳500,000.00**
per payment attempt and a maximum 30-character merchant transaction ID.
MADINA validates the amount before creating a payment attempt. A configured
initial full/advance amount outside this range is rejected; a remaining
balance above ৳500,000 is collected in separate payment attempts. A partial
advance must not leave a positive balance below ৳10.00, because that balance
cannot be collected through the provider.

The transaction-ID query endpoint returns a list in `element[]`, not a
single top-level transaction. The Laravel adapter selects a matching
`tran_id` and prioritizes a successful `VALID` / `VALIDATED` result before
pending or failed rows. This is required to resolve a delayed or ambiguous
checkout attempt safely.

Refund initiation sends both the local `refund_trans_id` (required by the
provider's updated v4 refund API) and the reconciliation `refe_id`. Refund
completion remains pending until the provider's refund-status query confirms
the final result.

## Advance-payment policy

The default is full prepayment:

- `payment.sslcommerz_advance_type=full`
- `payment.sslcommerz_advance_value=100`

An administrator can change the type to `percentage` (value 1–100) or `fixed`
(value in BDT). The gateway session is created for the server-calculated
advance amount. Any remaining amount stays due on the order and can be
collected through a later payment attempt; each verified receipt is allocated
only for the amount actually collected. Keep the policy at
`full` unless the business has approved a partial-advance amount and the
remaining-balance collection process.

## Storefront shipping policy

The storefront delivery tariff is stored in Settings:

- `shipping.storefront_inside_dhaka_charge` — default BDT 70
- `shipping.storefront_outside_dhaka_charge` — default BDT 135
- `shipping.storefront_remote_charge` — default BDT 135
- `shipping.free_delivery_on_sslcommerz` — default enabled
- `shipping.dhaka_city_areas` — maintained area-name allowlist

The city-area allowlist is a starting list, not an official postal boundary
dataset. Review it against actual service coverage before launch. Unlisted
areas, including non-metropolitan areas in Dhaka District, receive the
outside-Dhaka tariff. A verified SSLCommerz advance receives free delivery only
while the gateway is configured; if the transaction fails or is cancelled,
the normal tariff is restored on the order.

## Pre-launch checks

1. Test session creation, success, fail, cancel and IPN in sandbox.
2. Confirm invalid validation IDs, amount mismatches, currency mismatches,
   duplicate callbacks and replayed callbacks never create a second receipt.
3. Confirm high-risk transactions remain in `manual_review`.
4. Test partial and full refunds, including repeated refund-status polling.
5. Reconcile gross gateway collections and refunds against the merchant
   settlement statement and bank deposit.
6. Confirm the live merchant account is approved and the merchant's active
   payment instruments, fees, refund permissions and settlement rules are
   documented.

Do not enable live mode until these checks pass in the actual merchant
sandbox/account. SSLCommerz credentials are not included in the patch.


## Settlement reconciliation (G-4)

The ERP Payments workspace includes an **SSLCommerz settlement reconciliation** section.

1. Export the merchant settlement statement and convert/map it to the CSV format below.
2. Select one operational location, the receiving bank account and an active gateway-fee expense account (required if fees are present).
3. Enter the settlement reference/date and the actual bank credit shown by the bank statement.
4. Import the CSV. The import creates a draft and does not post to the ledger.
5. Review gross, fees, refunds, expected net and actual bank credit. Resolve any mismatch before proceeding.
6. Reconcile only after the bank credit equals the computed net. The action posts a balanced journal and links it to the settlement.

Required CSV header:

```csv
type,reference,gross_amount,fee_amount,refund_amount,net_amount
```

- Payment row: `payment`, MADINA SSLCommerz transaction ID, gross amount, fee amount, `0.00`, and gross less fee.
- Refund row: `refund`, MADINA refund reference or SSLCommerz refund reference, `0.00`, any refund fee, refund amount, and the negative sum of refund plus fee.

Amounts are BDT decimals without currency symbols or thousands separators. See `docs/G0-G3-IMPLEMENTATION-RUNBOOK.md` for exact validation and journal treatment.
