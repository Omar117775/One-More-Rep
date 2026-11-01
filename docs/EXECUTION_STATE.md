# Execution State — One More Rep Release 1.0

Continuation record per playbook §12-E. Verify against Git before trusting.

- **Last updated:** 2026-11-01
- **Branch:** `main` · **Remote:** `origin` (GitHub, private per owner)
- **Base at session start:** `fc912cd` (= `origin/main`)
- **Push status:** NOT PUSHED — `git push origin main` denied by Claude Code permission settings. All commits below are local only.
- **Current phase:** M2 Super Admin Operations Dashboard — IN PROGRESS, partial, UNCOMMITTED (session stopped by owner)

## Phase status

| Phase | Status | Evidence / commit |
|---|---|---|
| M0-A | COMPLETE | Read-only audit report 2026-11-01 |
| M0-B | BLOCKED / APPROVAL REQUIRED | Guards fixed `5075d22`; backup + test-DB reset need approval |
| M0-C | BLOCKED / APPROVAL REQUIRED | Needs M0-B approvals |
| M0-D | IN PROGRESS (approval gated) | Stabilization committed `cd57073` (backend) + `4dc914e` (docs); FK proposal `docs/database/FK_HISTORY_PROTECTION_PROPOSAL.md` |
| M1 | PASS WITH KNOWN LIMITATIONS | `6a8c65f`; PostgreSQL tests written, not run |
| M2 | IN PROGRESS — partial, uncommitted, 1 failing test | see "M2 work in progress" |

## M0-B results (verified)

- Feature/Unit suite forced to SQLite `:memory:` (`phpunit.xml`); config not cached.
- Integration suite: `composer test:pgsql` → `phpunit.integration.xml`, `pgsql_testing`, DB `one_more_rep_test` @ `127.0.0.1:5432`.
- Fixed: DB guards ran after `RefreshDatabase` had already wiped. Now in `beforeRefreshingDatabase()` (`tests/Support/TestDatabaseGuard.php`), URL-aware, blocks `one_more_rep`; `DB_TEST_URL` forced empty.
- Not verified: `DB_TEST_PASSWORD` source (`backend/.env`, not read by policy); PostgreSQL server reachability.

## M0-D stabilization security review (2026-11-01)

Fixed: coach relationship API exposed former/non-active trainees (obsolete `/coach/requests*` removed, `/coach/relationships` active-only); web coach trainee page now denies deactivated trainees.
Open (Low): coaches still see legacy own private exercises in directory API (read-only; decision); failed web reset re-embeds token in redirect URL; no admin "resend invite" for expired invites.

## M1 Exercise Request Workflow

- Coach `POST/GET /api/v1/coach/exercise-requests[/{id}]` (20/h per user); admin `GET /api/v1/admin/exercise-requests[/{id}]`, `POST …/{id}/approve|reject`; coach web form + own list; admin web queue.
- Migration `2026_11_01_100001_create_exercise_requests_table` (additive, **not run** on PostgreSQL): FKs restrict/null, pgsql CHECKs, partial unique index one pending request per coach per `lower(name)`.
- Approval: request row `lockForUpdate` + status re-check (409 on second), PostgreSQL advisory xact lock per public name (`ExerciseService::lockPublicName`) to serialise duplicate-name checks; exercises from approved requests cannot be hard-deleted (422).
- Security review: no blockers; Medium (public-name race) mitigated by advisory lock; `reviewed_by` hidden from coaches.
- Open: no DB-level unique index on `exercises(lower(name)) WHERE is_public` (needs existing-data duplicate check → gated); pgsql CHECK lists must be altered when muscle-group/equipment enums gain cases; `tests/Integration/ExerciseRequestApprovalTest.php` not run.

## M2 work in progress (UNCOMMITTED — not verified, not security-reviewed)

Implementation agent was stopped mid-task at the owner's request. Files left in the working tree (preserved, do not discard):
- Modified: `backend/app/Http/Controllers/Web/Admin/AdminUserController.php`, `backend/resources/views/admin/users/index.blade.php`, `backend/resources/views/layouts/dashboard.blade.php`, `backend/routes/web.php`
- New: `backend/app/Http/Controllers/Web/Admin/{AdminAuditLogController,AdminExerciseController,AdminRelationshipController}.php`, `backend/resources/views/admin/{audit/index,exercises/form,exercises/index,partials/audit-metadata,relationships/index,users/show}.blade.php`, `backend/tests/Feature/AdminOperationsWebTest.php`

