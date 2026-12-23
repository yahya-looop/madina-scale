# MADINA Scale — Laravel Backend & ERP Reference

**Updated:** 23 December 2026  
**Repository:** `madina-scale` monorepo  
**Backend source of truth:** Laravel application at repository root  
**Purpose:** Primary working reference for future backend/ERP analysis, implementation and regression work.

> This file supersedes the older backend patch notes, audits, runbooks and batch documents that were previously scattered through `docs/`. Use current source and migrations as authority when a document statement differs from implementation.

## 1. Architecture and boundaries

MADINA Scale is a monorepo with a Laravel modular-monolith backend and a separate Nuxt public Storefront.

- **Laravel root application:** business rules, PostgreSQL persistence, staff authentication/authorization, versioned APIs, webhooks, integrations, CMS and public SEO endpoints.
- **Staff ERP:** Laravel + Inertia + Vue 3 + TypeScript + Vite under `resources/`. Keep it; it is not the public Storefront.
- **Public Storefront:** Nuxt 4 under `storefront/`; see `PROJECT-STOREFRONT-REFERENCE.md`.
- **Database:** Laravel migrations and Eloquent models are authoritative. Use additive migrations and preserve transactional history.
- **API namespaces:** `/api/v1/backend/*` for staff APIs; `/api/v1/storefront/*` for customer website APIs. The backend route file is also required under the compatibility `/api/*` namespace; new first-party staff UI should use `/api/v1/backend/*`.

Do not move Laravel into a new `backend/` folder, replace Inertia, remove staff routes, or make Nuxt authoritative for commerce calculations.

## 2. Technology and repository map

| Area | Current implementation |
|---|---|
| PHP | `^8.3` |
| Laravel | `^13.17` |
| Staff UI | Vue 3, Inertia Laravel 3, TypeScript, Vite |
| Realtime | Laravel Reverb + Laravel Echo / Pusher client |
| Tests | Pest 5, PHPUnit-compatible Laravel feature tests |
| Frontend tooling | Node/npm; root ERP build and Storefront build are separate |
| Public frontend | Nuxt `^4.2.1` in `storefront/` |

Important paths:

```text
app/
  Http/Controllers/       Staff, public and API controllers
  Models/                 Eloquent domain models
  Services/               Business rules and integration services
  Policies/ Middleware/   Authorization and request enforcement
database/
  migrations/             Additive schema history
  seeders/                Permissions, modules, navigation and reference data
resources/js/
  pages/                  Inertia ERP pages
  components/             Shared ERP UI components
  config/navigation.ts    Static navigation fallback
routes/
  web.php                 Public web routes and SEO resources
  backend.php             Staff Inertia routes
  api.php                 Public API and backend API loader
  api/backend.php         Staff API routes
tests/
  Feature/                Business/API acceptance tests
  Concurrency/            Locking and race-condition tests
docs/                     Three maintained project references
```

Current source inventory in the supplied 23 December archive: 71 HTTP controller PHP files, 53 service PHP files, 109 model PHP files, 127 migration PHP files, 79 test PHP files and 63 ERP page Vue files. These are repository inventory counts, not quality or completion scores.

## 3. Backend domain map

The current source contains implementation across these domains:

- **Identity and access:** staff users, roles, permissions, module states, protected routes, permission-aware navigation and activity logging.
- **Product catalogue:** products, categories, brands, units, attributes, variants, product media and product lifecycle.
- **Pricing and promotions:** price calculation, discounts, coupons/offers, flash sales and promotion validation.
- **Inventory:** stock ledger, valuation, weighted-average costing, movements, reservations, transfers and operational stock controls.
- **Procurement:** suppliers, purchase orders, approval/rejection, revisions, goods receiving, supplier invoices and finance integration.
- **Sales:** orders, order items, fulfilment operations, status lifecycle, adjustments, returns and location-scoped access.
- **Customers and CRM:** customer records, groups/segments, leads, activities, B2B accounts and quotations.
- **Payments:** payment gateway configuration, SSLCommerz lifecycle, payment attempts, advance/balance collection, refunds and settlement reconciliation.
- **Shipping:** courier provider configuration, Steadfast booking/tracking/webhooks, delivery operations, COD settlement and exception handling.
- **Finance and accounting:** journals, ledgers, allocations, customer advances, statements, fiscal periods, cash flow and controlled bank/gateway/courier reconciliation.
- **Website/CMS:** pages, revisions, reusable sections, media, banners, site settings, public page rendering, sitemap and robots.
- **Communication:** staff Inbox/team messaging and customer website support conversations.
- **Operations:** analytics, reports, developer console, API providers, module management, feature flags, menu registry, settings and locations.

