# Live Messaging Upgrade

## Included

- Storefront support panel sized to 600 × 740 px on desktop, constrained to the viewport on smaller screens.
- Guest display name and phone are retained on the conversation and used as the sender identity.
- Message delivery and read receipts (`Sent`, `Delivered`, `Seen`) for customer and support messages.
- Customer-side and agent-side typing indicators, backed by short-lived cache presence keys and polling so they also work when realtime broadcasting is unavailable.
- Visitor IP, device, browser, OS, and approximate location fields. Country/city/region are populated only when the hosting edge supplies supported geolocation headers; exact street location is not collected.
- Phone-based matching against existing customer records, with a concise customer profile and order count in the backend conversation panel.
- Team message recipient selection from active ERP users instead of manually entering a user ID.
- Unread customer message counts in the inbox.

## Deployment

Run the Laravel migration after deploying the code:

```bash
php artisan migrate --force
```

For typing indicators across multiple application instances, configure Laravel to use a shared cache store. For approximate location, the hosting proxy must provide Cloudflare (`CF-IPCountry`) or Vercel (`x-vercel-ip-*`) geolocation headers. If those headers are absent, IP address remains visible but city/region/country may be unavailable.

## Validation performed

- PHP syntax checks passed for the modified controller, routes, event, model, and migration.
- Vue SFC parsing, script compilation, and template compilation passed for the modified backend and storefront components.
- Full Laravel and Nuxt build/type checks could not be completed in this workspace because the archive did not include the Laravel `vendor` directory and the bundled storefront dependencies are missing the platform-specific Rolldown native binding.
