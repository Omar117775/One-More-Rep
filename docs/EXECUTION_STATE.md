# Execution State — One More Rep Release 1.0

Continuation record per playbook §12-E. Verify against Git before trusting.

- **Last updated:** 2026-11-01 (state re-verified against Git and the dev DB)
- **Branch:** `main` · **Remote:** `origin` (GitHub, private per owner)
- **Push status (verified):** `origin/main` = `2467b19` (M9). Local commits after it are unpushed (`git rev-list --count origin/main..main`). Push from this tool is denied by permission settings; owner pushes manually.
- **Dev DB (verified 2026-11-01, read-only `migrate:status`):** all 43 migrations Ran, including M5 `2026_11_04_*`. Owner backup after migration: `D:\FitnessApp-backups\one_more_rep_pre_provision.dump`.
- **Test accounts (verified):** `php artisan dev:provision-test-accounts --keep-passwords` reported all three accounts already present ("Updated", passwords unchanged, relationship and subscriptions already in place). Real login with the owner's passwords is NOT verified by Claude (passwords are only known to the owner).
- **Current phase:** owner-gated. All dependency-ready implementation through M13 prep is committed (HEAD `7360a85`, 22 commits ahead of `origin/main`). Remaining work needs owner input (see "Owner actions" below).

## Checkpoint 2026-11-11: QA cycle 2 (UNCOMMITTED, NO PUSH)
- D14 (Arabic numerals/plurals, Flutter) and D15 (Arabic food search, `FoodSearch::forms`) fixed with tests. Flutter 753/753, PostgreSQL integration 218/218.
- Current status, blockers, owner decisions and commands: `docs/release/RELEASE_READINESS_REPORT.md`.
- Owner-gated: free disk on C: (emulator), fixture run, async AI plan design + `ai_plan_requests` migration, keystore, real phones, FNDDS and exercise-content imports.

## Plan-based activation codes (2026-11-06; backend implemented, UNCOMMITTED, migrations NOT run on the dev DB)

- Spec: `docs/architecture/PLAN_CODES.md`. Migrations `2026_11_15_100001`-`100004` (plan features and instructions, subscription feature snapshot, batches, batch columns and CHECKs). Owner steps: backup (`dev:backup-database`), `php artisan migrate`, then confirm the scheduler runs (`activation-codes:sweep-expired` hourly).
- Checks: SQLite suite 1267 passed; PostgreSQL integration suite 165 passed (`PlanCodesTest` and `PlanCodesFlowTest` are new). Security review still required (redemption claim, reveal/export, feature enforcement).
- Flutter must adopt: `GET /activation/plans`, `plan_id` on redeem, `data.type = 'plan_code'`, `features` on subscriptions, 403 `subscription_feature_required`.

## Checkpoint 2026-11-06: plan-based codes (verified; NO COMMITS)
- Plan-based, unbound, single-use activation codes; plan features; activation input bug fixed; in-app payment removed for app plans. See `docs/qa/FINAL_RELEASE_REPORT_2026-11-05.md` (2026-11-06 update) and `docs/architecture/PLAN_CODES.md`.
- Suites: SQLite 1282/1282, PostgreSQL 166/166, Flutter 614/614, analyze clean, Pint clean. Dev DB 80/80 plus the deferred migration (backup `one_more_rep_20261105_181801_pre_batch_snapshot.dump`).
- No agents running. Remaining: owner actions only.

## Checkpoint 2026-11-05: final release execution (verified; NO COMMITS, NO PUSH per the owner)

