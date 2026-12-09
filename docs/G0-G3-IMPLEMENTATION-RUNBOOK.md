# MADINA Scale — G-0 through G-3 implementation and local runbook

## Scope and release boundary

This runbook describes the current Bangladesh BDT Storefront payment scope:

- **G-0 — release safety:** additive migrations, baseline/test gates, no destructive database reset.
- **G-1 — Storefront checkout:** COD and SSLCommerz only for new orders; server-authoritative delivery quote; Dhaka City/outside Dhaka tariffs; configured free delivery for verified full SSLCommerz prepayment.
- **G-2 — payment lifecycle:** SSLCommerz hosted checkout, server-side transaction validation, callbacks/IPN, idempotent customer receipt allocation, risk review, balance collection and verified refunds.
- **G-3 — settlement reconciliation:** import merchant statement CSV, match each payment/refund to verified MADINA records, compare the expected net with the actual bank credit, and post a balanced journal against SSLCommerz Clearing (1030).

The public checkout is Bangladesh/BDT only. International country/currency/shipping/tax/customs support is intentionally not enabled. A completed source patch is not a merchant go-live certification: sandbox callbacks, merchant settlement files and production credentials must still be verified by the business.

## G-3 accounting treatment

For each verified payment, the existing payment workflow posts:

- Debit SSLCommerz Clearing (1030)
- Credit Customer Advances (2100)

A verified refund reduces the clearing balance through the existing refund reversal. When the merchant pays out a settlement, the reconciliation journal posts:

- Debit receiving bank account — net payout
- Debit gateway-fee expense account — gateway fees
- Credit SSLCommerz Clearing (1030) — gross payments less refunds

The required equality is:

`net bank payout = gross payments - gateway fees - refunds`

The statement import is draft-only. It does not change account balances. Only an authorized reconciliation action posts the journal. A draft with a bank-credit mismatch cannot be posted. Reconciled statements and their posted journals are immutable through this workflow.

## Settlement CSV format

UTF-8 CSV, comma-delimited, with this exact header:

```csv
type,reference,gross_amount,fee_amount,refund_amount,net_amount
```

Example:

```csv
type,reference,gross_amount,fee_amount,refund_amount,net_amount
payment,MS260001ABC,1000.00,25.00,0.00,975.00
refund,MSRF260001XYZ,0.00,0.00,100.00,-100.00
```

Rules:

- `payment` reference is the MADINA SSLCommerz transaction ID (`tran_id`). Gross must match the verified payment attempt.
- `refund` reference is the MADINA refund reference or SSLCommerz refund reference. The refund must already be confirmed as `refunded`.
- Payment rows require `gross_amount > 0`, `fee_amount >= 0`, `refund_amount = 0`, and `net_amount = gross_amount - fee_amount`.
- Refund rows require `gross_amount = 0`, `refund_amount > 0`, and `net_amount = -(refund_amount + fee_amount)`. Use `fee_amount` for any additional refund processing fee charged by the gateway.
- Amounts use BDT with up to two decimal places. Do not include currency symbols or thousands separators.
- One settlement batch is imported per operational location. Split a statement into location-specific batches if the merchant settlement covers more than one location.
- A reference/payment/refund can be included in only one settlement batch.
- Import supports up to 5,000 rows and a 5 MB CSV.
- A settlement must have a positive net bank payout. A bank-credit discrepancy remains a draft until corrected.

## Chart of accounts prerequisites

Before reconciling, confirm:

1. `1030 — SSLCommerz Clearing` exists, is active and is a cash/bank asset account.
2. The actual receiving bank account is active and marked as a cash/bank account.
3. A gateway-fee expense account exists and is active. It is required whenever the imported statement includes fees.
4. The operator has `system.payments.view`, `system.payments.update`, and manage access to the selected operational location.

Do not create a manual journal to clear the same settlement after using the reconciliation action; that would double-post it.

## Local development — Windows PowerShell

Run the required processes in separate terminals. Start PostgreSQL/Redis (or the database/cache services configured in the Laravel `.env`) before Laravel.

