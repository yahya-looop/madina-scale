# MADINA Scale — Project Status & Change History

**Updated:** 23 December 2026  
**Latest supplied Git commit:** `25ea908` — `Update: Backend interface ui`  
**Purpose:** Single cross-project status and chronological history for future work. Read this file first, then the backend or Storefront reference relevant to the task.

## 1. Current project status at a glance

MADINA Scale is an active monorepo with:

- Laravel modular-monolith backend and Inertia/Vue staff ERP at repository root.
- Independent Nuxt 4 public Storefront under `storefront/`.
- PostgreSQL as the application database in the target local setup.
- Versioned staff and Storefront APIs.
- Existing source for product/catalogue, inventory, procurement, orders, customers/CRM/B2B, payments, shipping, finance/accounting, CMS/SEO, messaging, analytics, reports, permissions, settings and developer tools.

**Important:** Implemented source is not the same as production acceptance. Do not claim go-live readiness until the relevant tests, provider UAT, security checks, backup/restore and browser acceptance gates pass in the target environment.

## 2. Architecture decisions — keep fixed

| Decision | Current standard |
|---|---|
| Repository | One Git monorepo |
| Backend | Laravel modular monolith at repository root |
| Staff ERP | Laravel + Inertia + Vue; retain it |
| Public website | Independent Nuxt 4 app in `storefront/` |
| Business/data authority | Laravel and PostgreSQL |
| Staff API | `/api/v1/backend/*` |
| Storefront API | `/api/v1/storefront/*` |
| Initial market | Bangladesh / BDT |
| Checkout | SSLCommerz + COD |
| Courier | Steadfast first |
| Delivery defaults | Dhaka City ৳70; outside Dhaka ৳135; backend-configurable |
| Free delivery | Eligible SSLCommerz prepayment |
| International operations | Disabled until operating matrix approval |

Do not move Laravel into another folder, remove Inertia/ERP routes, create duplicate business-rule systems, or make Nuxt the authority for price, stock, delivery, payment or customer identity.

## 3. Recent implementation history

The repository Git log shows the following broad workstream sequence. Commit subjects are summarized by date; use `git log` and the source diff for exact file-level attribution.

| Date | Main workstream recorded in Git history |
|---|---|
| 1–5 Nov 2026 | Sales UI, product/catalogue, procurement/suppliers, warranty/service, CRM/marketing, authorization and accounting hardening |
| 10–15 Nov | API/security hardening, customer/order scope security, media lifecycle, backend/storefront URL rules, inventory valuation and ledger reconciliation, procurement and Storefront foundations |
| 17–22 Nov | Nuxt homepage/navigation, product detail, mobile layout, cart/checkout and project architecture |
| 23–26 Nov | Courier provider integration, checkout/courier selection, product weight and delivery-rate engine |
| 28–30 Nov | Pricing/discount totals, concurrency, live messaging, notification, CMS and Storefront management |
| 1–5 Dec | Settings/configuration, live chat reliability/security, multi-channel messaging and deployment readiness |
| 6–9 Dec | CMS page management, Inbox UI, SSLCommerz/payment lifecycle, checkout and deployment hardening |
| 10–14 Dec | Payment integration, courier operations, COD/finance/accounting integration and settlement workflows |
| 16–17 Dec | Customer/order concurrency and API/analytics updates |
| 18 Dec | Storefront website features and banner updates |
| 20–23 Dec | Laravel backend navigation, icons and ERP UI; locations, settings, analytics, reports, marketing, users, developer pages and Inbox updates |

Recent exact commits from the supplied archive:

```text
25ea908  2026-12-23  Update: Backend interface ui
d8c5630  2026-12-22  update: backend menu pages ui
9812550  2026-12-22  Update: backend menu ui
eaa1bef  2026-12-22  Update: Menu and pages design ui
5236f4d  2026-12-22  Update: backend menu ui
db587d0  2026-12-21  Update: backend ui
a4fd094  2026-12-21  Update: Laravel backend menu & icon
c3aaf1a  2026-12-20  Update laravel backend design
00364ac  2026-12-18  Update: storefront banner
ecaa17f  2026-12-18  upadte: website features
e377c3e  2026-12-17  Update: API & analytics system
97dd0f6  2026-12-17  Update concurrency & custer with orders
```

