# MADINA Scale — Single Website Go-Live Implementation Batch 01

## Deployment decision

- Deployment model: **Single Website First**
- First courier: **Steadfast**
- Storefront: Laravel API + Nuxt 4
- Existing customer/order/inventory data must be preserved.
- No destructive database reset is permitted.
- This batch contains no database migration.

## Implemented in this batch

### 1. Storefront catalogue

- Product search now checks product name, short description, full description, product SKU, model number, barcode, variant SKU/barcode and brand name.
- Added brand filter API parameter.
- Added minimum/maximum effective-price filters.
- Added sort modes: recommended, newest, price ascending/descending, name ascending/descending.
- Added `in_stock=1` filter.
- Product responses expose only safe availability status (`in_stock`, `out_of_stock`, `untracked`); exact stock quantities are not exposed publicly.
- Product cards prefer an available variant when one is available.

### 2. Inventory-aware cart and checkout

- Added a centralized `StorefrontInventoryAvailability` read service.
- Availability is calculated from stock minus reserved quantity across active locations.
- Variant-level stock is preferred; legacy product-level stock is used only when variant-level stock is absent.
- Adding a product and updating cart quantity are rejected when tracked stock is insufficient.
- Checkout revalidates stock again so stale carts cannot submit known out-of-stock quantities.
- Untracked products remain purchasable to preserve existing installations where inventory tracking has not been initialized.

**Important boundary:** this batch does not create a reservation at customer checkout. The existing order workflow intentionally defers stock reservation; reservation policy, expiry, concurrent checkout serialization and staff confirmation must be completed and accepted as a separate inventory lifecycle change before claiming oversell protection.

### 3. Customer order tracking

- Tracking result refreshes automatically every 20 seconds while the page is open.
- Added manual refresh control and last-checked timestamp.
- Automatic refresh uses the last successfully verified order reference and phone, not values subsequently typed into the form.
- The existing secure reference + phone lookup remains unchanged.

The automatic refresh is polling, not a WebSocket guarantee. Courier webhook delivery remains the path for prompt status changes; polling keeps the displayed state fresh when the customer page is open.

### 4. Steadfast Admin configuration

- Courier booking now prefers the encrypted `CourierProvider` credentials saved in ERP.
- Managed provider enable/disable state is authoritative when a provider record exists.
- Existing `.env` configuration remains a compatibility fallback when no managed provider record exists.
- Steadfast webhook authentication can use the Admin-managed `webhook_token`; the legacy global webhook secret remains a fallback.
- Added a permission-protected Steadfast connection test using `GET /get_balance`.
- Connection result updates provider health status and writes a provider audit event.
- Added ERP UI controls for testing the connection and entering the webhook token.

### 5. Regression tests added

- Variant SKU search and stock status.
- Reject add-to-cart when tracked stock is exhausted.
- Reject cart quantity above available stock.
- Revalidate stock at checkout after availability changes.
- Steadfast booking uses encrypted Admin-managed API credentials.

## Files changed

- `app/Services/StorefrontInventoryAvailability.php` (new)
- `app/Http/Controllers/Api/V1/Storefront/CatalogController.php`
- `app/Http/Controllers/Api/V1/Storefront/CartController.php`
- `app/Http/Controllers/StorefrontCartController.php`
- `app/Services/CourierIntegrationService.php`
- `app/Http/Controllers/CourierProviderController.php`
- `app/Http/Controllers/OrderOperationsController.php`
- `routes/api/backend.php`
- `resources/js/pages/Shipping/CourierProviders.vue`
- `storefront/app/components/ProductCard.vue`
- `storefront/app/pages/products/index.vue`
- `storefront/app/pages/products/[slug].vue`
- `storefront/app/pages/track-order.vue`
- `tests/Feature/PublicStorefrontTest.php`
- `tests/Feature/ShippingDeliveryDashboardTest.php`

## Apply on Windows PowerShell

Extract the ZIP and copy its `madina-scale` contents over the matching files in:

```powershell
C:\Projects\madina-scale
```

Then run:

```powershell
cd C:\Projects\madina-scale
php artisan optimize:clear
php -l app\Services\StorefrontInventoryAvailability.php
php -l app\Http\Controllers\Api\V1\Storefront\CatalogController.php
php -l app\Http\Controllers\Api\V1\Storefront\CartController.php
php -l app\Http\Controllers\StorefrontCartController.php
php -l app\Services\CourierIntegrationService.php
php -l app\Http\Controllers\CourierProviderController.php
php -l app\Http\Controllers\OrderOperationsController.php
php -l routes\api\backend.php
php artisan test --filter=PublicStorefrontTest
php artisan test --filter=PublicOrderTrackingTest
php artisan test --filter=ShippingDeliveryDashboardTest
```

Nuxt checks:

```powershell
cd C:\Projects\madina-scale\storefront
npm run typecheck
npm run build
```

No migration command is needed for this batch.

## Steadfast ERP setup

1. Open ERP → Shipping & Delivery → Courier Providers.
2. Configure the existing Steadfast provider.
3. Enter API Key and Secret Key.
4. Optionally set `base_url`; otherwise the configured default is used.
5. Enter a separately generated `webhook_token`.
6. Save and use **Test connection**.
7. Configure the Steadfast merchant webhook callback as:

   `https://YOUR-LARAVEL-API-DOMAIN/api/v1/webhooks/couriers/steadfast`

8. Configure the webhook bearer token to exactly match the saved `webhook_token`.
9. Do not enable live booking until a controlled test booking and tracking update have been verified.

The `environment` field is retained as provider metadata. It does not automatically switch Steadfast API hosts. A managed provider marked `sandbox` must have an explicitly configured sandbox base URL; without one, the booking and connection test fail closed rather than falling back to the production portal. Use only a base URL supplied/confirmed by Steadfast for the merchant account.

## Not yet certified / next implementation batches

This batch is **not a production release certification** and does not claim G1–G7 complete.

### G1 remaining
- Stock reservation / expiry and concurrency-safe order confirmation policy.
- Customer address book and account order detail enhancements.
- Full mobile/desktop checkout UAT.
- Cart and checkout idempotency/race tests.

### G2 remaining
- ERP-managed SSLCommerz Store ID / Store Password / Live-Sandbox mode.
- Sandbox transaction, callback/IPN, refund and settlement verification.
- Full/partial advance and balance collection acceptance.

### G3 remaining
- Steadfast delivery-status polling fallback and event reconciliation.
- Delivery exception, return-to-origin and controlled rebooking UAT.
- Courier COD settlement and payout reconciliation.
- Provider-specific webhook payload verification with the merchant account.

### G4–G7 remaining
- Order-to-cash accounting and financial statements.
- Customer/lead/order identity synchronization.
- GA4/GTM/Meta event pipeline and deduplication.
- Security, backups/restore, monitoring, load testing and signed UAT.

## Verification status for this patch

- PHP syntax checks: passed for all changed PHP files.
- Vue `<script setup>` TypeScript transpilation checks: passed for all changed Vue files.
- Full Laravel/Pest suite: not run in this isolated source workspace because `vendor/` was excluded from the uploaded archive.
- Nuxt `vue-tsc` and production build: not run because `node_modules/` was excluded from the uploaded archive.