- **Full report:** `docs/qa/FINAL_RELEASE_REPORT_2026-11-05.md`.
- **Suites (2026-11-05):** SQLite **1223/1223**, PostgreSQL **157/157**, Pint clean, Flutter **573/573**, `flutter analyze` clean, debug APK builds. The release APK is blocked on signing, as designed.
- **Dev DB:** 75/75 migrations plus deferred `2026_11_14_100008`, each applied after a verified backup in `D:\FitnessApp-backups\`. The latest backup is `one_more_rep_20261105_140713_pre_activation_gate.dump`.
- **Done since 2026-11-03:**
  - backend audit and P2 hardening;
  - custom exercises and the independent builder;
  - Obsidian Gold redesign of every screen;
  - 7-screen onboarding;
  - registration and the strict activation gate (existing trainees grandfathered);
  - admin multi-item codes and the request queue;
  - coach pricing;
  - set snapshots, the revision journal and the progress API;
  - strict sequential rest timer;
  - Spartan AI backend and UI.
  
  Every security-sensitive phase passed an independent security review, with Critical and High findings fixed.
- **Remaining:** owner actions only (AI key, catalog import, backfills, keystore, manifest, assets, legal URLs, device QA, commit/push). See the report.
- No agents are running.

## Checkpoint 2026-11-03 (verified; NO COMMITS — owner requires explicit authorization)

- **Git:** HEAD `7360a85`, 22 commits ahead of `origin/main` (unpushed). ~206 uncommitted paths (all 2026-11-02 work below + owner files). Nothing committed, pushed, reset or discarded.
- **Dev DB (read-only `migrate:status`, 2026-11-03):** **55/55 Ran, 0 pending.** Batch 5 (run by the owner, not by Claude) applied all 12 migrations written 2026-11-02: `2026_11_05_*` catalog categories, `2026_11_06_100001` achievements, `2026_11_07_000001` NULL-safe CHECK fix (VALIDATE passed → no violating rows), `2026_11_07_100001` exercise details, `2026_11_08_100001/2/3` multi-coach (one-active indexes dropped) + relationship_services + client_session_id, `2026_11_09_100001..4` nutrition. No new backup file in `D:\FitnessApp-backups` since 2026-11-01 (owner to confirm where the pre-migration backup is).
- **Consequence:** multi-coach is live in the schema but **no entitlement rows exist** → existing coaches cannot read their trainees' data until `coaching:grandfather-services --before=<date> --admin=<id>` runs (dry run first; owner approval). Catalog/content/achievements data imports also not run.
- **Suites (2026-11-03):** SQLite `php artisan test --compact` **924 passed, 1 incomplete** (known defect D-1), 8,236 assertions. PostgreSQL `phpunit -c phpunit.integration.xml` **80/80**. Pint clean. Flutter (last run 2026-11-02): **193 passed**, analyze clean.
- **Agents:** none running. Last completed: M7 nutrition backend (924/80 green; security review NOT yet run), M14 journey tests (167 pass + D-1 incomplete).
- **Defect D-1 (Low, authz) — FIXED 2026-11-03** (`bootstrap/app.php`: `coach.service` prepended before `SubstituteBindings` in the middleware priority list; known-defect test now passes, full suite 924 passed, 0 incomplete). Was: on service-gated coach child routes (`workouts/{session}`, `cardio/{cardio}`, `progress/{measurement}`, `schedule/{entry}/cancel`) route-model binding runs before `coach.service`, so a related coach without the service gets 403 for existing ids vs 404 for missing ids (id-existence oracle). Test: `J13AuthorizationMatrixTest::test_known_defect_d1_…` (incomplete until fixed).
- **2026-11-03 progress:** M7 nutrition security review: no blockers; Medium (size/rate abuse) and Lows fixed (rate limiter `nutrition-writes`, 300-item and 20-plan caps, bulk inserts, `decimal:0,2`, re-link rule: a coach sees only plans of the CURRENT relationship). SQLite 936/936, PostgreSQL 80/80. Flutter nutrition on the real API (mock removed; nutrition release-visible; coach workspace tab): flutter test 218 passed. **No mock-only release features remain** (notifications and the AI trainer stay hidden). Known UI issue: a plan card shows the plan-total kcal (a weekly sum for specific-day plans); fix with a per-day label/average in the next Flutter slice. Phase 2 paid service plans: IN PROGRESS (laravel-specialist).
- **2026-11-03 later:** Phase 2 paid per-coach service plans DONE (uncommitted): migrations `2026_11_10_100001..3` (plan.service, payments.relationship_id/service + open-payment index swap add-then-drop, activation_codes.redeemed_relationship_service_id). Flow per #13: submit → admin approve (409 if relationship ended / coach inactive / open-ended entitlement) → activation code → redeem creates `relationship_services` (source activation_code), stacked. Service plans never create platform subscriptions and vice versa. Security review: no blockers; Medium (inactive coach) + Lows fixed; `payments:unredeemable-service-codes` report + `/admin/payments?unredeemable=1`. Flutter purchase flow (Get Workout/Nutrition coaching, service redeem, per-day nutrition labels, 27 unused strings removed).
- **Verified suites (2026-11-03, after phase 2):** SQLite **971/971**, PostgreSQL **87/87**, Pint clean, Flutter **238/238** + analyze clean.
- **⚠ Dev DB now behind code:** `2026_11_10_100001..3` **Pending** while the code reads the new columns → plans/payments/activation-code pages error on the dev DB until the owner runs `php artisan migrate` (after backup).
- **Next actions (in order, superseding the list below where done):** (1) security review of M7 nutrition; (2) fix D-1; (3) Flutter nutrition screens (trainee + coach-workspace) on the real API; (4) phase 2 paid service plans (D-5); (5) payment evidence upload (needs file-picker dependency approval); (6) M13 manifest/assets/signing (owner); (7) M14 device + E2E QA.
- **Owner approvals pending (batched):** grandfather entitlements; `exercises:import-catalog --apply`, `exercises:import-content --apply --operator=<name>`, `achievements:backfill --apply`, `php artisan storage:link`; `dev:provision-test-accounts --keep-passwords` (now grants the dev coach workout+nutrition); confirm defaults D-1…D-6; file-picker dependency; commit + push authorization.

## Session 2026-11-02 — in progress (NO COMMITS: owner requires explicit authorization)

- **Owner decisions received (authoritative, replace playbook §2 "at most one active Coach" and I-8):** multiple active coaches per trainee with isolated workspaces; independent per-relationship WORKOUT and NUTRITION entitlements (workout only / nutrition only / both); personal programs need no coach subscription and coexist with coach programs.
- **Verified state:** HEAD `7360a85`, 22 commits ahead of `origin/main` (not pushed). Dev DB: 43 migrations Ran; 3 Pending (`2026_11_05_000001`, `2026_11_05_000002`, `2026_11_06_100001`). Owner files modified: `.gitignore`, `AndroidManifest.xml`, `mobile/android/gradle.properties` (Kotlin in-process compiler — owner/tooling change, preserved).
- **PostgreSQL integration suite now runs** (first time ever). `config/database.php` `pgsql_testing` falls back to `DB_USERNAME`/`DB_PASSWORD` when `DB_TEST_*` is unset (same local server; `TestDatabaseGuard` still requires a `*_test` DB name and blocks `one_more_rep`). Result after test-fixture fixes: **55/57 passed**.
  - Fixed tests: fixture program name `'P'` violated `workout_programs_name_check`; `assertRejected` lacked a savepoint (SQLSTATE 25P02 aborted the test transaction).
  - **Real schema defect found (applied on dev DB):** NULL-tolerant CHECKs — `col BETWEEN a AND b` evaluates to NULL and passes. Confirmed: `workout_sets_distance_duration_check` accepts NULL distance; `workout_day_exercises_reps_check` accepts min without max. Full CHECK audit + corrective additive migration (NOT VALID → VALIDATE) in progress; running it on the dev DB needs a violation check + backup + owner approval.
- **Workbook re-verified:** 173 rows = 163 unique names + 10 extra category links (RDL in 3 categories; 8 names in 2). Second sheet grid = same 163 names. No other discrepancy. Not yet imported on the dev DB (migrations pending).
- **Done today (uncommitted, tested):**
  - CHECK audit: 4 NULL-tolerant constraints found (3 training plus `discounts_value_check`). Fixed by `2026_11_07_000001_fix_null_tolerant_check_constraints.php` (NOT VALID → VALIDATE; tightening only). Owner runbook: `docs/database/CHECK_CONSTRAINT_NULL_FIX.md` (4 read-only violation queries before migrating).
  - Exercise detail fields: `2026_11_07_100001` (description, primary/secondary muscles, difficulty, mistakes, safety, image + credit, https video, `content_status` draft/reviewed with reviewer). Importer `exercises:import-content --apply --operator=`, admin edit/review/upload, API `q`/category/difficulty, `exercises:content-report`.
    - Security review: no blockers. Fixed: EXIF/GPS stripped in pure PHP (`ImageMetadataStripper`), 4000px cap, reviewed→draft on edit, operator in audit.
  - `database/data/exercise_content.json`: 163 AI-drafted entries (`draft`, needs coach review). Verified against the catalog; shipped catalog + content import cleanly (`ExerciseShippedDataImportTest`).
  - Product decisions recorded: `docs/PRODUCT_DECISIONS_R1.md` "Owner decisions 2026-11-02" + defaults D-1…D-6. Design: `docs/architecture/MULTI_COACH_ENTITLEMENTS.md` (hybrid H).
  - Flutter (183 tests, analyze clean): exercise detail screen on the new fields (muscles, mistakes, safety, draft note, icon fallback, copyable video link, no url_launcher); network resilience (timeouts, typed offline/timeout/tls errors, GET retry once, localized network panel, write-failure banners, persisted unsent-session drafts, double-submit guards, 401 once).
- **In progress:** multi-coach + service entitlements phase 1 (laravel-specialist). The full SQLite suite is red mid-change (55 coach/relationship tests) until it lands.
- **Queued:**
  - Session-create idempotency key (backend + app): a lost response can duplicate a session on manual retry.
  - Purge unsent drafts on explicit sign-out.
  - Multi-coach Flutter workspaces.
  - M7 nutrition.
  - Paid service plans (phase 2).
  - Payment evidence upload (needs a file-picker dependency approval).

## Session handoff (end of 2026-11-01)

- **Last completed task:** M12 app-level production hardening, committed as `d45a1a2` after its security review; the HIGH finding (proxy config read before `.env` loaded) was fixed. It was followed by the execution-state checkpoint `7360a85`. No agents are running and no task is in progress.
- **Current phase:** owner-gated. M1–M5, M9 and M11 are implemented. M6, M8, M10, M12 and M13 are partial. M7 is blocked. M14 has not started.
- **Latest commits** (newest first):
  - Since the start of this session: `7360a85` docs checkpoint · `d45a1a2` M12 hardening · `00079c3` M13 Android release prep · `c296b80` M8 web tokens · `94c4da1` Flutter achievements/companion · `19453d9` M11 backend · `d4ec612` M8 Flutter tokens · `dd89bde` docs · `99e9ec0` I-8 code in app · `41e2856` M6 coach web · `2fbcb92` Flutter coach/profile · `6e6cc22` Flutter programs/schedule/PRs · `a4f9e21` M4 follow-up · `ed6f800` Flutter subscriptions · `372903d` exercise catalog · `f30e54a` docs · `04e5ccb` provisioning command · `0272eb1` M5 payments.
  - Older, also unpushed: `0420678`, `7c1d4ba`, `f5324d7`, `4cd37ec`.
  - All 22 are local only; push is denied for Claude.
- **Uncommitted changes:**
  - Owner files, never touched: `.gitignore`, `mobile/android/app/src/main/AndroidManifest.xml` (adds the INTERNET permission, needed for release), untracked `.claude/`, `CLAUDE.md`, `mobile/Complete_World_Workout_Exercises.xlsx`.
  - This handoff edit to `docs/EXECUTION_STATE.md`, left uncommitted on purpose.
- **Tests (latest runs):**
  - Backend `php artisan test --compact` (SQLite :memory:): **670 passed, 0 failed** (4,212 assertions). `vendor/bin/pint --test`: pass.
  - Flutter `flutter test`: **156 passed**. `flutter analyze`: no issues. `dart format`: clean. `flutter build apk --debug`: OK (needs `GRADLE_OPTS` incremental=false on this machine).
  - PostgreSQL integration suite: 57/57 failed with `fe_sendauth: no password supplied`, so it has **never run**.
  - Device testing and end-to-end testing against a running backend: **not done**.
- **Remaining blockers** (owner):
  1. Push 22 commits.
  2. Dev DB: back up, `php artisan migrate` (3 new tables; until then GET /exercises and the achievements endpoints error), `exercises:import-catalog --apply`, `achievements:backfill --apply`.
  3. `DB_TEST_PASSWORD` plus the `one_more_rep_test` DB.
  4. Product decision: multi-coach and separate workout/nutrition entitlements, versus the approved single-coach model. This blocks M7 and the nutrition part of M6.
  5. AndroidManifest: commit it and apply the proposed diff. Also a keystore, icon/splash assets and a privacy policy.
  6. M8 design sign-off: silver, bronze, light theme, logo/favicon.
  7. Hosting/CI/monitoring approvals.
  8. Optional: approve a file-picker dependency for payment evidence uploads.
- **Exact next task for tomorrow:**
  - If the owner has applied the dev-DB migrations: start the local QA pass. Run the backend (`php artisan serve`), sign in with the three test accounts, and walk through the admin, coach and trainee journeys (trainee via the app with `--dart-define=API_BASE_URL=http://<host>:8000/api/v1` in debug), recording defects.
  - If `DB_TEST_PASSWORD` is set: run `vendor/bin/phpunit -c phpunit.integration.xml` first and fix any PostgreSQL failures.
  - If the product decision has arrived: plan M7 nutrition (database-specialist proposal, then implementation).
  - Otherwise there is no unblocked implementation task; do not start new feature work.

