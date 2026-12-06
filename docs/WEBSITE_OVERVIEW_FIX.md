# Website Management overview fix

## Root cause
The latest source contained `CmsSiteSettingsController::overview()`, `show()`, and `update()`, and the Website Overview/Settings Vue screens called `/api/v1/backend/cms/site-settings/...`. However, none of those site-settings routes were registered in `routes/api/backend.php`. The request therefore could not reach the existing controller.

## Changes
- Registered authenticated `GET /cms/site-settings/overview` with `system.content.view`.
- Registered authenticated `GET /cms/site-settings` with `system.content.view`.
- Registered authenticated `PUT /cms/site-settings` with `system.content.update`.
- Improved the Website Overview error handling for permission, missing-endpoint, unexpected-payload, and transient failures; added an accessible retry action.

Because `routes/api/backend.php` is loaded both at the legacy API prefix and inside `/v1/backend`, the new endpoints are available at `/api/v1/backend/cms/site-settings/overview` as expected by the Vue page.

## Apply
Extract the included files into the project root and overwrite when prompted. Then run:

```powershell
cd C:\Projects\madina-scale
php artisan optimize:clear
php artisan route:list --path=api/v1/backend/cms/site-settings
```

Expected routes include GET `api/v1/backend/cms/site-settings/overview`, GET `api/v1/backend/cms/site-settings`, and PUT `api/v1/backend/cms/site-settings`. Then reload `/backend/website`.

No migration or database change is required. No `.env`, credentials, database dumps, `vendor/`, or `node_modules/` are included. PHP syntax validation passed for `routes/api/backend.php`; a full Laravel test run and browser verification have not been performed in this environment.
