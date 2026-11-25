# One More Rep — Free Hosting Rollback Guide

The migration is non-destructive. The old environment, the database and a verified backup all remain available.

## What exists where
| Item | Location |
|---|---|
| **Old staging API** (laptop) | `php -S 127.0.0.1:8081` + Cloudflare quick tunnel, started with `deploy\local-staging\start-local-staging.ps1`. Current URL (restarted 2026-11-25 after a laptop reboot): `https://herein-pubs-bumper-forwarding.trycloudflare.com/api/v1`. The URL changes on every restart |
| **Database** (unchanged, shared) | The existing dedicated Neon staging project (PostgreSQL 18.7, `neondb`, AWS eu-central-1). Its credentials are in the laptop's `backend/.env.staging` and in Render's `DB_URL` (dashboard only) |
| **Verified backup** (taken before migration) | `D:\FitnessApp-backups\hosting-migration-20261123\one_more_rep_staging_neon_20261124-064325.dump`, 496,960 bytes, SHA-256 `a7afab70680d8a621190655e0f50698c2b0d34b5777f25216e769f8b5968a68e`, plus `…audit.json` (row counts for all 67 tables) |
| **New staging API** (Render) | `https://one-more-rep-staging.onrender.com/api/v1` once deployed (the exact host is confirmed after the Blueprint is applied) |
| **App builds** | `releases/android-staging/20261122-arabic-l10n/apk/` (build 8 was built for the previous tunnel URL, which stopped working at the reboot; build 9 will target Render). Older builds are in `apk/superseded-build*/` |

## Rollback A: go back to the laptop staging (Render misbehaves)
Both environments use the same Neon database, so switching needs no data move: anything written through Render is visible on the laptop, and the other way round.
1. Start the laptop staging, if stopped: `powershell -ExecutionPolicy Bypass -File D:\FitnessApp\deploy\local-staging\start-local-staging.ps1`. Note the printed URL.
   - After a reboot, the script may refuse because `backend\storage\logs\staging-pids.json` still exists. Rename that file; don't run `stop-local-staging.ps1`, because it kills the saved process IDs, which may belong to other programs after a reboot.
2. Rebuild the app for that URL (runbook in `docs/qa/deployment-release/flutter-staging-build.md`, step 3) and install it with `adb install -r` (data is kept). If the tunnel URL has not changed since build 8, simply reinstall build 8 from `apk/`.
3. Optional: in Render, **Suspend** the service (dashboard → Settings). Don't delete it if you may return. Jobs queued by Render (queue `render-staging`) wait in the database until Render runs again; the laptop worker (queue `default`) never takes them.

## Rollback of a bad deploy (code)
Open the service, go to **Events**, find the last good deploy and choose **Rollback**, if Render offers it on your plan. Otherwise use Rollback A until the fix is pushed. Migrations never run on boot (`RUN_MIGRATIONS=false`), so a code rollback never changes the database.

## Rollback B: restore data (only if staging data were damaged)
Never restore over the live database. Restore into a **new Neon branch or project**, inspect it, then point the app at it.
1. In Neon, create a branch, or use the 6-hour instant restore on the free plan for very recent damage.
2. Restore the dump into the new branch from your terminal (direct connection string of the new branch; `pg_restore` 18 is installed):
   ```
   & "C:\Program Files\PostgreSQL\18\bin\pg_restore.exe" --no-owner --no-privileges --dbname "<new branch direct connection string>" "D:\FitnessApp-backups\hosting-migration-20261123\one_more_rep_staging_neon_20261124-064325.dump"
   ```
3. Compare row counts with `…audit.json`, then switch `DB_URL` (Render) or `.env.staging` (laptop) to the new branch.

## Switching the Flutter app between environments
The API address is a build-time setting (`--dart-define=API_BASE_URL`, through `mobile/scripts/release/build-release.ps1 -ApiBaseUrl …`). Nothing is hardcoded in the code.

**To Render:**
```
-ApiBaseUrl https://<render host>/api/v1
```

**To the laptop:**
```
-ApiBaseUrl https://<current tunnel>/api/v1
```

Local development: `flutter run` (debug defaults to the emulator address).

The script refuses any URL whose `/health` doesn't answer as One More Rep. Builds are signed with the same key, so `adb install -r` switches environments without losing app data.
