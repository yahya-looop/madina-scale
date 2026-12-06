# Messaging UX Upgrade Patch

## Included files
- `resources/js/pages/Messaging/Index.vue`
- `resources/js/components/layout/ChatDock.vue`

## What changed
- Added local status filters to the Messaging Center inbox: All status, Open, Unread, Unassigned, and Closed.
- Preserved the existing All / Website / Internal conversation type filters and existing API contracts.
- Added clearer empty and loading states, a filter reset action, and an inbox refresh action.
- Refined the full-page messaging workspace visual hierarchy, spacing, focus states, responsive behavior, and scroll treatment without removing the existing customer intelligence, assignment, audit review, close/reopen, typing, read receipt, or internal messaging features.
- Redesigned the floating Message Dock with a wider workspace, improved search and type filters, conversation metadata, clearer selected/unread states, loading/empty states, and more accessible controls.
- Kept the existing API endpoints, CSRF handling, request-id idempotency, message authorization, and polling behavior. No backend behavior or database schema was changed.

## Validation
- Both changed Vue single-file components passed `@vue/compiler-sfc` parsing, script compilation, and template compilation.
- A full Vite production build could not be completed in the Linux validation container because the uploaded `node_modules` contains Windows-native Rolldown binaries (`@rolldown/binding-win32-x64-msvc`) and lacks the Linux native binding. This is an environment/dependency-platform limitation, not a Vue compilation error.
- No Laravel tests were run because this patch changes only Vue UI files.

## Apply
Extract this ZIP into `C:\Projects\madina-scale` and overwrite the two matching files. Then run:

```powershell
cd C:\Projects\madina-scale
php artisan optimize:clear
npm run build
```

If the build succeeds, test `/backend/messaging` and the top-bar Message popup in the browser. Verify search, type/status filters, open a conversation, send a reply, assign/close/reopen a website conversation, and open the full Message Center from the popup.
