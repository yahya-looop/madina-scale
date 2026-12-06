# Website Management Upgrade — Patch 01

This patch upgrades the existing Website Management workspace without removing its current modules or changing its route/API contracts.

## Included changes

- Website Overview now reports live CMS counts for pages, banners, media and reusable sections.
- Overview now includes recent CMS page updates, with clear publication-state indicators.
- Design System preview adds desktop, tablet and mobile viewport modes.
- Live Preview and Current Design Tokens now live inside one sticky, independently scrollable right-side panel. The token summary remains reachable and is no longer covered by the preview card.
- On narrower layouts, the right panel returns to normal document flow to avoid trapping content on smaller screens.
- The Design System token summary now exposes more of the currently edited typography, layout, shape and color values.

## Compatibility and safety

- Existing Website Management routes and CMS CRUD endpoints are retained.
- Existing saved settings structure and validation rules are retained.
- No database migration is required.
- No environment files, credentials, database dumps, `vendor/`, `node_modules/`, generated build output or Git metadata are included.

## Apply

Extract the ZIP into the project root and allow the three included files to overwrite their matching paths.

Then run:

```powershell
cd C:\Projects\madina-scale
php artisan optimize:clear
php artisan test --filter=CmsContentManagementTest
php artisan test --filter=CmsPageManagementTest
```

For the frontend, run the existing project build:

```powershell
cd C:\Projects\madina-scale
npm run build
```

The frontend build and full Laravel suite have not been run against your local database/environment as part of preparing this patch.
