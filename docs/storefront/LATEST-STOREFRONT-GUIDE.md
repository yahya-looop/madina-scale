# MADINA Scale — Current Storefront Guide

**Updated:** 12 December 2026  
**Authority:** Current Nuxt source + current Laravel storefront API + approved MADINA design rules.  
**Purpose:** Compact working guide for future Storefront development. This document supersedes older storefront readiness notes where their implementation status is stale; the full visual specification remains in `MADINA-Storefront-Design-System-Source-of-Truth-v1.1.0.md`.

## 1. Architecture and ownership

- Public customer website: Nuxt 4 application in `storefront/` (SSR/SEO and customer UX).
- System of record: Laravel application at repository root.
- Public API contract: `/api/v1/storefront`; Laravel owns prices, products, variants, inventory availability, promotions, delivery quotes, orders, customer identity, payment state, CMS publication and tracking authorization.
- Staff ERP remains Laravel + Inertia/Vue under `resources/`. Do not remove Inertia, staff routes, ERP pages, middleware, Blade shell or staff authentication during Storefront work.
- Nuxt must not independently calculate authoritative price, discount, shipping, stock, tax or payable totals.

## 2. Current customer-facing routes

Current Nuxt page source includes:

- Home: `/`
- Catalogue: `/products`, `/products/:slug`, `/flash-sales`
- Cart and checkout: `/cart`, `/checkout`, `/order-success`
- Customer identity: `/login`, `/register`, `/account`
- Tracking: `/track-order`
- Contact and warranty pages, plus CMS-driven `/pages/:slug` and `/:slug` routes
- Corporate RFQ and other supporting content pages

Use the existing page/composable/API patterns before adding another implementation. Keep session cart and Laravel CSRF/session behavior intact.

## 3. Confirmed commerce rules

- New Storefront checkout methods: **SSLCommerz** and **Cash on Delivery (COD)** only.
- bKash and Nagad are payment channels within the SSLCommerz hosted checkout when enabled by the merchant; they are not separate MADINA checkout methods.
- New standalone Bank Transfer checkout is retired. Historical bank-transfer records remain available for controlled legacy review.
- Checkout is Bangladesh / BDT only. Do not enable international checkout until country, currency, carrier, tax, customs and settlement rules are approved.
- Default delivery tariff: Dhaka City ৳70; outside Dhaka ৳135. Backend-managed delivery rules are authoritative and configurable.
- Free delivery applies to eligible SSLCommerz advance/prepayment. Failed or cancelled payment must restore the regular delivery charge.
- Cart/checkout must revalidate current product status, price, promotion and inventory availability on the server.
- Product availability is safe to display; do not expose internal stock quantities unless a specific approved business rule requires it.

## 4. Current source-backed capabilities

- Data-driven homepage uses published CMS banners, categories, flash sales and catalogue products.
- Catalogue and product detail pages use Laravel data; product search includes variant identifiers and stock availability safeguards.
- Session-backed cart supports guest browsing and server-side validation.
- Checkout persists order/customer/delivery/weight snapshots and uses the Laravel order flow.
- Secure order tracking requires the order/tracking reference together with the matching customer phone; the page polls while open (polling is not a WebSocket guarantee).
- Login, registration, OTP and account API foundations exist.
- CMS pages, sitemap and robots endpoints are served from Laravel.
- Product images, prices, sale prices, variants and publication state must come from approved backend data, not mockup literals.

## 5. Important gaps / release gates

1. **Checkout stock lifecycle:** current Storefront order path revalidates stock but defers reservation to the internal confirmation workflow. Do not claim that storefront checkout alone prevents all oversell races until reservation/expiry/concurrency policy is implemented and tested end-to-end.
2. Complete desktop/mobile guest and signed-in checkout UAT, including changed price, exhausted stock, coupon expiry, duplicate submit and payment retry.
3. Confirm customer account/order history and guest-to-customer identity continuity.
4. Verify delivery quote, Dhaka area classification, free-delivery reversal and courier handoff using real business rules.
5. Add/verify bilingual English/Bangla localization, locale-aware currency/date formatting and licensed self-hosted fonts.
6. Do not fabricate customer ratings, reviews, product popularity, countdowns, warranty promises or delivery guarantees.
7. Newsletter, wishlist, review/rating and brand-filter features need approved backend contracts before public UI claims.
8. Sanitize CMS HTML with an allow-list before treating editor content as untrusted/publicly editable.
9. Complete browser tests at 1440, 1024, 768, 390 and 360 px; verify no overflow, broken images, CSRF/session loss or console errors.

## 6. Design and UX rules

The approved Storefront direction is clean, premium, modest, white-first and product-led.

- Use official MADINA logo artwork without distortion.
- Primary green tokens and typography are defined in the full design-system document; retain the 4 px spacing rhythm and responsive shared container.
- Inter for Latin and Hind Siliguri for Bangla are the recommended font families; verify real glyph shaping and licensing before self-hosting.
- Desktop product grid: 4–5 columns; tablet: 2–3; mobile: 2 columns. Forms and checkout remain single-column on narrow screens.
- Keep essential text readable, labels explicit, focus states visible and status meaning available beyond color alone.
- Use real product imagery and neutral dimension-stable placeholders where approved media is missing.
- Follow the full design-system source for component, interaction, accessibility, typography, icon and page-pattern details.

## 7. Storefront local workflow

```powershell
cd C:\Projects\madina-scale\storefront
npm run dev -- --host 0.0.0.0 --port 8000
```

Laravel API must also be running at the configured local API origin (project workflow: `http://localhost:8001`).

Before a release, on the supported Windows Node runtime:

```powershell
cd C:\Projects\madina-scale\storefront
npm run typecheck
npm run build
```

Do not use `npm audit fix --force`; earlier audit evidence showed it could downgrade Nuxt. Reassess advisories with compatible upstream updates.

## 8. Reference hierarchy

1. This current guide for Storefront implementation status and business rules.
2. `MADINA-Storefront-Design-System-Source-of-Truth-v1.1.0.md` for the full approved visual/UX specification.
3. Current Laravel API and persisted business data.
4. `HOMEPAGE-IMPLEMENTATION-AUDIT.md` and `DEVELOPMENT-READINESS.md` for historical implementation context only; their old gap lists may predate current pages and endpoints.
