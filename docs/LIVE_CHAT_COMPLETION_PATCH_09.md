# Live Chat completion patch 09

## Included changes

- Staff replies now execute lifecycle validation, assignment claim, assignment audit insertion, and message persistence inside one database transaction while holding a row lock on the conversation.
- A staff retry with an already accepted `request_id` is resolved before closed-state and assignment checks. Exact retries return the original message; reuse with a different conversation, sender, or body remains a conflict.
- Added five feature tests covering unassigned-agent claim/audit, closed-thread retry behavior, idempotency payload mismatch, privileged audit-read receipt isolation, and assignment conflict.

## Apply

Extract this ZIP into the Laravel project root and overwrite the included files.

## Verify locally

```powershell
php artisan test --filter=LiveChatReliabilityTest
php artisan test
```

The patch was PHP syntax-checked. The tests were not executed in the authoring environment because the available PHP runtime has no PDO database driver; run the commands above in the project's configured PostgreSQL development/test environment.

## Scope

This patch does not change Nuxt UI, migrations, environment files, credentials, database dumps, `vendor/`, or `node_modules/`.