Extend existing controllers/services and transactional boundaries rather than creating parallel implementations of established business rules.

## 4. Security and data invariants

1. Laravel is authoritative for price, promotion, stock availability, delivery charge, tax, payment state, order totals and customer identity.
2. Never trust browser totals, payment redirect parameters, user-supplied stock or client-side delivery fees.
3. Use permission middleware and service-level authorization. Location-scoped records must remain scoped to the user's permitted locations.
4. Provider secrets must be encrypted at rest and masked from API responses and logs.
5. Posted financial journals and stock movement history are immutable. Corrections use controlled reversal/adjustment flows.
6. Payment, refund, receipt and settlement operations require stable source references and idempotency boundaries.
7. Preserve existing orders, customers, payments, stock and audit history. Never use `migrate:fresh` or `db:wipe` on the working database.
8. Keep webhook signature/verification, throttling, CSRF/session behavior and provider fail-closed behavior intact.
9. Do not expose customer or visitor private data in public APIs or logs.

## 5. Payment, delivery and finance contract

### Checkout and payment

- New customer checkout methods are **SSLCommerz** and **Cash on Delivery (COD)**.
- bKash and Nagad are hosted payment channels inside SSLCommerz, not independent MADINA checkout methods.
- New standalone bank transfer checkout is retired; historical bank-transfer records remain for controlled legacy administration.
- Bangladesh / BDT only until an approved international country, carrier, tax, currency and settlement matrix exists.
- SSLCommerz hosted checkout v4, server-side validation/query, callback/IPN lifecycle and payment-attempt records exist.
- Verified receipts post to SSLCommerz Clearing (1030) against Customer Advances (2100), with explicit order allocation.
- Full, fixed/percentage advance and remaining-balance collection are supported by the payment service.
- Refund initiation and provider status query exist. A refund is complete only after verified `refunded`; initiation/processing is not completion.

### Refund reliability controls

- Amount reservation is protected by payment-attempt locking.
- Refund requests require idempotency keys. Replays of the same key/payload return the original request; changed payload reuse is rejected.
- A second refund is blocked while a prior request is `initiating`, `pending` or `manual_review`.
- Ambiguous timeout, connection, unknown or unqueryable provider outcomes become `manual_review`, not automatic failure.
- Reserved refund amounts are released only on explicit provider failure; stale responses cannot downgrade terminal states.
- Finance posting is idempotent using `SSL-REFUND-{refund_reference}`.
- Staff manual resolution requires evidence, actor metadata and a provider refund reference when confirming a refund.
- The 12 December 2026 Batch 04 migration adds manual resolution metadata without rewriting historical payment data.

**Operating rule:** Never blindly retry a timed-out refund. Check the SSLCommerz merchant portal, record evidence, then use controlled reconciliation. An ambiguous provider result remains under review.

### Delivery and courier

- Steadfast is the first courier integration target.
- Default delivery tariff is Dhaka City ৳70 and outside Dhaka ৳135; backend-managed rules are authoritative and configurable.
- Eligible SSLCommerz advance/prepayment can receive free delivery; failed/cancelled payment must restore the normal charge safely.
- Booking, retry, tracking/webhook and COD settlement foundations exist. Live merchant certification and full COD settlement UAT remain release gates.
- Provider sandbox must fail closed and must never fall back to a production host.

Settlement import template headers (retained here so the docs folder needs no separate CSV template files):

