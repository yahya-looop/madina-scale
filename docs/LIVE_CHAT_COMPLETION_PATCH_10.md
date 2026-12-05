# Live Chat completion patch 10

## Fixes

- Corrected the Live Chat feature-test authorization setup. The application routes `system.*` abilities through `AuthorizationService`, which checks registered database permissions and role assignments. Test-only `Gate::define()` callbacks do not override that central authorization contract, so they caused the staff endpoints to return 403.
- The test suite now creates a real Messaging module, registers the required permission records, assigns them to a test role, and attaches that role to staff/auditor users.
- Preserved the Patch 08 API throttles for public message-read and status-polling endpoints.
- Includes the Patch 09 transactional staff-send/idempotency controller and its seven Live Chat feature tests.

## Apply

Extract the ZIP into the Laravel project root and overwrite the included files.

## Verify on the configured development environment

```powershell
php artisan optimize:clear
php artisan test --filter=LiveChatReliabilityTest
php artisan test
```

Then build the Nuxt storefront:

```powershell
cd storefront
npm run build
```

No migration is added. The tests and controller were PHP syntax-checked. The test suite could not be executed in the patch-authoring container because its PHP runtime lacks the DOM extension required by PHPUnit; run the verification commands above in the project's configured Windows/PHP environment.

## Included files

- `app/Http/Controllers/MessagingController.php`
- `routes/api.php`
- `tests/Feature/LiveChatReliabilityTest.php`
- `docs/LIVE_CHAT_COMPLETION_PATCH_10.md`

No `.env`, credentials, database dumps, `vendor/`, or `node_modules/` are included.
