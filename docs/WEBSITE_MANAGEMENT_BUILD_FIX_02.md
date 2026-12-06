# Website Management Build Fix 02

## Fix
Corrected the `recent_pages` anchor in `resources/js/pages/Content/WebsiteOverview.vue`.
The URL is a static `href` attribute, not a Vue `:href` JavaScript expression.
This resolves the Vue compiler error reported at line 117 (Invalid regular expression flag).

## Scope
- One frontend file only.
- No backend, API, database, migration, environment, or dependency changes.
