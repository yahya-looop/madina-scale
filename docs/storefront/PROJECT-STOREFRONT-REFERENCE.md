# MADINA Scale — Storefront Reference

**Updated:** 23 December 2026  
**Application:** Nuxt 4 customer-facing website in `storefront/`  
**System of record:** Laravel backend at repository root  
**Purpose:** Single current reference for Storefront architecture, routes, business rules, UI direction and launch gaps.

## 1. Architecture and ownership

The public Storefront is an independently built Nuxt application inside the monorepo. Laravel remains the authoritative backend and staff ERP.

| Responsibility | Owner |
|---|---|
| Public pages, responsive UX and SSR | Nuxt Storefront |
| Product/catalogue/variant truth | Laravel |
| Price, discount, coupon and payable totals | Laravel |
| Inventory availability and reservations | Laravel |
| Customer identity and account authorization | Laravel |
| Cart/checkout/order creation | Laravel APIs |
| Delivery quote and delivery tariff | Laravel |
| Payment initiation, validation and refunds | Laravel |
| CMS publication and page metadata | Laravel |
| Public sitemap and robots.txt | Laravel |

Do not add authoritative pricing, stock, shipping or payment calculations to Nuxt. Do not remove the Laravel Inertia ERP, backend routes, middleware, Blade shell or staff authentication while changing the Storefront.

## 2. Current public route inventory

Current Nuxt page source includes:

- `/` — data-driven homepage
- `/products` — catalogue
- `/products/:slug` — product detail
- `/flash-sales` — flash sale listing
- `/cart` and `/checkout`
- `/order-success`
- `/login`, `/register`, `/account`
- `/track-order`
- Contact and warranty/service content
- CMS pages via `/pages/:slug` and `/:slug`
- Corporate RFQ and supporting content routes

Before adding a route, inspect existing Nuxt pages, layouts, composables and API helpers to avoid a second implementation of an existing customer journey.

## 3. Laravel API integration

- Public customer APIs use `/api/v1/storefront/*`.
- Staff APIs use `/api/v1/backend/*` and are not public Storefront contracts.
- Laravel session cookies and CSRF behavior are intentional for the guest/session cart and checkout.
- Keep same-origin proxy configuration and session continuity intact.
- Public APIs must return only customer-safe fields. Public tracking requires the order/tracking reference plus matching customer phone; do not expose staff-only notes, internal addresses or unrestricted customer records.
- Provider browser redirects alone do not prove payment success. Laravel verifies provider status and controls the order/payment lifecycle.

## 4. Commerce rules that must not drift

### Country, currency and payment

- Initial checkout market: Bangladesh / BDT.
- New checkout methods: **SSLCommerz** and **Cash on Delivery (COD)**.
- bKash and Nagad are hosted channels inside SSLCommerz where enabled; they are not separate MADINA checkout methods.
- New standalone Bank Transfer checkout is retired. Historical bank-transfer records remain for controlled legacy administration.
- Do not enable international checkout until country, currency, carrier, tax, customs and settlement rules are approved.

### Delivery

- Default delivery tariff: Dhaka City ৳70; outside Dhaka ৳135.
- Delivery rates are backend-configurable and must be quoted from Laravel.
- Eligible SSLCommerz advance/prepayment can qualify for free delivery.
- If payment fails or is cancelled, the regular delivery charge must be restored safely.
- Product weight and courier/serviceability rules are backend-owned; do not infer delivery promises in the browser.

### Cart, price and inventory

- Laravel recalculates totals and revalidates current product status, variant, price, promotion and stock before order creation.
- Do not trust client-supplied unit prices, discount values, shipping fees, tax or grand totals.
- Guest/session cart behavior must survive navigation and preserve CSRF/session protections.
- Display customer-safe availability rather than exposing internal stock quantities without an approved business rule.
- Checkout concurrency and stock reservation/expiry behavior must be proven with tests before claiming all oversell scenarios are prevented.

## 5. Current source-backed capabilities

The supplied source contains:

