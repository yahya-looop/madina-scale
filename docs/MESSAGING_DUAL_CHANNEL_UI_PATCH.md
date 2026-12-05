# MADINA Scale — Messaging dual-channel reliability and UI patch

## Scope
This patch updates the ERP messaging surfaces only:
- `resources/js/components/layout/ChatDock.vue`
- `resources/js/pages/Messaging/Index.vue`

## What changed
1. Staff send failures now display the Laravel JSON validation/authorization/lifecycle message and HTTP status context instead of always showing a generic "Message could not be sent."
2. The quick ChatDock now displays the website conversation owner and status, offers "Assign to me" for unassigned conversations, and provides close/reopen controls.
3. Closed website conversations cannot be replied to from the quick dock; the UI explains that the thread must be reopened first.
4. The full Messaging Center disables the composer when a website conversation is closed or assigned to a different agent, and explains who owns it.
5. Staff retry idempotency now preserves the exact original message body with its request UUID. Editing a draft after a failed request no longer reuses the old UUID with a different body.
6. Switching conversations resets the pending retry identity, preventing one thread's request key from being reused in another thread.
7. Existing customer-to-staff and staff-to-customer API routes, private message broadcast notifications, polling fallback, read receipts, encryption, and assignment checks are retained.

## Important behavior
The backend intentionally rejects replies from a staff member other than the assigned agent (HTTP 409), and rejects messages to closed conversations (HTTP 409). This patch does not bypass those protections. Instead it exposes the real server response and makes assignment/status visible. Unassigned website conversations can be claimed from the quick dock.

## Apply
Extract this ZIP into the project root (`C:\Projects\madina-scale`) and replace the two files at the paths above.

Then run:
```powershell
cd C:\Projects\madina-scale
php artisan optimize:clear
php artisan test --filter=LiveChatReliabilityTest
cd C:\Projects\madina-scale\storefront
npm run build
```

## Manual verification
1. Start a new website conversation and send a customer message.
2. Confirm it appears in ERP ChatDock and Messaging Center.
3. If unassigned, use "Assign to me" and reply from ERP.
4. Confirm the reply appears on the storefront without reloading (Reverb) or via polling fallback.
5. Confirm the customer can reply again and the ERP receives it.
6. Confirm a closed thread is blocked with a clear message and can be reopened.
7. Confirm a thread assigned to another agent explains the owner and does not silently bypass assignment protection.
8. Simulate a failed request, edit the draft, retry, and verify the original request UUID is not reused for a different body.

## Validation status
Source changes reviewed. No PHP controller, routes, database, environment, vendor, or node_modules files were changed. A full Nuxt build and browser end-to-end run have not been executed in this patch environment; run the commands above locally.
