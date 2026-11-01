# Development Seeder Credentials

`Database\Seeders\DevTestAccountSeeder` creates local development accounts and
sample fitness data. It must never be used outside a developer workstation.

## Safety Controls

- The seeder returns without writing anything unless `APP_ENV=local`.
- Account creation requires all three local-only variables:
  - `DEV_ADMIN_PASSWORD`
  - `DEV_COACH_PASSWORD`
  - `DEV_TRAINEE_PASSWORD`
- The seeder does not print account emails or passwords.
- Existing accounts are never updated by the seeder. If an account already has
  one of the seeded email addresses, its password, name, status, and roles are
  left unchanged.
- `DatabaseSeeder` does not invoke this seeder. Run it explicitly for local
  development only:
  `php artisan db:seed --class=DevTestAccountSeeder`

## Rotating Previously Shared Development Credentials

If development credentials may have been shared, copied into chat, or committed
outside `.env`, rotate them before using the environment again:

1. Set new strong values for `DEV_ADMIN_PASSWORD`, `DEV_COACH_PASSWORD`, and
   `DEV_TRAINEE_PASSWORD` in the local backend `.env` file. Do not commit that
   file.
2. Rotate the three account passwords through a trusted local admin workflow or
   a reviewed one-off Laravel command. Do not print the new passwords.
3. Revoke the affected users' Sanctum tokens so existing API sessions cannot
   continue:
   `$user->tokens()->delete();`
4. Invalidate their web sessions. If database sessions are used, remove the
   matching session records through a reviewed local maintenance command rather
   than a broad table wipe.
5. Review `audit_logs` and login records for unexpected access before resuming
   local testing.
6. If the same credentials were used in any shared, staging, or production
   environment, treat them as compromised and rotate them there through the
   normal administrative process. Never run this seeder against those
   environments.
7. Verify the local database still has at least one active, verified Super Admin
   account before removing or disabling development accounts.

## Verification

Run the focused tests:

```text
php artisan test --filter=DevTestAccountSeederTest
```

The tests verify the environment guard, missing-password guard, local account
creation, password hashing, role assignment, and preservation of existing
accounts.
