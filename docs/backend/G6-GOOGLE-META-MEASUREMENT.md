# G-6 — Google, Meta and Marketing Measurement

## Architecture

- Storefront events are emitted through one consent-gated `dataLayer` contract. Google Tag Manager is the only browser tag loader.
- GA4 and Google Ads browser tags, plus the Meta Pixel browser tag, are configured inside the GTM container. Do not also hard-code separate `gtag.js` or Meta Pixel loaders on the storefront.
- The Laravel backend is authoritative for order number, final value, currency, payment state and refund amount.
- Verified conversion events are written to `marketing_event_outbox`. Provider delivery is asynchronous, retryable and deduplicated by `(provider, event_id)`.
- GA4 Measurement Protocol and Meta Conversions API are delivered server-side. Meta browser/server copies share the same event ID for Pixel/CAPI deduplication.
- Raw payment credentials and raw contact details are never stored in the marketing outbox. Meta matching identifiers are normalized and SHA-256 hashed immediately before transmission.

## Conversion semantics

- Cash on Delivery: `purchase` is emitted once after a new COD order is created and the final delivery-inclusive total is persisted. It represents an order placed, not collected cash.
- SSLCommerz/prepaid: `purchase` is emitted only after server-side verification confirms the full order total is paid. Checkout submission, pending gateway initiation and partial advance are not purchase conversions.
- Partial online advances are not counted as a purchase until the remaining balance is verified.
- A completed ERP Sales Return is the refund-conversion source of truth and emits one `refund` event with a stable return reference. A later gateway refund settlement does not emit a second marketing refund event.
- Replayed checkout requests, duplicate gateway callbacks and repeated return processing cannot create a second outbox row for the same provider/event ID.
- Cancelled/rejected orders are not eligible for a new purchase event.

## Consent

The storefront consent banner separates:
- Essential: always active for session, security, cart and checkout.
- Analytics: controls GA4 analytics storage and GA4 server-side conversion delivery.
- Advertising: controls ad storage, ad user data, personalization, Google Ads/Meta Pixel tags and Meta CAPI delivery.

Consent defaults to denied. The browser sends Consent Mode v2 updates to the GTM data layer. The session consent snapshot is saved on the order. Withdrawing consent revokes pending/failed provider events for orders created in the same browser session, updates the order consent snapshot and removes provider-specific attribution identifiers from undelivered snapshots; events already delivered cannot be recalled by this application. Customers can reopen Privacy choices from the storefront.

## Attribution

When analytics or advertising consent is granted, the storefront captures:
- First-touch and last-touch UTM source, medium, campaign, content and term.
- `gclid`, `fbclid`, `_fbc`, `_fbp`, GA client ID, landing page and external referrer.

The Laravel session receives the context and the checkout persists a consent snapshot and attribution on the order. If consent is absent, optional attribution identifiers are not persisted for measurement.

## Provider configuration

The preferred configuration path is the ERP backend. Open **Developer → API & Providers** and create or update these provider records. Credential values are encrypted at rest and are never returned to the storefront or in API responses.

| Provider name | Exact slug | Credential keys |
|---|---|---|
| Google Tag Manager | `google-tag-manager` | `container_id` |
| Google Analytics 4 | `google-analytics-4` | `measurement_id`, `api_secret` |
| Google Ads | `google-ads` | `conversion_id`, `purchase_label` |
| Meta Conversions API | `meta-conversions-api` | `pixel_id`, `access_token`, optional `test_event_code`, optional `graph_api_version` |

Use the `analytics` category and enable each provider after saving. Set all measurement providers to the same environment: `sandbox` for staging/test or `production` for live delivery. If the active GA4 and Meta records disagree, the application fails safely into staging mode. Suggested base URLs are `https://www.googletagmanager.com`, `https://www.google-analytics.com`, `https://googleads.googleapis.com`, and `https://graph.facebook.com` respectively. The base URL is descriptive provider metadata; delivery endpoints are controlled by the application.

The storefront calls `/api/v1/storefront/marketing/config` to retrieve public identifiers only. GA4 API secret and Meta access token are read server-side and never returned. Database-managed provider values take precedence over environment fallbacks.

For deployments that prefer environment configuration, the following keys remain supported. They may be left blank when the backend-managed provider records are configured. Never commit real secrets.

```dotenv
# Optional public identifier fallbacks
NUXT_PUBLIC_GTM_ID=
NUXT_PUBLIC_GA4_MEASUREMENT_ID=
NUXT_PUBLIC_GOOGLE_ADS_CONVERSION_ID=
NUXT_PUBLIC_GOOGLE_ADS_PURCHASE_LABEL=
NUXT_PUBLIC_META_PIXEL_ID=

# Optional server-only fallbacks — never prefix with NUXT_PUBLIC_
GA4_MEASUREMENT_ID=
GA4_API_SECRET=
GOOGLE_ADS_CONVERSION_ID=
GOOGLE_ADS_PURCHASE_LABEL=
META_PIXEL_ID=
META_CAPI_ACCESS_TOKEN=
META_TEST_EVENT_CODE=
META_GRAPH_API_VERSION=v25.0

# Must be staging/test outside production; set production only on the live deployment.
MARKETING_MEASUREMENT_ENV=staging
```