## Product conflict — owner decision required (blocks M6 nutrition, M7, multi-coach)

The 2026-11-01 "autonomous continuous execution" directive asks for (a) a trainee subscribed to **multiple coaches** with separate coach workspaces, and (b) **separate workout and nutrition service entitlements** per coach (workout only / nutrition only / both). Both contradict the approved sources:
- Playbook §2: "A trainee may have at most one active Coach, or may be independent." This is enforced by the applied migration `2026_11_01_000001_add_one_active_relationship_per_trainee_index` (partial unique index) and by `RelationshipService`.
- Decisions #6–#8 and M4/M5: subscriptions are per **account type** (coach platform subscription, trainee platform subscription), not per coach service. I-8: a trainee with a coach cannot create own programs (the directive wants own programs alongside coach programs).
Implementing (a)/(b) means a new relationship model (dropping the one-active index on a live DB), per-coach per-service entitlements, and a redesign of M4/M5 enforcement and payments. Not started. Work that does not depend on the answer continues.

## Phase status

| Phase | Status | Evidence / commit |
|---|---|---|
| M0-A | COMPLETE | Read-only audit report 2026-11-01 |
| M0-B | BLOCKED — `DB_TEST_PASSWORD` not configured | Guards fixed `5075d22` |
| M0-C | PARTIAL — dev-DB migrations applied by owner; PG integration suite never run | Needs M0-B |
| M0-D | IN PROGRESS (approval gated) | Stabilization committed `cd57073` (backend) + `4dc914e` (docs); FK proposal `docs/database/FK_HISTORY_PROTECTION_PROPOSAL.md` |
| M1 | PASS WITH KNOWN LIMITATIONS | `6a8c65f`; PostgreSQL tests written, not run |
| M2 | COMPLETE (SQLite) | `ddce1d2` |
| M3 | PASS WITH KNOWN LIMITATIONS | `f5324d7`, `7c1d4ba`; PG integration not run |
| M4 | PASS WITH KNOWN LIMITATIONS | `0420678` + follow-up `a4f9e21` (fail-closed role resolution, rollout report, stacking tests; security reviewed twice). PG trigger = proposal only; rollout decisions D-R1–D-R4 open |
| M5 | PASS WITH KNOWN LIMITATIONS | `0272eb1`; migrations applied to dev DB; PG integration not run |
| M6 | PARTIAL — training management COMMITTED `41e2856` (security review: no blockers, Lows fixed); nutrition part BLOCKED on M7 / product conflict | See M6 status below |
| M7 | BLOCKED — product conflict (nutrition entitlement model) | Design below assumes the approved single-coach model |
| M9 | PASS WITH KNOWN LIMITATIONS | `2467b19` |
| M10 | PARTIAL | Real APIs: subscriptions/payments/receipts/redeem `ed6f800`; programs builder/schedule/PRs/catalog categories `6e6cc22`; coach section/profile edit/home `2fbcb92`; I-8 code `99e9ec0`; achievements `94c4da1`. Remaining: nutrition (blocked), payment evidence upload (needs file-picker dependency approval), device/E2E verification against a running backend |
| M8 | PARTIAL — foundation done, owner sign-off pending | Flutter tokens/a11y `d4ec612`, skeletons/success/shared widgets `94c4da1`, web tokens/components `c296b80`. Sign-off: silver adoption, bronze change, light theme, icon/logo/splash assets |
| M11 | PASS WITH KNOWN LIMITATIONS | Backend `19453d9` (security reviewed, fixed); Flutter `94c4da1`. Migration `2026_11_06_100001` not applied to dev DB; open product confirmations in docs/architecture/ACHIEVEMENTS.md §7 |
| M12 | PARTIAL — app-level hardening done | `d45a1a2` (security reviewed; HIGH fixed). Hosting, domain, mail, monitoring, backups storage, CI need owner approval (docs/operations/*) |
| M13 | PARTIAL — prep done | `00079c3`. Needs keystore, assets, manifest diff (owner file), privacy policy, Play Console |
| M14 | PENDING | Needs everything above |

## M6 Coach Dashboard Management — training part (committed `41e2856`)

- Coach web (`/coach/*`) now manages the training workflow end to end: program builder (create/edit/deactivate/delete, catalog category filter + search, metric-type targets, cardio items), assign/end assignment, trainee schedule (agenda range, generate, cancel), adherence (last 4 weeks, `ScheduleService::adherenceSummary`), PRs and recent sessions. Design and rules: `docs/architecture/COACH_DASHBOARD.md`.
- Reuses `WorkoutProgramService`, `ScheduleService` and the API FormRequests; tenant lookups in `App\Services\Coaching\CoachTraineeAccess` (404 for anything outside the coach's own trainees/programs).
- Writes carry `subscription.active:coach`; reads stay open for an expired coach; UI banner + disabled buttons are hints only.
- Tests: `CoachWebManagementTest`, `ScheduleAdherenceTest`, route-table list in `SubscriptionEnforcementTest` extended. No migrations.
- **Blocked:** nutrition management for coaches (M6 second half) waits on M7 and the owner's nutrition entitlement / product conflict above. Not started.

## M11 Achievements - backend (committed `19453d9`, security reviewed)

- Rules from `PRODUCT_DECISIONS_R1.md` #17 only: first/10/50/100 completed workouts, 4-week streak, first/10 PRs. Design, conservative readings and warrior state: `docs/architecture/ACHIEVEMENTS.md`.
- New: migration `2026_11_06_100001_create_user_achievements_table` (additive, NOT run on the dev DB; owner runs `php artisan migrate`), `AchievementService`, `achievements:backfill {--apply}` (dry run by default; NOT run), `GET /api/v1/trainee/achievements`, `GET /api/v1/coach/trainees/{trainee}/achievements` (access-trainee gate; reads open after expiry).
- Hooks: `WorkoutSessionService` create/update/delete evaluate after commit. Cardio and measurements affect no #17 rule, so they are not hooked.
- Tests: `AchievementsTest` (26). Full suite 638 passed; `vendor/bin/pint --test` pass.
- Open product questions: `docs/architecture/ACHIEVEMENTS.md` section 7. After migrating, owner runs `php artisan achievements:backfill` (dry run), then `--apply`.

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

## Local test accounts (committed `04e5ccb`; accounts verified present on dev DB 2026-11-01)

- New `php artisan dev:provision-test-accounts [--keep-passwords]` (app/Console/Commands/ProvisionDevTestAccountsCommand.php). It refuses unless APP_ENV=local, the connection has no DB_URL, the host is loopback, and the database is in `DEV_PROVISION_DATABASES` (default `one_more_rep`). It also checks that the required tables exist.
- It creates or repairs admin@onemorerep.fit (super_admin), coach@onemorerep.fit (coach) and test@gmail.com (trainee):
  - Sets new random passwords (hashed, printed once), active, email-verified, exactly one role each.
  - Ensures coach/trainee profiles and an active coach→trainee relationship (via RelationshipService).
  - Grants coach and trainee subscriptions from "Local Development - Coach/Trainee" plans (0 EGP, 1 year, admin grant with reason, no payment).
  - Adds training fixtures (DevTestAccountSeeder::seedTrainingFixtures).
  - Idempotent.
- Tests: tests/Feature/DevProvisionTestAccountsCommandTest.php (5). Fixed clock-dependent TraineeOwnedProgramTest (pinned midday). Full suite **501 passed** (SQLite).
- **Not yet run against the dev DB:** the auto-mode classifier blocked DB commands on `one_more_rep`. The dev DB has 20 pending migrations (2026_11_01 … 2026_11_04, incl. uncommitted M5). The current code needs them, so coach/trainee pages will error until they are applied. The owner runs: backup → duplicate-relationship dry run → migrate → provision.

## M4 follow-up (committed `a4f9e21`)
- Multi-role policy: single fail-closed resolver `SubscriptionAccountTypeResolver` (super_admin = no subscription needed; one of coach/trainee = that type; both = ambiguous; neither = none). Ambiguous: self endpoints 409, protected routes 403 `account_type_ambiguous`, grant/payment/redeem/approval refused. Admin create already yields exactly one role (tests added). Admin user page warns on ambiguous accounts. Details: docs/architecture/SUBSCRIPTIONS.md "Role resolution".
- Stacking/cancellation behaviour locked by tests (no bug found): immutable dates, gap after cancelling the active one (D-R4 still open), exclusive `ends_at`.
- `php artisan subscriptions:rollout-report [--json]`: read-only counts (SELECT only). NOT yet run against the dev DB.
- PostgreSQL snapshot-immutability triggers: proposal only (docs/database/SUBSCRIPTION_IMMUTABILITY_TRIGGER_PROPOSAL.md); no migration written, needs owner approval.
- Open product decisions D-R1 (grandfathering), D-R2 (enforcement date), D-R3 (pre-M4 assignments), D-R4 (cancellation gap): docs/architecture/SUBSCRIPTIONS_ROLLOUT.md. M5 is reviewed and fixed but UNCOMMITTED (owner declined the commit). Security review of the role-resolution change is pending.

## M7 design (database-specialist; no escalation; security-reviewer on policies)
4 tables, migrations dated 2026_11_05_*: `nutrition_plans` (source coach|trainee|ai — ai rejected by app; trainee_id NOT NULL subject; coach_id only for coach plans; relationship_id informational only; title, notes, is_active, starts_on/ends_on; soft deletes + deleted_by; no created_by — author derived from source), `nutrition_plan_days` (day_of_week 1..7 or NULL = every day; partial uniques per active row; service enforces "one every-day row OR 1..7 specific days"), `nutrition_meals` (name, meal_time, sort_order, notes), `nutrition_items` (food_name, quantity ≥ 0, unit, kcal/protein_g/carbs_g/fat_g ≥ 0). Edits: header in place; tree changes soft-delete replaced rows and insert new ones (history kept). Totals computed, not stored. Coach edit/read requires a LIVE active relationship; trainee edits own trainee-source plans only; expired trainee read-only (#6). Multiple active plans allowed.

## M5 notes
- Production requires `ACTIVATION_CODE_PEPPER` (code issue/redeem throw otherwise); changing it invalidates unredeemed codes. Activation codes are 128-bit, shown once (no-store, no session storage). Evidence files on the private local disk (`serve=false`) need backups; no retention policy yet. Trusted proxies must be configured for the per-IP redeem limit. Receipts keep customer name/email snapshots (erasure policy = product decision).

## M4 notes
- Deployment step after migrating the dev DB: existing coaches/trainees have no subscription → protected writes return 403 `subscription_expired` and pre-M4 coach assignments are hidden from trainees until an admin grants a subscription (admin user page or `POST /api/v1/admin/users/{id}/subscriptions`). `SUBSCRIPTIONS_ENFORCE=false` only for local demos.
- Open: cancel can leave a gap before stacked subscriptions (D-R4); snapshot immutability is model-level only (PG trigger proposed, not applied).

## Exercise catalog (workbook)

- The workbook (`mobile/Complete_World_Workout_Exercises.xlsx`, converted to `backend/database/data/exercise_catalog.json`) has **173 rows / 163 unique names**, NOT 174 as stated in the directive. 9 names appear in more than one category; none were renamed, merged or dropped (173 category links).
- Implemented (uncommitted): migrations `2026_11_05_000001`-`000002`, `exercises:import-catalog`, category API + filter, admin list column/filter, tests.
- **Import NOT yet applied to the dev DB.** Owner steps: back up the DB, `php artisan migrate`, `php artisan exercises:import-catalog` (dry run), then `php artisan exercises:import-catalog --apply`.
- PostgreSQL pivot constraint tests (`tests/Integration/ExerciseCategoryConstraintsTest.php`) are written but NOT run.

## Approval gates awaiting the owner

1. **Allow `git push origin main`** (permission settings) or push manually: `! git push origin main`. `origin/main` is at `2467b19`; later local commits are unpushed.
1b. **PostgreSQL test password** — `vendor/bin/phpunit -c phpunit.integration.xml` (2026-11-01): 31 errors, `fe_sendauth: no password supplied` for `one_more_rep_test`; nothing was migrated. Owner: set `DB_TEST_PASSWORD` (and `DB_TEST_USERNAME` if not `postgres`) in `backend/.env` or the shell env, ensure DB `one_more_rep_test` exists, then rerun.
2. **DONE (owner, 2026-11-01):** `D:\FitnessApp-backups\one_more_rep_pre_provision.dump`. For future backups: `"C:\Program Files\PostgreSQL\18\bin\pg_dump.exe" -h 127.0.0.1 -p 5432 -U postgres -d one_more_rep -F c -f "D:\FitnessApp-backups\one_more_rep_<timestamp>.dump"`; verify with `pg_restore.exe --list <file>` + SHA-256. Read-only on DB.
3. **Test DB `one_more_rep_test` reset** — `cd backend && composer test:pgsql` runs `migrate:fresh` on `one_more_rep_test` only (guarded).
4. **DONE (owner, 2026-11-01):** all 43 migrations Ran (verified with `migrate:status`). Historical procedure: `php artisan migrate:status`, `php artisan migrate --pretend`, dry run `php artisan relationships:resolve-active-duplicates`, then `php artisan migrate` (adds one-active-relationship index + `exercise_requests` table).
5. **FK history protection** — approve writing, then running, the proposal migration.
6. **Public exercise name unique index** — read-only duplicate check `SELECT lower(name), count(*) FROM exercises WHERE is_public GROUP BY 1 HAVING count(*) > 1`, then approve an additive migration `CREATE UNIQUE INDEX exercises_public_name_unique ON exercises (lower(name)) WHERE is_public`.
7. **Credential rotation** for the three dev demo accounts exposed in `fc912cd` + token/session revocation (`docs/security/development-seeder-credentials.md`).

## Decisions needed (product)

- Resolver: null `started_at` sorts last; resolver also ends the losing coach's active assignments — confirm.
- Ownership of uncommitted files left untouched: `.claude/**`, `CLAUDE.md`, `.gitignore`, `mobile/android/app/src/main/AndroidManifest.xml`.
- `opencode.json` blanket permissions conflict with playbook gates — keep tracked?
- RESOLVED: all 19 product decisions approved in `docs/PRODUCT_DECISIONS_R1.md` (incl. #18 soft deletes, #19 legacy private exercises read-only to creator). No conflicts with the earlier draft; #8 replaces fixed durations with admin-managed per-account-type plans.

## Tests (latest)

- Latest (after M6 `41e2856`): `php artisan test --compact` (SQLite :memory:) **612 passed, 0 failed, 3,925 assertions**. `flutter test` **133 passed** (after `99e9ec0`), `flutter analyze` clean.
- PostgreSQL integration suite re-attempted 2026-11-01 after M5: 57/57 errors `fe_sendauth: no password supplied` (gate 1b unchanged).
- 2026-11-01 audit: `php artisan test --compact` (SQLite :memory:) **501 passed, 0 failed, 3,300 assertions**.
- `vendor/bin/pint --test` (whole backend): pass after formatting `EnsureUserHasRole.php` (pre-existing failure from `fc912cd`).
- Flutter: `flutter analyze` no issues; `flutter test` **70 passed**; `dart format --set-exit-if-changed lib test` 0 changed.
- No backend static analysis tool installed (no PHPStan/Larastan). No Flutter integration_test directory.
- PostgreSQL integration suite: **NOT VERIFIED** — attempted 2026-11-01, connection failed (no `DB_TEST_PASSWORD`), see gate 1b.

## Resume instructions

1. Read this file + playbook; `git status`, `git log --oneline -8`, compare with `origin/main` (local commits may be unpushed).
2. Owner files (`.claude/**`, `CLAUDE.md`, `.gitignore`, `AndroidManifest.xml`) are uncommitted in the tree — never discard or commit them without the owner.
3. Next action: nothing dependency-ready remains without owner input. Owner actions, in order:
   a. Push: `! git push origin main` (21 local commits).
   b. Dev DB: backup, then `php artisan migrate` (adds `2026_11_05_000001/000002` exercise categories, `2026_11_06_100001` user_achievements). Until then GET /exercises and achievements endpoints error on the dev DB. Then `php artisan exercises:import-catalog` (dry run) and `--apply`; `php artisan achievements:backfill` (dry run) and `--apply`.
   c. `DB_TEST_PASSWORD` in backend/.env + DB `one_more_rep_test` → PG integration suite (gate 1b).
   d. Product decision: multi-coach + separate workout/nutrition entitlements vs approved single-coach model → unblocks M7 and M6 nutrition.
   e. Commit the owner AndroidManifest change (INTERNET permission is required for release builds) and apply the proposed manifest diff from docs/release/ANDROID_RELEASE_CHECKLIST.md.
   f. Design sign-off items (M8), assets (icons, logo, splash), keystore, privacy policy, hosting/CI approvals (M12/M13).
   g. Approve a file-picker dependency for payment evidence upload (optional).
   h. Local dev: if Vite HMR or local pages are blocked by the CSP, set `SECURITY_CSP_MODE=off` (or `report-only`) in backend/.env.

## M12 production hardening (application code/config only)

Status: implemented, uncommitted. No hosting, vendor, CI or deployment changes; no migrations; no DB commands.

- Trusted proxies/hosts via TRUSTED_PROXIES / TRUSTED_HOSTS (default: trust none) in bootstrap/app.php; App\Support\TrustedNetworks.
- SecurityHeaders middleware on web + api: nosniff, Referrer-Policy, X-Frame-Options DENY, Permissions-Policy, COOP, HSTS (secure + production only), nonce-based CSP for Blade dashboards (SECURITY_CSP_MODE, config/security.php), Cache-Control no-store on authenticated API responses.
- Session cookie secure defaults to true in production; sanctum:prune-expired scheduled daily (SANCTUM_EXPIRATION default unchanged, 10080).
- php artisan app:production-check (read-only, non-zero on FAIL).
- Log audit: no log call references request bodies or secrets; guarded by a static test.
- Docs: docs/operations/PRODUCTION_READINESS.md, docs/operations/CI_PROPOSAL.md (owner approval required, not in .github/).
- Owner follow-ups: set TRUSTED_PROXIES at the host; verify CSP in a browser (try report-only first); decide on CI.

## M13 Android release readiness prep (2026-11-01)

- `mobile/android/app/build.gradle.kts`: release signing from gitignored `android/key.properties`; release builds fail fast with a clear message when it is missing (verified); R8 minify + shrinkResources + `proguard-rules.pro` enabled (not yet verified on a signed release); versionCode/Name from pubspec; applicationId `com.onemorerep.mobile` (owner to confirm final).
- `flutter build apk --debug` passes (on this Windows setup only with Kotlin incremental disabled via GRADLE_OPTS, see checklist).
- Checklist: `docs/release/ANDROID_RELEASE_CHECKLIST.md`. Manifest label/allowBackup/data-extraction diffs are proposed only (owner uncommitted manifest untouched).
- Owner/legal pending: upload keystore + key.properties, icon/splash assets, privacy policy, Data Safety review, Play Console setup, account-deletion flow.

M12 review fixes: trusted proxies/hosts now come from config/security.php via TrustProxiesFromConfig / TrustHostsFromConfig (env was not loaded when the kernel was built); production-check reads config and warns on `*`, empty TRUSTED_HOSTS and non-enforced CSP; no-store on all API and authenticated web responses; SecurityHeaders is global; configurable HSTS includeSubDomains and CSP report-uri; nonce-aware error views.

## Multi-coach entitlements, phase 1 (2026-11-02)

- Design: `docs/architecture/MULTI_COACH_ENTITLEMENTS.md` (hybrid H); owner decisions and D-1..D-6 in `docs/PRODUCT_DECISIONS_R1.md`.
- Migrations written, **NOT run on the dev DB** (owner approval needed): `2026_11_08_100001_allow_multiple_active_relationships_per_trainee` (drops the two one-active indexes, keeps the active-pair unique, adds UNIQUE(id, coach_id, trainee_id); guarded down) and `2026_11_08_100002_create_relationship_services_table` (NULL-safe pgsql CHECKs, partial uniques; down refuses when rows exist).
- Code: `CoachServiceAccess`, gates `coach-workout-access` / `coach-nutrition-access` / `coach-any-service-access`, middleware `coach.service`, `RelationshipService::grantService|revokeService|extendService`, admin API/web grant+revoke, trainee relationship services and `GET /trainee/coaches/{coach}/workspace`. Coach workout data limited to the coach's own programs (cardio, achievements, analytics included).
- Removed: I-8 (`CoachManagedTraineeException`, `createOwn` coach check, `coach_managed_trainee`), `DuplicateActiveRelationshipResolver`, `relationships:resolve-active-duplicates`, `hasActivePrimaryCoach`.
- New command (not run): `php artisan coaching:grandfather-services` (dry run) then `--apply --admin=<id> [--ends-at=YYYY-MM-DD]`. **Required after migrating and before/with deploy**, otherwise coaches lose access to existing trainees (access now needs an entitlement).
- Verification: `php artisan test --compact` 706/706 (SQLite), `vendor/bin/phpunit -c phpunit.integration.xml` 68/68 (PostgreSQL test DB), `vendor/bin/pint --test` pass.
- Open: mobile client does not yet use `services` / workspace; nutrition (M7) and paid service plans (D-5) pending; the old doc mentions of the removed command in P4/ERD/PROJECT_STATUS are historical.


## M7 Nutrition (backend complete, 2026-11-02; uncommitted)
- Migrations written, NOT run on the dev DB: `2026_11_09_100001`-`100004` (nutrition_plans with composite FK + NULL-safe CHECKs, plan_days, meals, items; soft deletes; partial uniques; guarded down()). Owner approval needed to run `php artisan migrate`.
- Code: `NutritionPlanService` (create/update header/replace tree/activate/deactivate/soft-delete, locking trainee then relationship/plan, entitlement re-checked under lock), `NutritionTotals` (one aggregated query), FormRequests, coach + trainee API, workspace nutrition section (`available|not_included`), coach web panel + builder, read-only admin audit view (`admin.nutrition_viewed` audited). Details: `docs/architecture/NUTRITION.md`.
- Decisions to confirm: trainee reads historical coach plans after the coach entitlement lapses (D-4); trainee DELETE of own plan stays open when expired (house rule: reads and deletes open); ending a relationship does not auto-deactivate that coach's plans; plan total = sum of day rows.
- Tests: `NutritionPlanTest`, `NutritionWebTest`, architecture test extended, `NutritionConstraintsTest` (PostgreSQL). `php artisan test --compact` 924/924; `vendor/bin/phpunit -c phpunit.integration.xml` 80/80; `vendor/bin/pint --test` pass.
- Workspace response changed: `nutrition` is now `{status: available|not_included, plans: []}` (was `coming_soon`); mobile does not consume it yet.
- M7 security-review fixes: `nutrition-writes` limiter on all write routes, size caps (300 items/plan, 20 live plans), re-link rule (coach sees only plans of the CURRENT live relationship), `decimal:0,2`, bulk item insert, proxy body-size note in PRODUCTION_READINESS.md. Tests: `NutritionHardeningTest`.

## Multi-coach entitlements, phase 2: paid service plans D-5 (2026-11-03, uncommitted)

- Migrations written, **NOT run on the dev DB** (owner approval needed): `2026_11_10_100001_add_service_to_subscription_plans`, `2026_11_10_100002_add_service_fields_to_payments` (**swaps `payments_one_open_per_user_plan` for two partial uniques; financial-table index change, add-new-then-drop-old, guarded down**), `2026_11_10_100003_add_redeemed_relationship_service_to_activation_codes`.
- Code: `RelationshipService::createPurchasedService|assertServicePurchasable` (lock chain trainee, coach, relationship, entitlements), `PaymentService` (relationship_id, approve guard), `ActivationCodeService::redeem` (entitlement branch, generic 422 kept), `SubscriptionService` guards (service plans never become subscriptions), plan service in admin API/web, `GET /trainee/coaches/{coach}/service-plans`, resources and admin web views show service and coach.
- Decision to confirm: delivery goes through the activation code (approve issues it, redeem creates the entitlement), following #13, rather than approval creating the entitlement directly. Per-coach pricing is NOT built (plans are global per service): open owner question.
- Tests: `ServicePlanPurchaseTest`, `Journeys/J14ServicePurchaseJourneyTest`, `Integration/ServicePurchaseConstraintsTest`; `RelationshipServicesConstraintsTest` rollback order adjusted. Docs: MULTI_COACH_ENTITLEMENTS 4a, PAYMENTS, ERD 5c, API_CONVENTIONS.
- Verification: `php artisan test --compact` 960/960; `vendor/bin/phpunit -c phpunit.integration.xml` 87/87; `vendor/bin/pint --test` pass.

## P2-B application security, correctness and performance (2026-11-04, uncommitted; P1 audit decisions)

- Security: S-M1 reference collisions accepted and flagged (computed flag, `#<hex>` suffix on the normalized copy, no schema change; approve needs `confirm_conflict` + `conflict_reason`); S-M2 per-account hourly login limiter and `auth.login_failed` audit; S-L1 web `coach-web-writes` and `schedule-generate` throttles; S-L2 web program page scope; S-L3 `GET /coach/trainees/{id}` identical 404 (instead of `coach.service:any`, see AUTHORIZATION.md); S-L4 numeric `Route::pattern`; S-L5 voided-receipt reissue needs `override_reason`; S-L6 scrubbed QueryException report, no mail recipient in logs, EXIF stripped from image evidence. Docs: PAYMENTS.md, AUTHORIZATION.md, API_CONVENTIONS.md.
- Correctness: Q-H2 cap on reactivation; Q-H3/H5 trainee-first lock order (schedule generate, session create/update, program assign/update), `attempts: 3` on the remaining transactions, 40P01/40001 render 409 `conflict_retry`; Q-M4 only `UniqueConstraintViolationException`; Q-M5 `ProfileService`; Q-L3 `DiscountService::create` validates under a locked user. Redeem ordering for the new PostgreSQL CHECK `activation_codes_redeemed_target_check`: lock the code row, create the target, ONE update sets `redeemed_at` and the target.
- Performance: `RequestMemo` (request scoped, `EnableRequestMemo` middleware) for `hasAccess/currentAccess` and `CoachServiceAccess`; duplicate program view check removed; eager loads; `Model::preventLazyLoading` on outside production (found and fixed `UserResource::whenLoaded` eager argument); `withCount` on coach dashboard/programs; PR recalculation uses SQL MAX plus a rounding-window candidate set; achievement facts use counts, nth-row lookups and a 260-week streak window; analytics bucket days in the trainee timezone.
- Validation and API: `integer|min:1` replaces `exists:` on session/program exercise and assignment ids; date, DOB, length and id bounds; one error shape `{message, code, errors?}`; `AuditLogResource` + pagination + filters on `/admin/audit-logs`; ISO-8601 via `App\Support\Iso`; verification email deferred; `POST /admin/relationship-services/{id}/extend`; dead code removed (Forgot/ResetPasswordRequest, `voucher` limiter, 11 unused relations).
- Skipped: Q-M15 summaries in lists (Flutter reads `program.days` from the workspace list for the assignment detail screen; only a cap of 50 assignments was added).
- Tests: `P2BSecurityTest` (16), `P2BCorrectnessTest` (11); `PaymentSubmissionTest`, `J10PaymentJourneyTest`, role/tenant tests adjusted for the contract changes; the PostgreSQL suite must be run by the main session.


## P5 independent workouts with manual exercises (2026-11-12, uncommitted, backend)

- Migration written, **NOT run on the dev DB** (main session applies): `2026_11_12_100001_add_custom_exercise_support` (exercises.archived_at, workout_day_exercises.notes, NULL-safe CHECKs, owner-name index).
- Code: `CustomExerciseService` (CRUD, inline resolve, quota 200 active / 500 total, name dedupe per trainee under the trainee row lock, retire-or-delete), `Trainee\CustomExerciseController`, `OwnProgramExerciseRules`, `WorkoutProgramService::prepareOwnDays|syncOwnDays|assertOwnExerciseAvailability`, `ExerciseService::visibleTo($user, $includeCustom)`, `ExercisePolicy::view` (owner), `ExerciseResource.is_custom|is_retired`, `custom-exercises` limiter, audit actions `custom_exercise.created|updated|deleted`.
- Behavior change: own programs may now have their days edited after sessions were logged (day rows kept by `day_number`; a day with schedule entries cannot be removed). Session edit keeps already-logged exercises valid after the plan dropped them. Test `test_days_cannot_be_replaced_after_logging...` renamed and inverted.
- Coach isolation: coach program writes still require `is_public` exercises; coach workout/PR/analytics views are scoped to coach-owned programs, so custom exercises never appear there.
- Tests: `CustomExerciseTest` (14 tests), `Integration/CustomExerciseFlowTest`; `SubscriptionEnforcementTest` lists updated.
- Docs: INDEPENDENT_WORKOUTS.md, API_CONVENTIONS, ERD.


## P7-P9 Spartan AI (2026-11-05, uncommitted, backend)

- Migrations written, **NOT run on the dev DB** (main session applies): `2026_11_13_100001_create_ai_tables`, `2026_11_13_100002_add_origin_to_workout_programs`.
- Code: `app/Services/AI/*` (providers Groq/Gemini/Ollama/Null, `DomainGuard` two layers, `OutputGuard`, `PromptManager`, parsers, `SpartanAssistant`, `ConversationService`, `PlanAdoptionService`), `Api\V1\Ai\*` controllers, `config/ai.php`, limiters `ai-messages` and `ai-conversations`, audit actions `ai.conversation_created|plan_adopted`.
- Edits to P5/M7 files (small): `WorkoutProgramService::createOwn(..., $origin)`, `WorkoutProgram.origin`, `NutritionPlan::scopeOwnedByTrainee` includes `ai`, `NutritionPlanService::createOwnFromAi`, trainee nutrition index/show include `ai`, admin nutrition filter.
- Owner decision 2026-11-04 recorded in PRODUCT_DECISIONS_R1.md (supersedes #16 "ai not creatable").
- Pending: `activated` middleware on the ai route group (TODO in routes/api.php).
- Owner to do: Groq account, Zero Data Retention, `AI_PROVIDER=groq` + `GROQ_API_KEY` in backend/.env (see SPARTAN_AI.md).
- Tests: `AiProviderTest`, `AiAssistantTest`, `AiAdoptionTest`, `Integration/AiConstraintsTest`.

## Registration, activation gate, coach pricing, performance history (2026-11-05, uncommitted, backend)

- Design: docs/architecture/ACTIVATION_AND_PROGRESS.md (implemented). Owner decisions G-K in PRODUCT_DECISIONS_R1.md.
- Migrations written, **NOT run on the dev DB** (main session applies after `dev:backup-database`): `2026_11_14_100001`..`100007`. **M8** `database/deferred_migrations/2026_11_14_100008_enforce_performance_snapshots_not_null.php` is separate and runs only after M6 code verification: `php artisan migrate --path=database/deferred_migrations`.
- `activated` middleware is on the `/trainee`, `/ai` groups and the gated shared routes (the AI group TODO is closed). Kill-switch `ACTIVATION_GATE_ENABLED`. (2026-11-05 update: all WhatsApp configuration and links were removed per owner decision L.)
- Owner steps: apply migrations (backup first); run `php artisan activation:grandfather --before=<rollout date>` (dry run first) for accounts created between M1 and go-live; run M8 after the code is verified.
- Tests: `ActivationGateTest`, `RegistrationTest`, `AdminActivationCodeTest`, `CoachPlanPricingTest`, `WorkoutSetRevisionTest`, `PerformanceProgressTest`, `Integration/ActivationProgressConstraintsTest`; `J13AuthorizationMatrixTest`, `AccountProvisioningTest`, `RelationshipServicesConstraintsTest` updated; `UserFactory` creates activated users by default.
- Pending (mobile): Flutter registration, activation and progress screens. Web admin pages exist for activation codes/requests/user activation/coach prices.

## Spartan AI nutrition: food database, engine, food log (2026-11-09, uncommitted, backend)

- Design: docs/architecture/FOOD_DATABASE.md (implemented). Owner directive: the AI never invents nutrition values; numbers come from the structured food database and the deterministic `NutritionEngine`; core food logging works with no AI.
- Migrations written, **NOT run on the dev DB** (main session applies after `dev:backup-database`): `2026_11_16_100001_create_foods_table` (also `CREATE EXTENSION IF NOT EXISTS pg_trgm` + GIN trigram indexes), `100002_create_food_aliases_table`, `100003_create_food_portions_table`, `100004_create_recipe_ingredients_table`, `100005_create_food_log_entries_table`. Additive, NULL-safe CHECKs, guarded `down()`. Nothing numeric is seeded.
- Code: `app/Services/Nutrition/Food/*` (`NutritionEngine`, `FoodSearch`, `FoodService`, `FoodLogService`, `FoodLogSummary`, `UsdaFoodImporter`), `App\Support\Text\FoodTextNormalizer`, models `Food|FoodAlias|FoodPortion|RecipeIngredient|FoodLogEntry`, `FoodPolicy`, API controllers `Directory\FoodController`, `Trainee\FoodLogController`, `Admin\FoodController`, web `Admin\AdminFoodController` + `resources/views/admin/foods/*`, command `foods:import-usda`, limiters `food-search|food-log-writes|food-admin-writes`, audit actions `food.*`, `food_log.*`, `food_catalog.imported`.
- Owner steps: apply migrations (backup first); download the USDA Foundation and SR Legacy CSVs (https://fdc.nal.usda.gov/download-datasets) into a local folder; dry run `php artisan foods:import-usda <path> --limit=50`, then `php artisan foods:import-usda <path> --apply`. Imported foods are unreviewed until an admin reviews them in `/admin/foods`.
- Behavior: food log POST/PATCH need `subscription.active:trainee` + `subscription.feature:nutrition`; GET and DELETE open. Summary targets: coach plan first (live relationship + live nutrition entitlement), else own/AI plan, else null.
- Tests: `FoodTextNormalizerTest`, `NutritionEngineTest`, `FoodImporterTest`, `FoodSearchTest`, `FoodLogTest`, `FoodAdminTest`, `Integration/FoodConstraintsTest`, `Integration/FoodLogFlowTest`.
- Pending: Flutter food search/log screens; AI text-to-food parsing (must only emit food id + amount, never numbers); Egyptian aliases/dataset from the owner.

## Autonomous completion mandate (started 2026-11-10; uncommitted)

Owner mandate: complete the remaining work without phase-by-phase approval. No commit or push; no production changes; no `.env` access; Foundation Foods is the only approved USDA dataset (no SR Legacy).

| # | Phase | Status |
|---|---|---|
| 1 | Flaky test `ServicePlanPurchaseTest::test_web_admin_pages_show_service_and_coach` | DONE. Cause: a random coach name with an apostrophe vs an unescaped HTML assertion. The dynamic name is now escaped with `e()`, and the test is pinned to "O'Keefe" so the case always runs. |
| 2 | Food search A+B: locale as preference, word matching, plurals, typos, processed penalty, cooking-state safety | DONE (see FOOD_DATABASE.md, AI_FOOD_PARSING.md) |
| 3 | Phase D infra: alias `status` pending/approved, provenance, importer `foods:import-aliases`, admin review (API and web); search uses pending and approved, auto-selection uses approved only | DONE; migration 2026_11_19_100001 applied to dev after backup `one_more_rep_20261110_161815_manual.dump` (SHA-256 8a0ed7ba…8d71). Security review: 1 Medium (candidate-window crowding) and 3 Low being fixed (3c). |
| 3c | Alias security fixes: approved-first matcher window, default status pending, `rejected` tombstones, CSV formula guard, `from_status` audit on re-approval | DONE; migrations 2026_11_19_100002 and 100003 applied after backup `one_more_rep_20261110_163234_manual.dump` (SHA-256 574b8a48…d500). Re-review PASS. |
| 4 | Phase D data: `backend/database/data/food_aliases_ar.csv` v1 (316 rows, 194 names, 197 foods; all FDC IDs verified against the catalog; every row justified; exclusions listed in the file header) | IMPORTED to dev as 316 **pending** (dry run 316 valid / 0 invalid; re-run 0 new). Owner/admin must review them at /admin/food-aliases before they drive auto-selection. |
| 5 | Business-rule audit (Super Admin-only coach creation and relationship termination, codes vs vouchers, expired access, invoice discount line, independent entitlements, no WhatsApp) | DONE: rules 1, 2, 4, 6, 7, 9 and 11 VERIFIED. Gaps queued as phase 5b. |
| 5b | Audit fixes: coach web renewal page (the banner links nowhere); coach workout program priority over adopted AI programs; tests for code-vs-discount cross-use and the admin receipt discount line; PostgreSQL concurrency test for discounts | DONE: coach web renewal (`/coach/subscription`: status, plans, payment submission for admin approval; coach activation codes remain trainee-only by design), coach workout priority (Flutter), code/discount separation tests, admin receipt discount-line test, PostgreSQL discount concurrency test. Security review PASS. |
| 6 | E2E: API stack + PostgreSQL test DB + real Ollama | DONE: `tests/Live/SpartanEndToEndLiveTest.php` PASSED (23 assertions, 56 s). Found and fixed a real defect: `foods:import-usda` failed with the default 128 MB CLI memory limit on the Foundation JSON; the command now raises its own limit to 512 MB. |
| 7 | Full QA (backend, PostgreSQL, Pint, Flutter analyze/test, debug APK) + security review of new changes | DONE: backend 1689/1689, PostgreSQL 216/216, Pint clean, `flutter analyze` clean, `flutter test` 720/720, debug APK builds; release APK stops only on the missing key.properties. |
| 8 | Final report (FINAL_RELEASE_REPORT update) | DONE (2026-11-10 section) |

**Blocked or owner-only (documented, safe behaviour in place):**
- Egyptian dishes (baladi bread, ful medames, koshari, taameya, gibna qareesh, molokhia): there's no licensed source with verified values. The NNI "Food Composition Tables for Egypt" (1996) needs to be obtained and its rights confirmed by the owner. Meanwhile these names are NOT aliased and search returns no wrong food.
- Cooked staples (cooked rice, boiled egg, grilled chicken): not in Foundation Foods. A second dataset (e.g. USDA FNDDS, also CC0) needs owner approval. Meanwhile the matcher refuses state substitution and asks the user.

**Resume:** check the phase table, then `git status`. Pending migrations must be backed up first (`php artisan dev:backup-database`), then migrated, then aliases imported with a dry run first (`php artisan foods:import-aliases database/data/food_aliases_ar.csv`) and `--apply`.

### Final release preparation round (2026-11-10, continued)

Target: FINAL RELEASE PREPARATION COMPLETE, with only signing credentials and the final signed APK build remaining.

| # | Task | Status |
|---|---|---|
| R1 | Alias review | DONE. Rule V1 decisions are in `backend/database/data/food_aliases_ar_review.csv` (165 names approved, 29 pending with reasons; generator `make_food_aliases_review.py`). The `foods:review-aliases` command was added and tested. Applied to the dev database after a verified backup (`one_more_rep_20261110_195653_manual.dump`, sha256 `b1bea0ca…e2ee`, 723 TOC entries), with reviewer = Super Admin id 3. The dry run matched expectations (275 to approve, 41 pending, 0 invalid, 0 not found). Result: **275 approved, 41 pending**, 275 `food.alias_approved` audit entries, review reasons appended to source_note. |
| R2 | FNDDS | PREPARED; the import itself is OWNER-GATED. The importer recognises the official file (or sniffs `SurveyFoods`). `--apply` refuses to run without `--approved-dataset=fndds` and a release. Mapping: kind dish, data_quality calculated, WWEIA category. Dry run on the real file: 5432 read, 5431 would be created, 1 skipped (no energy), 16,515 portions, ~606 MB peak memory, ~5 s. Nothing was imported. Before exposing these foods, check that API/admin validation accepts `calculated` for non-recipe foods. |
| R3 | Android release | DONE except signing. Label "One More Rep" (`@string/app_name`, kept in Latin script in both languages), allowBackup=false with data extraction rules, adaptive, monochrome and legacy icons, Android 12+ splash, `key.properties.example`, checklist updated. Debug build OK. Release APK and appbundle stop only at the missing key.properties. A release build signed with a throwaway key outside the repo (deleted afterwards) succeeded with R8, and its manifest was verified. |
| R4 | Production deployment runbook `docs/operations/DEPLOYMENT.md` | DONE (commands verified with `php artisan list`) |
| R5 | Physical-device test plan `docs/qa/DEVICE_TEST_PLAN.md` (no device connected) | DONE |
| R6 | Full test and build pass + Git change report | DONE. Pint clean; backend 1700/1700; PostgreSQL 217/217; flutter analyze clean; flutter test 720/720; builds as in R3. Report: `docs/release/GIT_CHANGE_REPORT.md`. Nothing committed. |

**Status: FINAL RELEASE PREPARATION COMPLETE. Only signing credentials and the final signed APK/AAB build remain.**

Owner-only items (not blocking the code):
1. Create the upload keystore and `android/key.properties`, then build the signed AAB (checklist section 14).
2. Approve FNDDS (or not) before `--approved-dataset=fndds --apply`.
3. Egyptian composition data (NNI) needs its data rights confirmed before any use.
4. Knowledge-base documents need approving (until then chat reports `no_approved_source`).
5. Run the physical-device test (`docs/qa/DEVICE_TEST_PLAN.md`).
6. Restore the `.env` deny rules in `.claude/settings.local.json`.
7. Review the 41 pending aliases at `/admin/food-aliases`.

### Android release-ready round (2026-11-10, continued)

Target: **FINAL ANDROID RELEASE READY: signed APK and AAB built, verified and ready for owner device testing.**

**Status: everything is done except the owner-only signing step.** The signing and verification pipeline is proven end to end with a throwaway key, which was deleted afterwards. The real signed APK and AAB need the owner's keystore. It was not generated, because the owner has not yet confirmed a secure storage location.

| # | Task | Status |
|---|---|---|
| S1 | Security | DONE. `.claude/settings.local.json` deny rules `Read(.env)` and `Read(.env.*)` are restored; the example exceptions are kept and the JSON is valid. `.env` was never read. The root `.gitignore` now ignores `key.properties`, `*.jks`, `*.keystore`, `*.p12` and `*.pfx` anywhere (owner file; additive lines only). `git check-ignore` confirms this, and that `*.example` files stay committable. No secret, keystore, dump or build output is tracked or untracked. |
| S2 | Android signing | PIPELINE DONE; the real key is OWNER-ONLY. See the breakdown after this table. |
| S3 | FNDDS `calculated` audit | DONE (no import). See the breakdown after this table. |
| S4 | Arabic aliases | VERIFIED, unchanged: 275 approved and 41 pending. There are 275 `food.alias_approved` audits, all with actor id 3 (active Super Admin) and `from_status: pending`. Every approved row has `reviewed_by` 3 and `reviewed_at`. No pending alias has a reviewer. All 41 pending aliases carry their review reason, and no note was appended twice. A re-run dry run reports `already approved 275, would approve 0, left pending 41` (idempotent). No status was changed. |
| S5 | Knowledge base | VERIFIED live. See the breakdown after this table. |
| S6 | QA | DONE. See the breakdown after this table. |
| S7 | Git review | DONE. See the breakdown after this table. |

**S2 Android signing:**
- **Gradle validation** (`build.gradle.kts`, values are never printed). A release build stops if:
  - `key.properties` is incomplete or still has placeholders;
  - `storeFile` does not exist;
  - the keystore is inside the repository.
- **Scripts** in `mobile/scripts/release/`:
  - `new-upload-keystore.ps1`: PKCS12 RSA-4096 key; secure password prompt passed to keytool through an environment variable; the folder must be absolute, outside the repo and free of 8.3 names and junctions; `key.properties` is locked to the owner before the secret is written; it writes the public pin `android/upload-cert.sha256`.
  - `build-release.ps1`: builds the APK and AAB (https URLs only), then verifies.
  - `verify-release.ps1`: checks the signatures (apksigner, jarsigner); exactly one signer; the same certificate in the APK and AAB; the pinned upload certificate is mandatory; package, version, SDK levels, not debuggable, label; and the SHA-256 of each artifact.
- **Proven on 2026-11-10 with a throwaway key** (outside the repo, deleted afterwards):
  - the APK (61.1 MB) and AAB (58.6 MB) built with R8;
  - the full verification passed with the correct pin;
  - it failed as expected with a wrong pin, with no pin, and for tampered APK and AAB copies;
  - it refused an in-repo keystore, placeholder `key.properties`, relative, 8.3 and `..` paths.
- **Cleanup:** all throwaway artifacts and Gradle copies were deleted; `android/key.properties` does not exist.
- **Security review** (security-reviewer, Opus): 2 Medium and 4 Low findings, all fixed and re-tested:
  - the pin is now mandatory;
  - jarsigner exit code and unsigned entries are checked;
  - exactly one signer is required;
  - path checks are hardened;
  - the ACL is set before the secret is written and its result is checked;
  - the password character set is restricted.
- **Two findings adjusted after testing:**
  - jarsigner `-strict` fails every Android upload key (self-signed by design), so non-strict is used, still requiring exit code 0 and every entry signed;
  - JDK 25 "native access" warnings are filtered out of the apksigner warning check.

**S3 FNDDS `calculated` audit** (models, resources, search, matcher, calculations, admin, Flutter). Four incompatibilities were found and fixed with tests:
1. **Admin web form.** It listed only measured and estimate, so editing an FNDDS food would silently relabel it `measured`. The form now offers `calculated` only for a calculated food.
2. **Admin API update.** It rejected `calculated`. It is now allowed only if the food is already calculated, and can never be newly assigned (create stays measured or estimate; recipes are still prohibited).
3. **Confidence.** A non-recipe calculated food (a generic survey dish) now gives log confidence `medium`; recipes stay `high`.
4. **Flutter badge.** It expected `verified`, `estimated` and `incomplete`, which the API never sends, so it showed the raw English token, even in Arabic. It now maps measured, estimate and calculated in English and Arabic, and never shows a raw token.

No change was needed in the other areas:
- Search and matcher: auto-selection needs exactly one exact or plain close match, so FNDDS dishes add candidates and caution and cannot displace a confident match.
- Calculations: the engine works on per-100 g values whatever the quality.
- Trainee requests: they prohibit `data_quality` and `confidence`.

New FNDDS dry run on the official file: 5432 read, 5431 would be created, 1 skipped (no energy), 16,515 portions. `--apply` is refused without approval. Database counts are identical before and after: foods 374, portions 381, aliases 316 (275 approved), log entries 0.

**S5 Knowledge base.** The new opt-in `tests/Live/KnowledgeWorkflowLiveTest.php` runs on the guarded PostgreSQL test database with a faked private disk and a synthetic fixture that is labelled as such. It passed with 24 assertions:
1. A draft source is created and then approved.
2. A document is uploaded (`pending_review`; nothing retrievable yet).
3. The document is approved, and the real indexing job runs with bge-m3, ending `indexed` with every chunk embedded.
4. Admin retrieval finds the chunk.
5. A trainee chats with qwen2.5:3b and gets `knowledge.used = true`; the sources come from the database with title and licence. The model did not write an `[S1]` marker, so `cited` was honestly false.
6. After the source is retired, the answer reports `no_approved_source` with no sources.

The first run hit a cold model-load timeout on CPU and got a clean 502, not an invented answer. The fix is documented in `DEPLOYMENT.md` (`OLLAMA_KEEP_ALIVE`, `AI_CLASSIFIER_TIMEOUT`). No real document was created, approved or cited.

**S6 QA.** Device cases are written in `docs/qa/DEVICE_TEST_PLAN.md` (22 cases, all marked UNTESTED: no device is connected).

| Check | Result |
|---|---|
| Pint | clean |
| Backend tests | 1703 / 1703 |
| PostgreSQL integration | 217 / 217 |
| flutter analyze | clean |
| flutter test | 722 / 722 |
| Debug APK | builds |
| Release build without a key | stops only at `key.properties` |
| Live knowledge workflow test | passed |

**S7 Git review.** 801 working-tree entries; tracked diff 403 files, +29,777 / −6,449. Nothing was committed, pushed, reset, stashed or cleaned.
- `mobile/android/gradle.properties` adds `kotlin.compiler.execution.strategy=in-process`. It is a Windows Kotlin-daemon workaround, safe on any OS, and is recommended to keep.
- `mobile/Complete_World_Workout_Exercises.xlsx` (11.7 KB, untracked, owner file, left untouched) is the cited source of `backend/database/data/exercise_catalog.json`. Committing it is recommended for provenance, but that is the owner's call.

**Owner-only actions remaining:**
1. **Signing.** Choose a secure keystore folder outside the repo, then run:
   - `scripts\release\new-upload-keystore.ps1 -KeystoreDir "<folder>"`
   - `scripts\release\build-release.ps1 -ApiBaseUrl https://<api>/api/v1 -TermsUrl ... -PrivacyUrl ...`

   Back up the `.jks` and its password, and commit `android/upload-cert.sha256`.
2. **Device acceptance.** Run `docs/qa/DEVICE_TEST_PLAN.md` on an Android 13+ phone and an Android 10–12 phone.
3. **Approvals.** FNDDS import approval, NNI data rights, real knowledge documents with confirmed rights, and the 41 pending aliases.
4. **Publication.** Explicit publication approval before any Play upload.

### Full-system QA and marketing round (2026-11-11)
- **Emulator QA:** QA trainee user 8 was activated through the real Super Admin workflow (code 6, temporary token revoked). 18 defects found: 16 fixed with regression tests, D14 and D15 open (Low). Details in `docs/qa/full-system/DEFECT_REGISTER.md`.
- **Tests:**

  | Suite | Result |
  |---|---|
  | Backend | 1709/1709 |
  | PostgreSQL integration | 217/217 |
  | Flutter | 743/743 |
  | Analyze, Pint | clean |
  | API routes covered by tests | 210/210 |

- **Real Ollama:** verified in English and Arabic. AI plan generation is BLOCKED by CPU throughput (7.3 tok/s); details in `docs/qa/full-system/AI_INTEGRATION_REPORT.md`.
- **Marketing:** three videos in `docs/qa/marketing-presentation/final/`, editable FFmpeg pipeline in `source/compositing/`, QC in `reports/VIDEO_QA_REPORT.md`.
- **Owner actions:** see `docs/qa/SESSION_CHECKPOINT.md`.