# Execution State — One More Rep Release 1.0

Continuation record per playbook §12-E. Verify against Git before trusting.

- **Last updated:** 2026-11-01
- **Branch:** `main` · **Remote:** `origin` (GitHub, private per owner)
- **Base HEAD at session start:** `fc912cd` (= `origin/main`)
- **Current phase:** M0-D (stabilization commits) — M0-B/M0-C blocked on approvals

## Phase status

| Phase | Status | Evidence |
|---|---|---|
| M0-A | COMPLETE | Read-only audit report 2026-11-01 |
| M0-B | BLOCKED / APPROVAL REQUIRED | Test-DB guards fixed (see below); backup + test-DB reset need approval |
| M0-C | BLOCKED / APPROVAL REQUIRED | Needs M0-B approvals |
| M0-D | IN PROGRESS | FK proposal written; stabilization commits pending security review |

## M0-B results (verified)

- Feature/Unit suite: `phpunit.xml` forces `DB_CONNECTION=sqlite`, `DB_DATABASE=:memory:`, `DB_URL=""`. No `bootstrap/cache/config.php` (config not cached).
- Integration suite: `composer test:pgsql` → `phpunit -c phpunit.integration.xml`, connection `pgsql_testing`, DB `one_more_rep_test` @ `127.0.0.1:5432`, user default `postgres`, password from local env (not inspected).
- **Defect fixed:** both base test cases checked the DB *after* `parent::setUp()`, i.e. after `RefreshDatabase` had already run `migrate:fresh`. Guards now run in `beforeRefreshingDatabase()` via `tests/Support/TestDatabaseGuard.php`, which also inspects `url` overrides and hard-blocks `one_more_rep`. `phpunit.integration.xml` now forces `DB_TEST_URL=""`.
- Proof: `tests/Unit/TestDatabaseGuardTest.php` (12 cases) rejects `one_more_rep` via name and via URL.
- `.env.testing` does not exist (not in ignored-file listing); integration run would load `backend/.env` for `DB_TEST_PASSWORD` — **not verified** (real `.env` not read by policy).
- PostgreSQL client tools: `C:\Program Files\PostgreSQL\18\bin` (not on PATH). Server reachability **not verified** (DB commands require approval).

## Approval gates awaiting the owner

1. **Backup dev DB** — `"C:\Program Files\PostgreSQL\18\bin\pg_dump.exe" -h 127.0.0.1 -p 5432 -U postgres -d one_more_rep -F c -f "D:\FitnessApp-backups\one_more_rep_<timestamp>.dump"` (outside repo). Verify: `pg_restore.exe --list <file>` succeeds and lists the expected tables; record size + SHA-256. Read-only on the DB.
2. **Create/reset test DB `one_more_rep_test`** — running `composer test:pgsql` executes `migrate:fresh` on `one_more_rep_test` (drops all its tables) for every test class. Impact limited to that DB; guard refuses any other name. Rollback: none needed (disposable test DB).
3. **Pending migration on dev DB** — read-only `php artisan migrate:status` and `php artisan migrate --pretend`, then (separately) `php artisan migrate` for `2026_11_01_000001_add_one_active_relationship_per_trainee_index` after backup (1). Dry run `php artisan relationships:resolve-active-duplicates` (read-only) first.
4. **FK history protection** — approve writing, then separately running, the migration in `docs/database/FK_HISTORY_PROTECTION_PROPOSAL.md`.
5. **Credential rotation** for the three dev demo accounts exposed in `fc912cd` + token/session revocation (procedure: `docs/security/development-seeder-credentials.md`).

## Decisions needed (product)

- Resolver ordering: null `started_at` sorts last; resolver also ends the losing coach's active assignments — confirm.
- Trainee delete endpoints for sessions/cardio/measurements vs. history policy (archive or keep).
- Ownership of uncommitted non-stabilization files: `.claude/**`, `CLAUDE.md`, `.gitignore`, `mobile/android/app/src/main/AndroidManifest.xml` — left uncommitted.
- `opencode.json` permissions conflict with the playbook gates — keep tracked?

## Tests (latest)

- 2026-11-01 `php artisan test --compact` (SQLite :memory:): **272 passed, 0 failed, 1,324 assertions**.
- Pint (`--test`) on touched test files: pass.
- PostgreSQL integration suite: **NOT RUN** (gate 2).

## Resume instructions

1. Read this file and the playbook; run `git status`, `git log --oneline -5`, compare with `origin/main`.
2. Continue at the "Current phase" above; do not repeat M0-A/M0-B.
