# G-3 Courier Operations Runbook

## Scope

G-3 is implemented around the existing canonical `sales_order_shipments` lifecycle. Steadfast is the first API-connected provider. Other providers remain disabled until their own merchant credentials, API contracts and certification tests are supplied.

## Steadfast configuration

1. Open Backend → Shipping & Delivery → Courier Providers.
2. Configure Steadfast API Key, Secret Key, webhook token and approved HTTPS API base URL.
3. Credentials are encrypted at rest. API responses expose only credential-presence flags; never copy credentials into storefront configuration.
4. Use `production` only when the merchant has explicitly authorized production use. Steadfast sandbox availability/base URL must be confirmed directly with Steadfast; a sandbox configuration never silently falls back to the production portal.
5. Use Per-location availability overrides to disable a provider or restrict service zones for a specific warehouse/branch. If no override exists, global provider availability applies. Admin-configured weight rates remain provider-level.
6. Test the connection before enabling booking. The connection test reads merchant balance; it does not create a shipment.

## Booking and duplicate protection

- Confirm the sales order before booking.
- The system serializes booking attempts against the order row and enforces an idempotency key.
- An order with an existing non-terminal shipment cannot create a second consignment. Resolve the original consignment, request/confirm cancellation or return, and only then book again.
- A failed booking must be reconciled against the courier merchant portal before using the controlled retry action. A network timeout can occur after a provider has accepted a request.
- Manual booking requires a tracking/reference code and an audit reason. Verify the consignment in the courier portal before recording it.

## Tracking

- Staff can refresh a Steadfast shipment from the Shipping & Delivery register.
- `couriers:sync-steadfast` polls eligible active shipments and records immutable shipment events.
- Scheduler cadence is every ten minutes. Run `php artisan schedule:work` locally or configure Laravel's scheduler in production.
- The scheduled command checks up to 100 due shipments per run. Run `php artisan couriers:sync-steadfast --limit=250` for a controlled catch-up.
- Unknown provider statuses and invalid backward transitions are recorded/reported without overwriting the canonical shipment state.
- Webhook callbacks require the configured bearer token. Configure the callback as `https://YOUR-API-HOST/api/v1/webhooks/couriers/steadfast` only if the provider/account supports the required callback contract.

## Return requests

- A return request is sent to Steadfast only for an eligible Steadfast consignment. The `create_return_request` endpoint/payload must be confirmed against the API contract enabled for the merchant account; public third-party references are not a substitute for account-issued documentation.
- The system records the request and provider response but does not mark the shipment returned. The canonical status changes only after a provider tracking response/webhook or a reasoned manual status update confirms the return.
- Ambiguous provider outcomes enter manual review; do not submit a second request until the merchant portal confirms the first request's state.

## COD settlement CSV

Open Backend → Shipping & Delivery → COD Settlements. Download the CSV template. Required columns:

`tracking_code,invoice_reference,gross_cod,delivery_charge,cod_fee,return_charge,adjustment,net_payable`

Each row must satisfy:

`net_payable = gross_cod - delivery_charge - cod_fee - return_charge + adjustment`

- Duplicate tracking codes within a file are rejected.
- Rows are matched to known Steadfast shipment tracking codes and the statement gross COD is compared with the shipment COD snapshot. Amount mismatches require a reasoned manual match. Previously imported shipments cannot be counted twice in another statement.
- Unmatched/duplicate lines must be investigated and manually matched with the exact shipment tracking code plus an audit reason before payout reconciliation.
- Reconciliation requires all rows matched and location-manage access for every matched order.
- Actual cumulative bank/cash receipt is compared to the statement net payable. The result is `reconciled`, `short_paid` or `overpaid` with a recorded variance and actor. Short/overpaid batches can be reconciled again when additional payout evidence arrives; each prior reconciliation snapshot is retained. Fully reconciled batches are locked.
- G-3 records operational COD settlement evidence. Finance journal posting and chart-of-account mapping remain in G-4; this screen does not claim to post accounting entries.

## Local verification

```powershell
php artisan optimize:clear
php artisan migrate
php artisan schedule:work
```

Run the focused test:

```powershell
php -d memory_limit=1G .\vendor\bin\pest tests/Feature/ShippingDeliveryDashboardTest.php
```

Then run the full suite:

```powershell
php -d memory_limit=1G .\vendor\bin\pest
```

Do not use `migrate:fresh` or `db:wipe`.
