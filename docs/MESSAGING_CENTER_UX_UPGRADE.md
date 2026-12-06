# MADINA Scale — Messaging Center UX Upgrade

## Scope
This patch is based on the latest uploaded `madina-scale.zip` and updates only:
- `resources/js/pages/Messaging/Index.vue`
- `resources/js/components/layout/ChatDock.vue`

## Messaging Center improvements
- Adds live client-side sorting: Most recent, Unread first, and Oldest first.
- Keeps existing search, channel filters (All / Website / Internal), and status filters (All status / Open / Unread / Unassigned / Closed).
- Adds an explicit conversation result count and a loading skeleton for the first inbox load.
- Makes refresh a guarded operation with visible progress and a useful error message; refresh also reloads the active thread when permitted.
- Improves workspace height and independent scroll behavior so the conversation list, message history, and visitor intelligence panel remain usable without forcing the whole page to scroll through a clipped inbox.
- Refines sticky inbox controls, scroll containment, and responsive layout behavior.
- Retains existing customer intelligence, team composer, typing indicators, privileged audit review, assignment, close/reopen, read receipts, request-id idempotency, and existing API contracts.

## Floating Message Dock improvement
- Stops its periodic polling while the popup is closed, and resumes refreshing when it is opened.
- Retains the existing quick-reply, assignment, close/reopen, unread count, search, and conversation navigation behavior.

## Compatibility and safety
- No backend controller, API route, database migration, authorization rule, `.env`, credential, or dependency file is changed.
- No existing Messaging Center feature has been intentionally removed.
- Existing request-id retry behavior is preserved.

## Validation
- Both modified Vue single-file components passed Vue SFC parsing, script compilation, and template compilation using the Vue compiler version bundled with the uploaded project.
- A complete Windows Vite production build and browser end-to-end test have not been run in this environment. Run the build locally before treating the patch as release-ready.

## Apply
Extract the ZIP into `C:\Projects\madina-scale` and overwrite the matching files.

```powershell
cd C:\Projects\madina-scale
php artisan optimize:clear
npm run build
```

Then verify `/backend/messaging`: search, sorting, channel/status filters, opening a thread, sending/retrying a message, assigning an unassigned website conversation, closing/reopening it, audit review, and the floating Message Dock.
