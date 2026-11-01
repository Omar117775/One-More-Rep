# Execution State — One More Rep Release 1.0

Continuation record per playbook §12-E. Verify against Git before trusting.

- **Last updated:** 2026-11-01
- **Branch:** `main` · **Remote:** `origin` (GitHub, private per owner)
- **Base at session start:** `fc912cd` (= `origin/main`)
- **Push status:** NOT PUSHED — `git push origin main` denied by Claude Code permission settings. All commits below are local only.
- **Current phase:** M5 Codes/Discounts/Payments/Receipts (M4 done)

## Phase status

| Phase | Status | Evidence / commit |
|---|---|---|
| M0-A | COMPLETE | Read-only audit report 2026-11-01 |
| M0-B | BLOCKED / APPROVAL REQUIRED | Guards fixed `5075d22`; backup + test-DB reset need approval |
| M0-C | BLOCKED / APPROVAL REQUIRED | Needs M0-B approvals |
| M0-D | IN PROGRESS (approval gated) | Stabilization committed `cd57073` (backend) + `4dc914e` (docs); FK proposal `docs/database/FK_HISTORY_PROTECTION_PROPOSAL.md` |
| M1 | PASS WITH KNOWN LIMITATIONS | `6a8c65f`; PostgreSQL tests written, not run |
| M2 | COMPLETE | `ddce1d2` |
| M3 | PASS WITH KNOWN LIMITATIONS | M3a `f5324d7`, M3b commit; PG integration + dev-DB migrations not run (gates 1b, 4) |
| M4 | PASS WITH KNOWN LIMITATIONS | `feat(subscriptions)` M4 commit; SQLite 429 passed; security review fixed; PG not run |
| M5, M7, M11 | PENDING — decisions approved | `docs/PRODUCT_DECISIONS_R1.md` (owner-approved, authoritative) |
| M9 | PASS WITH KNOWN LIMITATIONS | `feat(mobile)` M9 commit (see git log) |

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

## M2 Super Admin Operations Dashboard — COMPLETE

- Web: `/admin/relationships` (assign/end via `RelationshipService`, status/search filters; trainee picker hides trainees with an active coach), `/admin/exercises` (create/edit/unpublish, no delete route), `/admin/users/{id}` (read-only detail, no credentials), `/admin/audit` (25/page; action/actor/entity/date filters, range ≤366 days). Picker emails kept (admin-only, disambiguates duplicate names).
- Fixed failing test: the "ended" filter `assertDontSee` matched the trainee name in the assign picker; picker now excludes actively assigned trainees.
- Security review (`security-reviewer`): no blockers. Low findings fixed: admin create/rename/re-publish now rejects duplicate public names (case-insensitive, under advisory lock; shared `ExerciseService::assertPublicNameAvailable`); `exercise.updated` audit records only changed fields with from/to (instructions as "changed"), no-op updates not audited; trainee relationship history capped at 100. Open Low: audit redaction is key-based only; `toggleUserStatus` guard not re-reviewed.

## M9 Flutter Foundation — PASS WITH KNOWN LIMITATIONS