State at stop: `php artisan test --compact` → **292 tests, 291 passed, 1 failed** (`AdminOperationsWebTest::test_assign_end_and_duplicate_assign`, line 80: after ending a relationship, the "ended" filter list shows no rows — likely a filter/query bug in `AdminRelationshipController@index` or a test expectation issue; investigate first).

Remaining M2 work: fix that failure; review all new controllers against the M2 spec (relationships assign/end via `RelationshipService`, exercise create/edit/unpublish with no hard delete, user detail without secrets and without role changes/deletion, audit viewer 25/page with action/actor/entity/date filters ≤366 days); check whether the dashboard view's coach/trainee selects should show emails (data minimisation); Pint on touched files; update `docs/architecture/AUTHORIZATION.md`; `security-reviewer` pass; full suite; commit `feat(admin): …(M2)`.

## Approval gates awaiting the owner

1. **Allow `git push origin main`** (permission settings) or push manually: `! git push origin main`.
2. **Backup dev DB** — `"C:\Program Files\PostgreSQL\18\bin\pg_dump.exe" -h 127.0.0.1 -p 5432 -U postgres -d one_more_rep -F c -f "D:\FitnessApp-backups\one_more_rep_<timestamp>.dump"`; verify with `pg_restore.exe --list <file>` + SHA-256. Read-only on DB.
3. **Test DB `one_more_rep_test` reset** — `cd backend && composer test:pgsql` runs `migrate:fresh` on `one_more_rep_test` only (guarded).
4. **Pending dev-DB migrations** (after 2): `php artisan migrate:status`, `php artisan migrate --pretend`, dry run `php artisan relationships:resolve-active-duplicates`, then `php artisan migrate` (adds one-active-relationship index + `exercise_requests` table).
5. **FK history protection** — approve writing, then running, the proposal migration.
6. **Public exercise name unique index** — read-only duplicate check `SELECT lower(name), count(*) FROM exercises WHERE is_public GROUP BY 1 HAVING count(*) > 1`, then approve an additive migration `CREATE UNIQUE INDEX exercises_public_name_unique ON exercises (lower(name)) WHERE is_public`.
7. **Credential rotation** for the three dev demo accounts exposed in `fc912cd` + token/session revocation (`docs/security/development-seeder-credentials.md`).

## Decisions needed (product)

- Resolver: null `started_at` sorts last; resolver also ends the losing coach's active assignments — confirm.
- Trainee delete endpoints for sessions/cardio/measurements vs. history policy.
- Legacy coach-private exercises: keep visible read-only to their creator, or hide.
- Ownership of uncommitted files left untouched: `.claude/**`, `CLAUDE.md`, `.gitignore`, `mobile/android/app/src/main/AndroidManifest.xml`.
- `opencode.json` blanket permissions conflict with playbook gates — keep tracked?
- M3/M4/M5/M7/M11 decision lists in the playbook remain open (schedule "Missed" definition/timezone, subscription free/read-only boundaries, payment/receipt details, nutrition structure, achievement rules).

## Tests (latest)

- Last committed state `6a8c65f`: `php artisan test --compact` (SQLite :memory:) **286 passed, 0 failed, 1,493 assertions**.
- Working tree with partial M2: **292 tests, 291 passed, 1 failed** (see above).
- Pint `--test` on all touched PHP files: pass.
- PostgreSQL integration suite: **NOT RUN** (gate 3).

## Resume instructions

1. Read this file + playbook; `git status`, `git log --oneline -8`, compare with `origin/main` (local commits may be unpushed).
2. Uncommitted partial M2 files are expected in the tree (list above) along with owner files (`.claude/**`, `CLAUDE.md`, `.gitignore`, `AndroidManifest.xml`) — never discard either.
3. Next action: `cd backend && php artisan test --compact --filter=AdminOperationsWebTest`, fix the failing test, then finish the remaining M2 work listed above.
4. Push is still pending (gate 1): 4 local commits + this checkpoint are not on GitHub.