The GA4 API secret and Meta access token are server-only. Public IDs are identifiers, not credentials. Changing the Laravel `.env` at runtime from an ordinary web form is not a safe configuration pattern; backend-managed encrypted provider records are used instead.

## GTM container setup

Create these Data Layer Variables first:
- `measurement.ga4_measurement_id`
- `measurement.google_ads_conversion_id`
- `measurement.google_ads_purchase_label`
- `measurement.meta_pixel_id`

The storefront emits these identifiers in `madina_measurement_config`. Create these tags/triggers in the GTM container and require the corresponding consent category:

1. GA4 Configuration tag using `NUXT_PUBLIC_GA4_MEASUREMENT_ID`; require `analytics_storage`.
2. GA4 Event tag for the data layer event names below; map the `ecommerce` object and `event_id`; require `analytics_storage`.
3. Google Ads Conversion Tracking tag for `purchase`; use the conversion ID and purchase label, map `ecommerce.value`, `ecommerce.currency`, and `ecommerce.transaction_id`; require `ad_storage` and `ad_user_data`.
4. Google Ads Enhanced Conversions: map the `user_data.sha256_phone_number` field as the hashed phone identifier; require `ad_user_data`.
5. Meta Pixel base code using the Pixel ID; require `ad_storage`.
6. Meta Pixel Purchase tag on `purchase`; map value/currency and pass `event_id` as the Pixel event ID. This must match the server CAPI event ID; require `ad_storage`.
7. Meta Pixel refund custom event only if the business wants browser-side refund reporting; server-side refund delivery is already available.

Do not add a second GTM container or a second hard-coded provider pixel. GTM Preview should show one event for each browser action.

## Event taxonomy

| Funnel | Data layer event |
|---|---|
| Product discovery | `view_item_list`, `view_item`, `select_item`, `search` |
| Intent | `add_to_cart`, `remove_from_cart` |
| Checkout | `view_cart`, `begin_checkout`, `add_shipping_info`, `add_payment_info` |
| Order | `purchase` |
| Post-purchase | `refund` |

`purchase` includes a stable `event_id`, `transaction_id`, `value`, `currency` and ecommerce item data. The browser purchase event is emitted only when the consent snapshot allows it and the order-success page receives a server-issued event ID.

## Outbox operations

```powershell
# Process due events
php artisan marketing:deliver-events --limit=100

# Requeue events skipped because provider credentials were not configured
php artisan marketing:deliver-events --retry-skipped --limit=100

# Inspect route and schedule
php artisan route:list --path=marketing/measurement-health
php artisan schedule:list
```

The scheduler runs delivery every five minutes. Production must run Laravel's scheduler (`schedule:run` every minute) or a long-running `schedule:work` process. Monitor the Marketing Overview provider-health panel for pending, processing, delivered, failed, skipped and revoked counts.

## Staging and production verification

- In staging, set `MARKETING_MEASUREMENT_ENV=staging`. GA4 uses the validation endpoint and does not populate production reports. Meta requires `META_TEST_EVENT_CODE` and sends only test events.
- In production, set `MARKETING_MEASUREMENT_ENV=production`, use production provider credentials, and remove the Meta test event code.
- Validate GTM Preview, GA4 DebugView, Google Ads diagnostics and Meta Test Events before launch.
- Compare a controlled order sample against ERP sales orders and payment allocations. COD order value is an order conversion, not cash settlement.
- Confirm that an identical purchase has one browser event ID and one matching server event ID; Meta must deduplicate them.
- Confirm consent denial creates no outbox delivery, withdrawal revokes pending events, failed HTTP delivery retries with backoff, and repeated callbacks/returns do not duplicate provider rows.

## Storefront activity and follow-up tasks

Storefront order placement, checkout follow-up consent changes and abandoned-checkout lead creation are recorded in the ERP Activity Logs as system-originated events. When a consented abandoned checkout becomes a CRM lead, its next follow-up is mirrored into the shared Calendar & Planner as a `lead_follow_up` task. Withdrawing that follow-up consent cancels the pending task; converting the lead after a completed order marks the task completed and links the order. These generated tasks are idempotently linked by their source lead.

## Checkout address reference

The storefront checkout location selector loads division-level JSON on demand from the MIT-licensed `HedaetShahriar/bangladesh-locations-dataset` repository, with jsDelivr and raw GitHub fallbacks. Its file slugs use `barisal.json` and `chattagram.json` (not the modern display spellings Barishal/Chattogram); the checkout maps those display names to the dataset filenames. The dataset documents 8 divisions, 64 districts, upazilas/thanas and local areas. It is a community-maintained reference dataset, not a government publication, so operational delivery zones and charges must continue to be validated by the backend's own delivery rules.
