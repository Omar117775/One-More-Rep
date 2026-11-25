# iOS staging release report — 2026-11-22

Branch `staging` (HEAD `3e39d5d`), with uncommitted changes listed under "Files". No secrets appear in this report or the evidence files.

## Status: BLOCKED
The code, schema and iOS configuration are ready for an iOS build. Three owner actions block further progress:
1. The `.env.staging` APP_KEY has an invalid format, so the staging API can't start (the tunnel safely refused to start).
2. No Mac or Xcode, and no paid Apple Developer Program membership, so there's no iOS build, signing or TestFlight.
3. There's no stable staging URL: quick tunnel URLs change, and a TestFlight build needs a fixed API URL.

## Database
| Step | Result | Evidence |
|---|---|---|
| Local scratch DB `omr_migration_scratch` on 127.0.0.1:5432 (target checks 8/8) | PASS | scratch-target / create output |
| `migrate --pretend` (scratch only) | PARTIAL: 59 migrations, 470 statements rendered, then stops at `2026_11_11_100001` (it reads real FK names from the catalog, which pretend mode can't provide) | `evidence/M01-migrate-pretend.sql.txt` |
| SQL review | PASS: no `DROP TABLE`, `TRUNCATE`, `DELETE` or `DROP COLUMN`; `DROP CONSTRAINT/INDEX IF EXISTS` only replace constraints and indexes; `DROP NOT NULL` only relaxes; 6 backfill `UPDATE`s on empty tables | M01 plus static review of all 103 files |
| Real migration on scratch | PASS: 103/103, batch 1 | `M02`, inventory `M03` |
| Neon pre-check (neondb, direct endpoint, sslmode=require, 0 tables, no migrations table) | PASS | `N01` |
| Neon migration | PASS: 103/103, batch 1 | `N02` |
| Neon schema vs scratch | IDENTICAL: 67 tables, 149 FKs, 282 checks, 34 uniques, 269 indexes, 4 immutability triggers, `omr_forbid_modification`, `pg_trgm` | `N03` |
| Seeding | NOT RUN (as instructed): `roles` is empty, and `RoleSeeder` is needed before any account works | owner approval |

## Backend
- **Regression** (local databases only):
  - Full suite: **2014/2014 passed** (`evidence/R03`).
  - PostgreSQL integration: **240/240** (`R04`).
- **Rules verified in code:**
  - Coach creation (`POST /admin/users`) and relationship termination (`POST /admin/relationships/{id}/end`) sit only inside the `role:super_admin` groups (API and web).
  - Vouchers are separate entities and receipt lines. Payment gateway calls answer `503 payments_unavailable` while the Paymob keys are empty.
  - AI answers `503 ai_unavailable`, and responses are never faked.
  - No WhatsApp code anywhere.
- **Dependency audit:** `composer audit` found no advisories.
- **Rule discrepancy (owner decision needed):** the mission says "payment remains manually admin-managed / activation codes activate subscriptions". `AGENTS.md` and the code retire **new** code issuance (`410` unless `LEGACY_CODE_ISSUANCE_ENABLED`) and manual payments in favour of Paymob. On staging, activation works through the admin grant (`POST /admin/users/{id}/subscriptions`), 100% vouchers, and redemption of existing codes. I haven't changed any business logic.

## Staging API and tunnel
- **Preflight:** all config and Neon checks pass. Two fixes:
  - The TLS row is now informational, because on Neon `pg_stat_ssl` describes the internal proxy hop.
  - A new **APP_KEY format** check found the key invalid.
- **Run 1, incident:** wrong working directory made the public URL show PHP error pages with local paths for about 2 minutes. No secrets were served and the URL was unpublished. I stopped it and hardened the script (see `cloudflare-tunnel-setup.md`).
- **Run 2:** a safe stop before the tunnel, because Laravel rejected the APP_KEY. A log check confirmed the key value isn't in the trace (`SensitiveParameter` redaction).
- **Exposure:** the tunnel and server are stopped, and nothing is exposed now.

## Flutter / iOS
- **Checks:** analyze clean (`F03`), **854/854** tests (`F04`).
- **Release URL guard:** release builds require https and reject credentials, queries and fragments. The localhost and emulator fallbacks are debug-only. Debug logs are `kDebugMode`-guarded.
- **Storage:** the token is in the Keychain (`first_unlock_this_device`).
- **iOS fixes made:**
  - display name and bundle name are now "One More Rep" (were "Mobile" / "mobile");
  - full AppIcon set replaced the Flutter defaults: opaque RGB, rendered from the Android launcher vector so both stores match;
  - dark launch screen with the emblem (was white);
  - `ITSAppUsesNonExemptEncryption=false`;
  - `CFBundleLocalizations` en/ar.
- **Privacy:** no runtime permissions are requested. Every native plugin ships a privacy manifest. In-app account deletion exists.
- **iOS build:** NOT RUN, because it needs macOS and Xcode. Nothing iOS-specific can be compiled on Windows.
- **TestFlight:** checklist and privacy-label draft in `testflight-checklist.md`. Requires the paid Apple Developer Program.

## Files (uncommitted)
- Modified:
  - `mobile/ios/Runner/Info.plist`, `mobile/ios/Runner/Base.lproj/LaunchScreen.storyboard`
  - 15 `AppIcon.appiconset/*.png`, 3 `LaunchImage.imageset/*.png`
- New or updated:
  - `deploy/local-staging/{preflight.php, start-local-staging.ps1, stop-local-staging.ps1, env.staging.example}`
  - `docs/qa/deployment-release/{ios-staging-release-report.md, testflight-checklist.md, cloudflare-tunnel-setup.md, CHECKPOINT.md}`
  - `evidence/{M01,M02,M03,N01,N02,N03,R03,R04,F03,F04,S01}`
- Not touched: `main`, migrations, backend application code, `.env*` (the owner edits `.env.staging`).