### ERP/UI changes confirmed in recent source and project work

- Standardized Orders Management page header pattern: breadcrumb, icon, title/description and primary action alignment.
- Refreshed Locations and Settings Center page layouts and interaction styling.
- Refreshed Developer pages: API & Providers, Module Management, Feature Flags and Menu Registry; action/save controls received updated interaction styling.
- Renamed the staff messaging navigation item to **Inbox** and placed it immediately below Dashboard. The route remains `/backend/messaging`.
- Inbox UI was reworked for customer website support and private team conversations, including conversation list, chat area and customer/session details.
- Website Management page headers were standardized to the Orders Management header pattern; Banner Management cards/content received a separate visual update.
- The SEO page is being upgraded to a live metadata audit and crawl-resource workspace. This 23 December source update adds the SEO overview API, live audit metrics/table, duplicate-menu cleanup and a focused regression test. Its integration tests/build remain to be run in the user's environment.
- Dashboard now has a permission-aware Business Overview layout with selectable reporting periods, database-backed gross-sales/order KPIs, previous-period comparisons, fulfillment and returning-customer indicators, lifetime business history, sales-channel mix, costed fulfilled-line gross-profit context, posted-ledger cash/receivables/payables, procurement commitments/invoice aging, shipment health and sales return/refund status. Section visibility and quick actions follow ERP module permissions; location-scoped datasets reuse the existing location access service. Traffic/conversion/ROAS remain explicitly unavailable until their measurement sources are connected.


These are UI and source changes; visual browser acceptance must still be performed at desktop and mobile breakpoints.

## 4. Current Go-Live programme

The current phase numbering is G0–G7. Older documents that label settlement as G3 are obsolete: **G3 is courier operations; G4 is finance/settlement.**

| Phase | Scope | Current evidence/status | Remaining acceptance |
|---|---|---|---|
| G0 | Snapshot, baseline, release safety | Baseline and repository history exist | Re-run current full suite/build after latest changes; confirm rollback plan |
| G1 | Storefront, checkout, stock lifecycle, tracking | Storefront, cart/checkout and tracking foundations exist | Reservation/expiry/concurrency and complete desktop/mobile UAT |
| G2 | SSLCommerz, advance/balance, refunds | Hosted checkout, validation, attempts, advance/balance and refund controls exist | Run tests, merchant sandbox UAT, callback/IPN and settlement checks |
| G3 | Steadfast courier, tracking, exceptions, COD | Provider, booking, tracking/webhook and COD workflow foundations exist | Live merchant certification, RTO/exception and COD settlement UAT |
| G4 | Finance, gateway/courier settlement, reconciliation | Ledger, statements, fiscal close and reconciliation workflows exist | Full PostgreSQL regression, real statements and accountant sign-off |
| G5 | Customer identity and CRM/order sync | Customer/CRM foundations and concurrency work exist | Guest/account identity, OTP and duplicate/concurrent customer acceptance |
| G6 | GA4, GTM, Meta and attribution | Integration/analytics foundations exist | Governed event map, consent, deduplication, server retry and provider validation |
| G7 | Security, monitoring, backup/restore, performance and release | Operational controls and security hardening exist | Security review, alerts, restore drill, load tests, rollback rehearsal and signed UAT |

No percentage-complete claim is made. Source presence is not a production certification.

## 5. Immediate verification checklist for the 23 December SEO/menu update

Run from the user's Windows project directory after backing up the database:

```powershell
cd C:\Projects\madina-scale

php -l app\Http\Controllers\SeoManagementController.php
php -l database\seeders\MenuRegistrySeeder.php
php -l database\seeders\WebsiteManagementMenuSeeder.php
php -l database\migrations\2026_12_23_000002_remove_duplicate_seo_menu_item.php
php -l routes\api\backend.php

php artisan migrate
php artisan db:seed --class=MenuRegistrySeeder
php artisan db:seed --class=WebsiteManagementMenuSeeder

php -d memory_limit=1G .\vendor\bin\pest tests/Feature/SeoManagementDashboardTest.php
php -d memory_limit=1G .\vendor\bin\pest tests/Feature/PublicCmsSeoIntegrationTest.php
vendor\bin\pint --test
php artisan route:list --path=api/v1/backend/seo
```