- Shared responsive Storefront layout, header, category navigation/mega-menu, search, cart count and footer.
- Data-driven homepage using published CMS banners, categories, flash sales and catalogue products.
- Catalogue and product detail data from Laravel.
- Session-backed cart and Laravel checkout/order flow.
- Product variants, image and pricing data from backend responses.
- Checkout with delivery and payment options based on backend contracts.
- Customer login, registration/OTP and account API foundations.
- Customer-safe order tracking foundation using order/tracking reference and matching phone.
- CMS-driven pages and Laravel-served sitemap/robots resources.
- Storefront banner/content and supporting page workflows in the Laravel Website Management area.

Source presence does not automatically mean all user journeys have passed end-to-end browser UAT.

## 6. Design system and UX rules

The approved direction is clean, premium, modest, white-first and product-led.

- Use the official MADINA logo and artwork without distortion.
- Retain approved green brand tokens and the 4 px spacing rhythm.
- Typography direction: Inter for Latin and Hind Siliguri for Bangla; confirm licensing and real glyph shaping before self-hosting.
- Desktop catalogue: 4–5 columns; tablet: 2–3 columns; mobile: 2 columns.
- Keep forms and checkout single-column on narrow screens.
- Maintain readable labels, visible focus states, keyboard support and status meaning beyond color alone.
- Use real approved product imagery; avoid borrowing unrelated product images or fabricating product claims.
- Keep image dimensions stable and provide explicit empty, loading and error states.
- Do not fabricate customer ratings, reviews, popularity, countdowns, warranty promises or delivery guarantees.
- Use shared components/composables for header, navigation, product cards, cart, content rendering and API requests rather than page-specific duplicate systems.

## 7. Current gaps and release gates

These items remain to be validated or completed before public launch:

1. **Checkout inventory lifecycle:** the Storefront order path revalidates stock, but the reservation/expiry/concurrency policy must be verified end-to-end at the correct order-confirmation boundary. Do not claim complete oversell protection without passing concurrency tests.
2. Complete desktop and mobile guest/signed-in checkout UAT: changed price, exhausted stock, coupon expiry, duplicate submit, payment retry, payment cancellation and free-delivery reversal.
3. Confirm account/order history, guest-to-customer identity continuity and OTP flows.
4. Certify delivery-area classification, delivery quotes, product-weight rates and courier handoff against real business rules.
5. Verify secure public tracking and only return customer-safe information.
6. Complete English/Bangla localization and locale-aware date/currency formatting.
7. Sanitize CMS HTML using an allow-list before treating editor content as untrusted or enabling broad editor access.
8. Confirm canonical URL, meta tags, Open Graph and structured data behavior across Nuxt SSR and Laravel CMS records.
9. Newsletter, wishlist, reviews/ratings and advanced brand/category filters require approved backend contracts before public UI promises.
10. Browser QA at 1440, 1024, 768, 390 and 360 px; verify no horizontal overflow, broken images, session loss, CSRF errors or console failures.
11. Verify Reverb/Echo behavior only where real-time UX is enabled; polling must not be described as guaranteed realtime.

## 8. Local development and build

Laravel API:

```powershell
cd C:\Projects\madina-scale
php artisan serve --host=127.0.0.1 --port=8001
```

Nuxt Storefront:

```powershell
cd C:\Projects\madina-scale\storefront
npm run dev
```

Before release, use a supported Node runtime from the declared engine range (`^22.22.3 || ^24.15.0 || >=26.0.0`):

```powershell
npm run typecheck
npm run build
```

Do not use `npm audit fix --force`; prior dependency evidence showed that it could downgrade Nuxt. Reassess advisories with compatible upstream dependency updates.

## 9. Source of truth and change rules

1. Current Nuxt source and Laravel API behavior are authoritative.
2. This file is the compact Storefront implementation/status reference.
3. `PROJECT-BACKEND-ERP-REFERENCE.md` governs Laravel, staff ERP, data, API and integration invariants.
4. `PROJECT-CHANGELOG-AND-STATUS.md` records what has changed and what remains unverified.
5. Do not restore old patch/audit files as competing current guides. If a new design decision or API contract changes, update these three references rather than creating another dated patch note.
