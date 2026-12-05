# MADINA Scale — Profile & Avatar Upgrade

## Included
- Ten bundled, locally served SVG avatar illustrations (`public/avatars/avatar-01.svg` … `avatar-10.svg`).
- Persistent user avatar selection through a new `users.avatar` column.
- Profile page reorganized into Personal Profile and Security tabs. Password management is only inside the Profile page.
- Profile menu no longer exposes a separate Account Security item.
- Selected avatar appears in the ERP topbar and profile dropdown using the shared authenticated user payload.
- Password updates require the current password, a minimum of 12 characters, confirmation, and a password different from the current password.

## Apply
1. Extract this ZIP into the Laravel project root and replace matching files.
2. Run:
   ```powershell
   cd C:\Projects\madina-scale
   php artisan migrate
   php artisan optimize:clear
   ```
3. Rebuild frontend assets:
   ```powershell
   npm run build
   ```
4. Open `/backend/profile`, choose an avatar, save profile changes, and refresh the page. Verify that the avatar remains selected and appears in the topbar.
5. Open the Security tab inside Profile and test password change with the current password.

## Notes
- Avatar values are restricted server-side to the ten bundled avatar IDs; arbitrary image paths cannot be stored through this endpoint.
- The avatar files are local SVG assets; no third-party image service or external network request is used.
- Existing role and location assignments remain read-only and are not changed by this patch.
- No `.env`, secrets, database files, `vendor/`, or `node_modules/` are included.
- PHP syntax was checked for the modified controller, user model, and migration. Full Laravel tests and Vite production build must be run in the project's local environment.