```csv
# SSLCommerz settlement
type,reference,gross_amount,fee_amount,refund_amount,net_amount
```

```csv
# Steadfast COD settlement
tracking_code,invoice_reference,gross_cod,delivery_charge,cod_fee,return_charge,adjustment,net_payable
```

### Finance invariants

- Customer advance is a liability until the approved revenue-recognition policy says otherwise.
- Gateway gross, fees, refunds and net bank settlement must reconcile.
- Courier COD, fees, deductions and bank remittance must reconcile at order level.
- Posted journals are immutable; corrections use reversals/adjustments.
- Order allocations and refund balances cannot exceed verified paid amounts.

## 5A. Executive Dashboard and role-aware business intelligence

`GET /backend/dashboard` renders the Inertia `Dashboard` page through `DashboardController` and `DashboardService`. The dashboard remains a read-only reporting surface; operational records continue to be created and changed through their module workflows.

### Data and reporting rules

- Reporting ranges are `7`, `30`, `90` days and year-to-date. Current-period sales figures are compared with the immediately preceding period of equal length.
- Gross sales (order grand total), valid order count, distinct purchasing customers, average order value, order status, daily trend, sales channels, recent orders and top products are sourced from `sales_orders` and `sales_order_items`, scoped to locations visible to the signed-in user.
- Lifetime business history uses all valid, location-visible orders and reports gross order value and is independent of the selected reporting period.
- Returning customers are customers with a valid order in the selected period and at least one earlier valid order.
- Fulfillment rate is delivered/completed orders divided by valid orders in the selected period.
- Product economics use `fulfilled_cost_quantity` and `fulfilled_cost_value` snapshots only. Gross profit/margin are explicitly limited to costed fulfilled order lines; they are not a substitute for the full-period accounting P&L.
- Inventory indicators use `inventory_stocks` and the user's location scope.
- Sales returns and refunds use location-scoped `sales_returns` records and require `system.sales_returns.view`. Finance snapshot uses posted journal entries and chart-of-account codes `1000`, `1010`, `1020`, `1100`, and `2000` for cash/bank, receivables and payables.
- Procurement health uses open purchase orders and supplier invoices outstanding; shipment health uses `sales_order_shipments`.
- Traffic, product views, conversion and paid marketing ROAS remain unavailable unless reliable tracking/attribution sources are connected. No sample traffic or fabricated campaign data is rendered.

### Role and data visibility

Dashboard sections and quick actions are controlled by the same module permissions used elsewhere in the ERP: orders, customers, products, inventory, finance, procurement, marketing, shipping and reports. Sales data is not returned to users without `system.orders.view`; product and inventory data are separately gated. Finance and procurement summaries require their respective view permissions. Order, item, inventory, finance and procurement queries are location-scoped where their underlying records carry location ownership.

### Current dashboard UI

The Dashboard page now includes a business overview header with reporting-period control and refresh, role context, priority tasks, permission-aware KPI cards, sales/order analytics, order distribution, top products, recent orders, inventory health, customer growth, lifetime history, sales-channel performance, costed fulfilled-line economics, posted-ledger finance balances, procurement health and delivery operations. Sections collapse according to the user's active module permissions.

### Dashboard verification gates

- Run `tests/Feature/DashboardTest.php` after installing the project's required PHP extensions.
- Run `npm run types:check` and `npm run build` from the project root with the supported Node version and platform-specific optional dependencies installed.
- Validate representative roles (Sales, Inventory, Finance, Procurement, Marketing and a restricted role), users with one and multiple locations, empty datasets, and non-empty ledger/order histories.
- Reconcile dashboard totals against Orders, Inventory, Finance, Procurement and Shipping pages before production sign-off.

## 6. Website Management and SEO — current implementation

### CMS page model and editor

`CmsPage` stores title, slug, excerpt/content/sections, featured image, status/publication time, SEO title, description, keywords, canonical URL, `robots_index` and `robots_follow`. The CMS API validates metadata and records revision snapshots before updates. Existing CMS page editing remains the authoritative way to change page-level SEO metadata.

### Public SEO endpoints

