# Execution State — One More Rep Release 1.0

Continuation record per playbook §12-E. Verify against Git before trusting.

- **Last updated:** 2026-11-01 (state re-verified against Git and the dev DB)
- **Branch:** `main` · **Remote:** `origin` (GitHub, private per owner)
- **Push status (verified):** `origin/main` = `2467b19` (M9). Local commits after it are unpushed (`git rev-list --count origin/main..main`). Push from this tool is denied by permission settings; owner pushes manually.
- **Dev DB (verified 2026-11-01, read-only `migrate:status`):** all 43 migrations Ran, including M5 `2026_11_04_*`. Owner backup after migration: `D:\FitnessApp-backups\one_more_rep_pre_provision.dump`.
- **Test accounts (verified):** `php artisan dev:provision-test-accounts --keep-passwords` reported all three accounts already present ("Updated", passwords unchanged, relationship and subscriptions already in place). Real login with the owner's passwords is NOT verified by Claude (passwords are only known to the owner).
- **Current phase:** owner-gated. All dependency-ready implementation through M13 prep is committed (HEAD `d45a1a2`, 21 commits ahead of `origin/main`). Remaining work needs owner input (see "Owner actions" below).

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
