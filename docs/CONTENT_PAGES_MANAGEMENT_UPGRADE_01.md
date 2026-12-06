# Content Pages Management Upgrade 01

## Replaced
- `resources/js/pages/Content/Pages.vue`

## Improvements
- Server-side pagination (15/25/50/100 rows), visible range and page navigation.
- Sortable title, status and last-updated columns.
- Row selection and bulk publish, move-to-drafts, and delete operations.
- Duplicate page action using the existing authenticated show/create API endpoints.
- Publish/unpublish action using existing update endpoint and preserving the page fields.
- Copy public URL action.
- Correct local storefront preview origin: backend `:8001` links to storefront `:8000`; production uses same-origin unless `VITE_STOREFRONT_URL` is configured.
- Clearer responsive table, action hierarchy, status indicators and success/error feedback.
- Existing editor, SEO fields, reusable sections, revision history and restore flow retained.
- Existing published-page delete protection retained.

## Notes
No migrations, API routes, controller changes, credentials, `.env`, database files, `vendor/` or `node_modules/` are included.
Configure `VITE_STOREFRONT_URL` only when production storefront and backend use different origins.