- `GET /robots.txt` is served by `PublicSeoController::robots()`. It allows public crawling, disallows `/backend/` and `/api/`, and points to the generated sitemap.
- `GET /sitemap.xml` is served by `PublicSeoController::sitemap()`. It includes the public home/products entry points, published or already-due scheduled CMS pages with `robots_index=true`, and eligible active visible products.
- Scheduled pages in the future and non-indexable pages are excluded.
- Search Console performance metrics are not available until a provider is connected. Do not display invented impressions, clicks or ranking data.

### SEO Management ERP page

The SEO page is a live audit/operations view, not a second CMS editor. It reads `GET /api/v1/backend/seo/overview` (permission: `system.seo.view`) and reports total/published/indexable/noindex pages, missing title/description counts and a searchable status-filtered metadata table. It links to the live sitemap and robots resources and routes metadata edits to Content Pages.

The SEO dashboard endpoint is read-only. It does not create a second metadata persistence path. Page title/description/canonical/index/follow changes continue through the CMS page editor and existing CMS update API.

### Duplicate SEO navigation correction

The SEO menu was registered by two seeders using different keys, which could create a nested SEO item plus a second duplicate entry. The single canonical owner is `WebsiteManagementMenuSeeder`; `MenuRegistrySeeder` no longer defines a second SEO child. A cleanup migration removes legacy `/backend/seo` menu rows except the canonical `content.content.seo-management` key. Keep this single-source rule in future menu changes.

## 7. Staff Inbox and messaging

The staff sidebar label is **Inbox** and the route remains `/backend/messaging`. The messaging UI supports website support and private team conversations, permission-scoped inbox lists, message history, assignment, status changes, read state and visitor/session details where applicable. Realtime availability depends on Reverb/Echo configuration; polling fallback is not equivalent to guaranteed realtime delivery. Never claim WebSocket delivery unless the connection is active and verified.

## 8. Local development and validation

### Laravel backend / ERP

```powershell
cd C:\Projects\madina-scale
php artisan serve --host=127.0.0.1 --port=8001
```

Optional processes:

```powershell
php artisan queue:work --tries=3 --timeout=120
php artisan schedule:work
php artisan reverb:start --host=127.0.0.1 --port=8080
```

After reviewing and backing up the database, apply additive migrations:

```powershell
php artisan migrate
php artisan optimize:clear
```

### Verification

```powershell
cd C:\Projects\madina-scale
php -d memory_limit=1G .\vendor\bin\pest
vendor\bin\pint --test
php artisan route:list --path=api/v1/backend
```

Focused payment checks:

```powershell
php -d memory_limit=1G .\vendor\bin\pest tests/Feature/Payments/StorefrontPaymentLifecycleTest.php
php -d memory_limit=1G .\vendor\bin\pest tests/Feature/Payments/SslCommerzClientTest.php
```

For the SEO update, also run:

```powershell
php -d memory_limit=1G .\vendor\bin\pest tests/Feature/SeoManagementDashboardTest.php
php artisan migrate
php artisan db:seed --class=MenuRegistrySeeder
php artisan db:seed --class=WebsiteManagementMenuSeeder
php artisan route:list --path=api/v1/backend/seo
```

The archive reviewed for this update excludes installed `vendor/` and `node_modules/` from the analysis workspace. PHP syntax checks can be run on changed files, but Laravel/Pest integration tests, migrations against the user's PostgreSQL database and browser acceptance must be completed in the user's Windows project environment before claiming full verification.

## 9. Safe change workflow

1. Inspect the latest project archive and current routes, models, services, migrations, tests and Git history.
2. Reuse existing services and contracts; avoid duplicate controllers, state or menu registration.
3. Add an additive migration for persisted schema/data corrections; never delete business history.
4. Add feature/concurrency tests for changed behavior.
5. Run focused tests, full tests, Pint, route checks and frontend build in the supported local environment.
6. Record actual validation results and remaining release gates in `PROJECT-CHANGELOG-AND-STATUS.md`.
7. Do not package `.env`, secrets, generated dependencies, local databases or build artifacts in patch archives.
