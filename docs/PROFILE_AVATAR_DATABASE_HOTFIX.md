# Profile avatar database hotfix

## Cause
The profile update controller saves the `avatar` attribute, but the connected
PostgreSQL `users` table does not currently contain an `avatar` column.

## Fix
This patch adds a guarded Laravel migration. It creates `users.avatar` as a
`VARCHAR(32)` with the default value `avatar-01` only when the column is absent.
Existing user records are preserved. The guard also handles databases where an
earlier avatar migration was recorded but the column is still missing.

## Apply
From the Laravel project root:

```powershell
php artisan migrate
php artisan optimize:clear
```

Then reload `/backend/profile` and save the profile again.

## Verify
Optional PostgreSQL verification:

```sql
SELECT column_name, data_type, column_default
FROM information_schema.columns
WHERE table_schema = 'public'
  AND table_name = 'users'
  AND column_name = 'avatar';
```

Expected: one row for `avatar`, type `character varying`, default
`'avatar-01'::character varying`.

No application secrets, database files, `vendor/`, or `node_modules/` are
included. This patch changes only the database schema through a migration.