### Terminal 1 — Laravel API and ERP backend

```powershell
cd C:\Projects\madina-scale
php artisan serve --host=127.0.0.1 --port=8001
```

Laravel API origin: `http://127.0.0.1:8001`

### Terminal 2 — Nuxt public Storefront

```powershell
cd C:\Projects\madina-scale\storefront
if (-not (Test-Path .env)) { Copy-Item .env.example .env }
npm run dev -- --host 0.0.0.0 --port 8000
```

Storefront: `http://localhost:8000`

The Nuxt proxy target defaults to Laravel at `http://127.0.0.1:8001`. Keep `NUXT_LARAVEL_PROXY_TARGET` private; do not prefix it with `NUXT_PUBLIC_`.

### Terminal 3 — Laravel ERP Vite assets

Run this when developing the Inertia/Vue staff ERP UI:

```powershell
cd C:\Projects\madina-scale
npm run dev -- --host 127.0.0.1 --port 5173
```

### Terminal 4 — Queue worker

Run this when testing queued notifications, messaging, integrations or background jobs:

```powershell
cd C:\Projects\madina-scale
php artisan queue:work --tries=3 --timeout=120
```

### Terminal 5 — Scheduler

Run this when testing scheduled Laravel tasks:

```powershell
cd C:\Projects\madina-scale
php artisan schedule:work
```

### Terminal 6 — Laravel Reverb (optional, for realtime chat/broadcasting)

Run this when realtime broadcasting is enabled in `.env`:

```powershell
cd C:\Projects\madina-scale
php artisan reverb:start --host=127.0.0.1 --port=8080
```

### Terminal 7 — SSLCommerz sandbox callback tunnel (only for end-to-end sandbox tests)

SSLCommerz must be able to reach Laravel's callback URLs. Use a public HTTPS tunnel only during the sandbox test:

```powershell
ngrok http 8001
```

Set Laravel `APP_URL` to the current ngrok HTTPS origin, clear config cache, and restart Laravel. Keep `STOREFRONT_URL` set to the Nuxt storefront origin. The tunnel URL changes between sessions unless a reserved domain is configured. Do not expose `.env` or merchant credentials.

## Apply and verify a source patch

After copying replacement files into the project:

```powershell
cd C:\Projects\madina-scale
php artisan optimize:clear
php artisan migrate --force
```

No `migrate:fresh`, `db:wipe`, or database reset is part of this workflow.

Run backend tests and static checks:

```powershell
php -d memory_limit=512M artisan test
vendor\bin\pint --test
vendor\bin\phpstan analyse --memory-limit=512M
```

Run the root staff ERP checks:

```powershell
npm run check
npm run types:check
```

Run Nuxt checks:

```powershell
cd C:\Projects\madina-scale\storefront
npm run typecheck
npm run build
```

Verify the settlement routes:

```powershell
cd C:\Projects\madina-scale
php artisan route:list --path=api/v1/backend/payments/sslcommerz-settlements
```

## Operational acceptance checklist

- [ ] COD and SSLCommerz are the only payment methods exposed for new Storefront orders.
- [ ] bKash/Nagad are available only as channels inside the SSLCommerz hosted checkout when enabled on the merchant account.
- [ ] Server-calculated BDT totals and delivery tariffs cannot be overridden by the browser.
- [ ] Failed/cancelled online payments do not remain marked paid.
- [ ] Duplicate/replayed callbacks cannot create a second receipt.
- [ ] Refund status is not treated as complete until SSLCommerz confirms it.
- [ ] CSV rejects unknown, duplicate, unverified, mismatched or previously settled payment/refund references.
- [ ] Settlement import creates a draft only.
- [ ] A bank-credit mismatch cannot be reconciled.
- [ ] Reconciliation posts exactly one balanced journal and links it to the settlement batch.
- [ ] Repeating the reconcile request cannot post a second journal.
- [ ] Full sandbox payment, callback/IPN, refund and settlement statement tests pass before production mode is enabled.
