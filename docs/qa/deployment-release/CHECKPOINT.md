# Staging release mission — checkpoint

| Time (2026-11-21) | Phase | Status | Evidence / note |
|---|---|---|---|
| | 1 Audit | DONE | baseline-audit.md |
| | Regression (pre-deploy) | PASS | backend 2014/2014 (`evidence/R01`), PostgreSQL 240/240 (`evidence/R02`), flutter analyze clean (`F01`), Flutter 854/854 (`F02`) |
| | 2–3 Deploy files | DONE | render.yaml, backend/Dockerfile, backend/docker/render-start.sh, backend/.dockerignore, deploy/render/seed-staging.ps1, codemagic.yaml |
| | Git | DONE (local) | branch `staging`, 7 commits, secret scan of the branch diff clean; `main` untouched; media/evidence left untracked |
| | Push | DONE | `staging` on origin at 3e39d5d (verified with ls-remote 2026-11-22) |
| | Render | DROPPED | card verification required (owner, 2026-11-22); Render files kept for history |
| | Android device | WAITING | Redmi not listed in `adb devices` (USB) |
| | iOS | PREPARED | ios-cloud-build-and-device-qa.md |
| 2026-11-22 | Revised plan | DONE | Local staging (Laravel on PC, APP_ENV=staging via backend/.env.staging) + Neon + Mailtrap + Cloudflare quick tunnel; docs: local-staging-setup.md, cloudflare-tunnel-setup.md, flutter-staging-build.md, free-hosting-alternatives.md |
| 2026-11-22 | Local staging scripts | DONE | deploy/local-staging/{env.staging.example, preflight.php, start-local-staging.ps1, stop-local-staging.ps1}; PowerShell parse 0 errors, `php -l` OK, preflight refusal paths verified (no APP_ENV, no .env.staging) |
| 2026-11-22 | .env.staging | WAITING ON OWNER | owner fills it from the template (APP_KEY, Neon DB_URL, Mailtrap, pepper); agent never opens it |
| 2026-11-22 | Neon connection / migrations / tunnel / APK / device | NOT STARTED | gated on .env.staging; migrations need explicit owner approval after preflight shows the target |
| 2026-11-22 | iOS config | DONE | display name "One More Rep", AppIcon set (opaque RGB, from Android vector), dark launch screen, ITSAppUsesNonExemptEncryption=false, CFBundleLocalizations en/ar |
| 2026-11-22 | Scratch DB | DONE | local omr_migration_scratch created (127.0.0.1); pretend stops at 2026_11_11_100001 (catalog lookup, pretend limitation; M01); real run 103/103 (M02); inventory M03 |
| 2026-11-22 | Neon migrations | DONE | preconditions re-verified (N01: neondb, direct, sslmode=require, 0 tables); migrate 103/103 batch 1 (N02); inventory identical to scratch (N03); no seeding (roles 0) |
| 2026-11-22 | Tunnel run 1 | INCIDENT, STOPPED | wrong working dir caused PHP error pages with local paths, about 2 min, URL unpublished; script fixed (see cloudflare-tunnel-setup.md) |
| 2026-11-22 | Tunnel run 2 | BLOCKED (safe stop) | .env.staging APP_KEY invalid format, so local health failed and the tunnel was never started; owner must regenerate APP_KEY |
| 2026-11-22 | Roles seeded | DONE | preflight 21/21 incl. APP_KEY format, neondb identity (N04); RoleSeeder only (N05); read-only verify: exactly coach, super_admin, trainee; users 0 (N06) |