Then open `/backend/seo` and verify:

1. Exactly one SEO Management item appears under Website Management.
2. SEO overview stats match CMS page records.
3. Search and status filter update the audit list.
4. Refresh works and displays a clear error if the API is unavailable.
5. Sitemap and robots links open the live Laravel resources.
6. Manage links open Content Pages; metadata is edited through the existing CMS editor.
7. No Search Console impressions/clicks/rankings are invented or shown as live data.

After backend checks, run the root ERP/Vite production build using the root scripts and supported local dependencies. For Storefront changes, separately run `npm run typecheck` and `npm run build` from `storefront/`.

**Validation status for this archive:** this review workspace deliberately omitted `vendor/` and `node_modules/`; the changed PHP files can be syntax-checked here, but Pest, database migration/seeder behavior, Inertia browser UI and production frontend build have not been run against the user's local environment. Do not report these as passed until actual output is available.

## 5A. Dashboard update — 23 December 2026

Changed source:
- `app/Services/DashboardService.php`
- `resources/js/pages/Dashboard.vue`
- `resources/js/components/dashboard/KpiCard.vue`
- `resources/js/config/dashboard.ts`
- `tests/Feature/DashboardTest.php`

The dashboard update is additive and does not introduce a new table or migration. It uses existing order, item-cost, inventory, customer, ledger, procurement, shipment and calendar data. Permission checks are applied server-side before returning module-specific data, with corresponding UI sections and quick actions hidden for roles without the relevant view/create permissions.

Validation performed in the review workspace:
- PHP syntax checks passed for `DashboardService.php` and `DashboardTest.php`.
- `vue-tsc --noEmit` reported no diagnostics in `Dashboard.vue`, `KpiCard.vue` or `dashboard.ts`; it still reports 12 diagnostics in the existing Reports page.
- `git diff --check` passed.
- Pest could not start in this Linux review container because PHP extensions `dom`, `mbstring` and `xml` are unavailable.
- Vite production build could not run because the archive's installed Rolldown dependencies do not contain the Linux native binding. Rebuild dependencies on the user's supported Windows/Node environment before production build.

Release gates:
1. Run the focused Dashboard feature tests and full backend suite on the local Windows/PostgreSQL environment.
2. Run Pint and the root ERP frontend typecheck/build with supported local dependencies.
3. Verify restricted roles and Sales, Inventory, Finance, Procurement and Marketing roles, including users assigned to multiple locations.
4. Reconcile finance balances, costed fulfilled-line metrics and supplier outstanding balances against their source module pages before production use.

## 6. General next work order

1. Verify the SEO/menu patch and run the focused/full backend regression suite.
2. Continue G1/G2 checkout and payment acceptance, including stock reservation/expiry, idempotency, payment callbacks, refunds and delivery reversal.
3. Certify Steadfast booking/tracking/COD settlement and reconcile actual provider statements.
4. Complete finance/accounting PostgreSQL regression and accountant UAT.
5. Complete customer identity, CRM conversion and guest/account continuity tests.
6. Finish governed analytics/attribution and production security/operations checks.
7. Complete Storefront localization, CMS sanitization, secure tracking and browser/device acceptance.

## 7. Release and repository hygiene rules

- Never run `migrate:fresh`, `db:wipe` or destructive reset commands on the working database.
- Never include `.env`, provider credentials, customer data, local databases, `vendor/`, `node_modules/`, `.git/` or generated build output in patch archives.
- Do not blindly retry ambiguous SSLCommerz refunds.
- Do not enable live payment/courier provider credentials before controlled UAT.
- Preserve historical orders, payments, refunds, inventory movements, journals and activity logs.
- Keep docs concise: maintain only these three current reference files under `docs/`. Update them in place; do not create another dated patch/audit note for routine work.
- Keep the root `README.md` as the broader architecture/engineering blueprint. It is not a substitute for the three concise current-state references.