- Public registration and guest/mock login removed; library → `GET /exercises`, profile → `GET /profile`, forgot-password → `POST /auth/forgot-password`. Mock-only features (nutrition, programs, subscriptions, achievements, notifications) and AI Trainer hidden outside debug builds (`AppFeatures`).
- `API_BASE_URL` via `--dart-define`; non-debug builds require `https://` with no userinfo/query/fragment, else a config-error screen.
- Token in `flutter_secure_storage` ^11.2.0 (iOS `first_unlock_this_device`); legacy SharedPreferences token migrated and always deleted (also on sign-out/401). 401 clears the session only if it still matches the token the request was sent with.
- Security review: no blockers; Medium (plaintext token could survive failed migration) and Lows fixed.
- Open: `android:allowBackup` not set to false (AndroidManifest has owner's uncommitted change — untouched); launcher icon/splash/native app name (need assets); secure storage not verified on a device; profile edit is still a stub; no test for release-mode entry gating.
- Checks: `flutter analyze` no issues; `flutter test` 70 passed.

## M3 Training Model V2 — IN PROGRESS

Plan (database-specialist proposal, 8 additive migrations; ESCALATE: opus → security-reviewer reviews the implemented diff incl. migrations):
- **M3a (COMPLETE, see `feat(training)` M3a commit; SQLite 314 passed; PG integration tests written, not run):** exercises.metric_type; workout_sets metric snapshot + added_load_kg/duration_seconds/distance_km (reps nullable); day-exercise duration/distance targets; soft deletes (`deleted_at`, `deleted_by`) on workout_sessions/cardio_sessions/body_measurements; `personal_records` (one current row per trainee/exercise/type, source set refs, Epley for reps 1–12).
- **M3b (COMPLETE, see `feat(training)` M3b commit; SQLite 361 passed; PG integration not run):** workout_programs owner_type (`coach`|`trainee`) + trainee_owner_id, coach_id nullable, trainee self-assignment; trainee_profiles.timezone (IANA, default `Africa/Cairo` via config); `workout_day_cardio_items`; `schedule_entries` (scheduled/completed/rest_day/missed/canceled, partial uniques, hourly idempotent missed job in trainee TZ); cardio_sessions links to cardio item + schedule entry.
- M3a security review: High fixed (two-statement soft delete violated the PG `deleted_by` CHECK → `RecordsSoftDeleter::softDeleteBy` single UPDATE); Medium fixed (PR recalculation serialised per trainee via user row lock, sorted exercise ids; soft-delete `down()` guard); Low fixed (metric_type change blocked when used in programs). Open Low: bodyweight backfill leaves legacy weight_kg on bodyweight_reps sets (re-submit 422); backfill/CHECK validation takes full-table locks (fine at current size). Coach PR endpoint shows only PRs from the coach's own programs.
- M3b security review: no blockers; Mediums fixed (future rest days canceled with assignment end; rest-day blocking/unique per assignment so private schedules don't leak; generate window ≤ today+92 in trainee TZ + `schedule-generate` 30/h limiter + max 10 active own programs); Lows fixed (timezone backfill from users.timezone, link ids min:1, completion within ±1 day, down() guards). Open: two timezone columns (users.timezone, trainee_profiles.timezone) can diverge; scheduler cron required in deployment.
- Key risk: every workout_programs query must filter by owner_type (tenant isolation); every log query must exclude soft-deleted rows.
- Migrations are written and tested on SQLite only; running them on the dev DB stays gated (gate 4).

## M4/M5 design (database-specialist proposal, ESCALATE: opus — security-reviewer before commit)

9 new tables, no existing table altered: `subscription_plans` (account_type coach|trainee, duration_unit days|months|years + value, price_minor bigint, currency EGP, is_active; no delete), `discounts` (trainee-only, fixed amount_minor | percent_bp, single-use, revocable), `payments` (plan + discount snapshots, price/discount/final minor, method vodafone_cash|bank_transfer, normalized reference partial-unique while submitted/approved, private evidence file, submitted|approved|rejected), `receipt_counters` (per-year row lock), `receipts` (OMR-YYYY-NNNNNN, immutable, customer/plan snapshot), `receipt_lines` (price + negative discount line), `receipt_voids` (insert-only, reason), `subscriptions` (immutable plan snapshot, scheduled|active|expired|canceled, source payment_approval|activation_code|admin_grant, one active per user, stacking under user row lock, access computed from ends_at), `activation_codes` (HMAC-SHA256 hash + prefix, trainee+plan+payment, 30-day expiry, atomic conditional UPDATE redemption, generic error, rate-limited). All financial FKs RESTRICT; users are anonymized, never deleted, once financial rows exist. Interpretations I-1…I-8 appended to `docs/PRODUCT_DECISIONS_R1.md`.

## M4 notes
- Deployment step after migrating the dev DB: existing coaches/trainees have no subscription → protected writes return 403 `subscription_expired` and pre-M4 coach assignments are hidden from trainees until an admin grants a subscription (admin user page or `POST /api/v1/admin/users/{id}/subscriptions`). `SUBSCRIPTIONS_ENFORCE=false` only for local demos.
- Open: multi-role accounts resolve to coach in self endpoints; cancel can leave a gap before stacked subscriptions; snapshot immutability is model-level only (no PG trigger yet).

## Approval gates awaiting the owner

1. **Allow `git push origin main`** (permission settings) or push manually: `! git push origin main`. Still denied on 2026-11-01 after M2 (`ddce1d2`) — 6 local commits unpushed.
1b. **PostgreSQL test password** — `vendor/bin/phpunit -c phpunit.integration.xml` (2026-11-01): 31 errors, `fe_sendauth: no password supplied` for `one_more_rep_test`; nothing was migrated. Owner: set `DB_TEST_PASSWORD` (and `DB_TEST_USERNAME` if not `postgres`) in `backend/.env` or the shell env, ensure DB `one_more_rep_test` exists, then rerun.
2. **Backup dev DB** — `"C:\Program Files\PostgreSQL\18\bin\pg_dump.exe" -h 127.0.0.1 -p 5432 -U postgres -d one_more_rep -F c -f "D:\FitnessApp-backups\one_more_rep_<timestamp>.dump"`; verify with `pg_restore.exe --list <file>` + SHA-256. Read-only on DB.
3. **Test DB `one_more_rep_test` reset** — `cd backend && composer test:pgsql` runs `migrate:fresh` on `one_more_rep_test` only (guarded).
4. **Pending dev-DB migrations** (after 2): `php artisan migrate:status`, `php artisan migrate --pretend`, dry run `php artisan relationships:resolve-active-duplicates`, then `php artisan migrate` (adds one-active-relationship index + `exercise_requests` table).
5. **FK history protection** — approve writing, then running, the proposal migration.
6. **Public exercise name unique index** — read-only duplicate check `SELECT lower(name), count(*) FROM exercises WHERE is_public GROUP BY 1 HAVING count(*) > 1`, then approve an additive migration `CREATE UNIQUE INDEX exercises_public_name_unique ON exercises (lower(name)) WHERE is_public`.
7. **Credential rotation** for the three dev demo accounts exposed in `fc912cd` + token/session revocation (`docs/security/development-seeder-credentials.md`).

## Decisions needed (product)

- Resolver: null `started_at` sorts last; resolver also ends the losing coach's active assignments — confirm.
- Ownership of uncommitted files left untouched: `.claude/**`, `CLAUDE.md`, `.gitignore`, `mobile/android/app/src/main/AndroidManifest.xml`.
- `opencode.json` blanket permissions conflict with playbook gates — keep tracked?
- RESOLVED: all 19 product decisions approved in `docs/PRODUCT_DECISIONS_R1.md` (incl. #18 soft deletes, #19 legacy private exercises read-only to creator). No conflicts with the earlier draft; #8 replaces fixed durations with admin-managed per-account-type plans.

## Tests (latest)

- Last committed state `6a8c65f`: `php artisan test --compact` (SQLite :memory:) **286 passed, 0 failed, 1,493 assertions**.
- After M2: `php artisan test --compact` (SQLite :memory:) **294 passed, 0 failed, 1,631 assertions**.
- Pint `--test` on all touched PHP files: pass.
- PostgreSQL integration suite: **NOT VERIFIED** — attempted 2026-11-01, connection failed (no `DB_TEST_PASSWORD`), see gate 1b.

## Resume instructions

1. Read this file + playbook; `git status`, `git log --oneline -8`, compare with `origin/main` (local commits may be unpushed).
2. Owner files (`.claude/**`, `CLAUDE.md`, `.gitignore`, `AndroidManifest.xml`) are uncommitted in the tree — never discard or commit them without the owner.
3. Next action: M3–M5, M7, M11 need the product decisions listed above before schema work (playbook §2). Unblocked: PostgreSQL integration suite on the isolated `one_more_rep_test` DB (gate 3, owner granted test-DB autonomy 2026-11-01), M9 done. Next unblocked: M8 token/asset audit (read-only, no redesign before approval).
