# Release QA plan (M14 prep)

Scope: end-to-end API journeys (automated, SQLite in-memory), manual device and dashboard QA, PostgreSQL verification and a defect log. Nothing here touches the dev or production database unless the owner runs the PostgreSQL steps.

## 1. Automated API journeys

All journeys use HTTP only (`/api/v1/*`), the way real clients do: admin setup goes through the admin API, the admin and key actors authenticate with `POST /api/v1/auth/login` (Sanctum bearer tokens) or `Sanctum::actingAs`. Fixtures that have no HTTP surface (verifying invited e-mail addresses, creating a plain user) are the only direct writes. Time is pinned to 2026-11-04 12:00 UTC.

Run: `php artisan test --compact tests/Feature/Journeys` (from `backend/`). Helpers: `backend/tests/Concerns/JourneyHelpers.php`, base class `backend/tests/Feature/Journeys/JourneyTestCase.php`.

| # | Journey | Test class (`backend/tests/Feature/Journeys/`) | Covers |
|---|---------|----------------------------------------------|--------|
| 1 | Super admin | `J01SuperAdminJourneyTest` | create coach and trainee, assign relationship, grant workout and nutrition services with reason, create plan, grant subscription, audit log browsing, cannot act as own coach, non-admins refused |
| 2 | Coach | `J02CoachJourneyTest` | build program from catalog, assign, generate schedule, read sessions, PRs, analytics (adherence), achievements; expired coach reads but cannot write (`subscription_expired`) |
| 3 | Trainee without coach | `J03IndependentTraineeJourneyTest` | own program, sessions with idempotent `client_session_id`, PRs, achievements, analytics; no coach can see anything |
| 4 | Trainee with one coach | `J04TraineeWithOneCoachJourneyTest` | assigned and own programs coexist; coach sees only coach-program data |
| 5 | Trainee with multiple coaches | `J05TraineeWithMultipleCoachesJourneyTest` | coach A and B isolated for programs, sessions, PRs, schedule, analytics, cardio, achievements; per-coach workspace; ending one link leaves the other |
| 6 | Workout-only entitlement | `J06WorkoutOnlyEntitlementJourneyTest` | workout endpoints OK; nutrition endpoints 403 |
| 7 | Nutrition-only entitlement | `J07NutritionOnlyEntitlementJourneyTest` | every workout endpoint 403, measurements readable (D-3), cannot assign workout program; nutrition OK |
| 8 | Combined entitlement | `J08CombinedEntitlementJourneyTest` | both services open; entitlement never leaks to another trainee or coach |
| 9 | Expiry | `J09ExpiryJourneyTest` | trainee and coach subscription boundary (reads open, writes `subscription_expired`), renewal by payment plus code, service entitlement expiry and revocation, trainee keeps assigned programs (D-4) |
| 10 | Payments | `J10PaymentJourneyTest` | submit, approve (receipt with lines, code, subscription starts on redemption), reject (no subscription or receipt), duplicate reference blocked, cross-user isolation |
| 11 | Activation code | `J11ActivationCodeJourneyTest` | issued on approval, redeemed once, reuse, wrong user, coach, unknown and malformed codes get the same generic 422; revoke and reissue |
| 12 | Historical records | `J12HistoricalRecordsJourneyTest` | soft-deleted sessions excluded from lists, analytics, PRs (trainee and coach); program tree edits refused once history exists; ended relationship keeps trainee history and removes coach access |
| 13 | Authorization matrix | `J13AuthorizationMatrixTest` | every `api/v1` route from `Route::getRoutes()` x guest, trainee, coach, coach without service, super admin; no 5xx, guests 401, role-forbidden 403/404, service-gated routes 403 for a coach without the service. A route whose prefix is missing from the `EXPECTATIONS` map fails `test_every_route_has_an_expectation`, so new endpoints must be classified |

Nutrition assertions in journeys 6 to 8 discover `GET api/v1/coach/trainees/{trainee}/nutrition*` routes from the router. If none exists the test is marked incomplete, not passed.

Re-run the journeys after any change to routes, policies, middleware, subscriptions, entitlements or payments.

## 2. Manual QA: Flutter app on a device

Devices: one low-end Android phone, one recent Android phone, one iOS device if available. Build: release (`docs/release/ANDROID_RELEASE_CHECKLIST.md`) pointed at a staging API with seeded journey accounts (admin, two coaches, trainees in each state of journeys 3 to 9).

Per account state (no coach, one coach, two coaches, workout-only, nutrition-only, combined, expired trainee):

- [ ] Login, logout, logout-all, wrong password message, session survives app restart, token revoked server side returns to login.
- [ ] Locale: English LTR and Arabic RTL. Switch at runtime; layouts mirror, numerals and dates correct, no clipped or overflowing text, icons that imply direction are mirrored.
- [ ] Theme: dark-first, contrast on all text, tokens only (no off-brand colors), large font scale (200 percent) still usable.
- [ ] Reduced motion (OS setting): no looping or parallax animation, transitions become instant or fades, progress still understandable.
- [ ] Offline (online-only release, decision 2026-11-18, QA-1117-09): opening the app with no network shows the clear "Connection Lost" state with Retry; losing the connection mid-workout shows the same state without losing the open workout; unsent sets survive an app kill ("Restore unsent workout?"); after reconnect exactly one session is created (idempotent `client_session_id`) and a retry after timeout never duplicates. Logging while offline is out of scope for this release.
- [ ] Flaky network (airplane toggle during a POST): no duplicate session, no lost set, readable error.
- [ ] Own programs: create from catalog, edit, delete, start a session, log sets and cardio, finish, see PRs and achievements.
- [ ] Coach programs: assigned program shown in that coach's workspace only; two coaches show two separate workspaces; own programs stay separate.
- [ ] Service state: workout-only shows no nutrition coaching; nutrition-only shows no workout coaching; nutrition shows plans from the right coach.
- [ ] Expired trainee: reads and history work, writes show the renewal path (payment or activation code), no crash.
- [ ] Payment: submit manual payment with reference, see pending state, receipt after admin approval, rejection reason shown, duplicate reference message, activation code redemption (valid, reused, wrong: same generic error).
- [ ] Accessibility: TalkBack or VoiceOver labels on all actionable elements, touch targets at least 48 dp, focus order.
- [ ] Permissions and privacy: no data from another user after account switch on the same device, no tokens or codes in logs or screenshots, app background snapshot hides sensitive screens if implemented.
- [ ] Performance: cold start, history list with 200 plus sessions scrolls smoothly, no jank on low-end device.

## 3. Manual QA: web dashboards (coach and super admin)

Browsers: current Chrome, Firefox, Safari (or WebKit), plus a mobile viewport. Languages: English and Arabic.

- [ ] Login, logout, password reset, forced password change on invite, session expiry, CSRF failure page.
- [ ] RTL: Arabic mirrors navigation, tables, forms, breadcrumbs and pagination; mixed-direction strings (emails, codes, numbers) render correctly.
- [ ] Reduced motion (`prefers-reduced-motion`): no non-essential animation; focus and state changes remain visible.
- [ ] Keyboard only: tab order, visible focus, skip link, dialogs trap and restore focus; screen reader landmarks and form labels.
- [ ] Content-Security-Policy: no console CSP violations on any page (`ViewCspGuardTest` covers templates; confirm in browser).
- [ ] Offline or server down: clear error state, no half-submitted forms, double-submit protection on payment approve and reject.
- [ ] Coach: roster shows only own trainees with held services; workout panels hidden without the workout service; nutrition panels hidden without the nutrition service; another coach's data never visible; expired coach subscription shows read-only state.
- [ ] Super admin: user creation and invite, relationships (assign, end), services (grant, revoke with reason), plans, subscription grant and cancel, payments (approve with exact amount, reject with reason, duplicate approve shows 409 message), receipts (void keeps record), activation codes (revoke, reissue), exercise library and requests, audit log. Every destructive action asks for a reason where required.
- [ ] Responsive: 360 px, 768 px, 1280 px; tables scroll or collapse without breaking layout.
- [ ] Nutrition (M7): plan create and edit by coach and by trainee, per-coach separation, items and totals, deactivate and delete preserve history.

## 4. PostgreSQL verification (owner-run; never against dev or production data)

SQLite in-memory is the default test target and cannot prove PostgreSQL-only guarantees (partial unique indexes, CHECK constraints, composite foreign keys, triggers). Use a disposable local database named `one_more_rep_test` and the dedicated `pgsql_testing` connection (see `backend/phpunit.integration.xml`). All steps below need explicit owner approval before they are run.

1. Back up first if the target contains anything of value: `pg_dump` of the database to a file outside the repository. Do not point at dev or production.
2. Create or reuse an empty `one_more_rep_test` database. Set `DB_TEST_*` through the shell environment, not committed files.
3. Run the integration suite: `vendor/bin/phpunit -c phpunit.integration.xml`. Do not use `php artisan test --configuration=phpunit.integration.xml`: the artisan wrapper always appends its own `--configuration=phpunit.xml`, PHPUnit warns "Option --configuration cannot be used more than once" and exits 1 even when every test passes (QA-1117-08). It migrates the test database and exercises constraints (`backend/tests/Integration/DatabaseConstraintsTest.php`).
4. Read-only violation queries before applying new migrations to a database with real data: see `docs/database/CHECK_CONSTRAINT_NULL_FIX.md` and the rollout section of `docs/architecture/MULTI_COACH_ENTITLEMENTS.md`. Expect zero rows.
5. For migrations pending approval (multi-coach indexes, `relationship_services`, nutrition): review `php artisan migrate --pretend` output, then apply on a copy first.
6. Re-run the journeys against PostgreSQL: set `DB_CONNECTION=pgsql_testing` and the `DB_TEST_*` variables for a single run of `php artisan test tests/Feature/Journeys`. `FeatureTestCase` refuses non-SQLite connections by design (`TestDatabaseGuard`), so this needs an approved, deliberate override or a dedicated integration variant of the journeys.
7. Confirm in `psql` (read-only): two active coaches for one trainee allowed; duplicate active pair rejected; at most one open-ended entitlement per relationship and service; CHECK constraints reject malformed entitlement, payment and subscription rows; receipts and receipt lines cannot be updated or deleted.
8. Record results and any deviation in the defect log below.

## 5. Defect log

Severity: S1 blocks release (security, data loss, money), S2 major, S3 minor, S4 cosmetic. Journey tests that expose a defect are tagged `@group known-defect` and report as incomplete until fixed.

| ID | Date | Area | Severity | Summary and repro | Test | Status | Owner |
|----|------|------|----------|-------------------|------|--------|-------|
| D-1 | 2026-11-02 | Authorization, `routes/api.php` coach routes with a child id | S3 | A coach linked to a trainee without the service gets 403 for an existing child id and 404 for a missing one on `coach/trainees/{trainee}/workouts/{session}`, `cardio/{cardio}`, `progress/{measurement}` and `schedule/{entry}/cancel`. Route model binding runs before the `coach.service` middleware, so session, cardio, measurement and entry ids can be probed for existence. Contradicts the "identical response" rule in `docs/architecture/MULTI_COACH_ENTITLEMENTS.md`. Repro: coach with no service, `GET /api/v1/coach/trainees/{id}/workouts/{existing}` is 403, `.../workouts/999999` is 404. | `J13AuthorizationMatrixTest::test_known_defect_d1_child_id_existence_is_not_revealed_to_coach_without_service` | Open | unassigned |
| QA-1117-01 | 2026-11-17 | Accessibility, `mobile/lib/components/segmented_control.dart` | S2 | Segments were announced as buttons but had no semantic tap action (`excludeSemantics` dropped the InkWell's), so TalkBack/VoiceOver users could not switch language or the With a Coach / Independent workspace. uiautomator showed `click=false`. | `test/segmented_control_semantics_test.dart` (fails without the fix) | Fixed, verified on emulator | QA run |
| QA-1117-02 | 2026-11-17 | Accessibility, password fields (sign-in, register, delete account) | S3 | Show/hide password `IconButton`s had no tooltip, so screen readers announced an unlabeled button. Now a shared `PasswordVisibilityToggle` with localized EN/AR tooltip. | `test/password_visibility_toggle_test.dart` | Fixed | QA run |
| QA-1117-03 | 2026-11-17 | Web dashboards, timestamps | S3 | Coach and admin Blade views render timestamps in `app.timezone` (UTC) with no zone label. A session logged at 15:56 PST showed as "11:56 PM" to a coach whose profile timezone is Africa/Cairo (expected 1:56 AM next day). Stored instants are correct (`2026-11-17T23:56:49Z`). Needs a product decision: render in the viewer's timezone or label UTC. Decision 2026-11-18: keep UTC for now, documented in `docs/architecture/COACH_DASHBOARD.md` ("Timestamps: UTC"); no behaviour change without approval. | n/a | Documented (UTC); change awaits approval | owner |
| QA-1117-04 | 2026-11-17 | Mobile, workout session timing, `mobile/lib/features/train/session_log_screen.dart` | S3 | `started_at` was set to `DateTime.now()` at save time, so it always equalled `completed_at` and workout duration was lost (reproduced twice on the emulator: sessions 8 and 9). Now recorded when the session screen opens, persisted in the local draft (optional `started_at` key, legacy drafts still decode) and kept on restore; clamped to the save time if the clock moved backwards. Verified on emulator: session 10 has a 77 s duration. | `test/network_resilience_test.dart`: "started_at is when the workout opened and survives restore" (fails without the fix), "draft encodes started_at and still decodes legacy drafts" | Fixed, verified on emulator | QA run |
| QA-1117-05 | 2026-11-17 | Hosting, response headers | S4 | `X-Powered-By: PHP/x.y.z` is exposed. Set `expose_php=Off` in production `php.ini` (or strip at the web server). Requirement and verification documented in `docs/operations/PRODUCTION_READINESS.md` ("PHP runtime", deploy checklist step 6); production configuration not changed by QA. | n/a | Documented; owner applies on host | owner |
| QA-1117-06 | 2026-11-17 | Mobile copy | S4 | Settings: "NOTIFICATIONS" row is all caps while sibling rows use sentence case; "Legal" section header is not uppercase like "ACCOUNT"/"LANGUAGE". | none | Open | unassigned |
| QA-1117-08 | 2026-11-17 | Docs, section 4 step 3 of this plan | S3 | `php artisan test --configuration=phpunit.integration.xml` exits 1 although all 224 tests pass: the artisan wrapper (Collision `TestCommand`) always appends `--configuration=phpunit.xml`, PHPUnit prints "Option --configuration cannot be used more than once" and returns 1. `laravel/pao` hid the warning in agent sessions. Reproduced: artisan form exit 1, `vendor/bin/phpunit -c phpunit.integration.xml` exit 0, same 224 tests and 1486 assertions. | n/a (doc) | Fixed (step 3 now uses `vendor/bin/phpunit -c`) | QA run |
| QA-1117-09 | 2026-11-17 | Mobile, offline mode vs section 2 of this plan | S2 | Section 2 expects "log a session offline ... queue survives app kill". The app instead uses a deliberate global `ConnectionGate`: with no backend every screen (including an open workout) is replaced by "Connection Lost"; state is kept underneath and returns on reconnect, and unsent sets persist in the local draft (restore offered after an app kill). No set can be logged while offline. Decision 2026-11-18: the app stays online-only for this release; no offline sync. Verified: an interrupted workout is preserved (state kept under the gate, unsent sets restored after an app kill, one session after reconnect) and the user sees a clear "Connection Lost" state with Retry. Section 2 amended. | n/a | Accepted (online-only for this release) | owner |
| QA-1117-10 | 2026-11-17 | Mobile copy, Connection Lost screen | S4 | The screen repeats the same advice three times ("Check your internet connection and try again." / "No internet connection. Turn on Wi-Fi or mobile data." / "Check your Wi-Fi or mobile data."). | none | Open | unassigned |
| QA-1117-11 | 2026-11-17 | QA environment, Android emulator 37.2.13 on Intel UHD 620 | env | `qemu-system-x86_64` crashed four times (0xc0000005) while the app rendered with the default software renderer (SwiftShader / lavapipe; host Vulkan unsupported). Stable with launch flags `-gpu host -feature -Vulkan` (no AVD config change). Not an app defect. | n/a | Workaround | owner |
| QA-1117-07 | 2026-11-17 | Dev tooling, `LocalProvisioningGuard` | S3 | Provisioning guard checks loopback host and database name but not port, so a loopback SSH tunnel to a remote database named `one_more_rep` would pass (pre-existing in `dev:provision-test-accounts`). Fixed 2026-11-18: the guard now also requires an explicit port in `DEV_PROVISION_PORTS` (default `5432`, `config/dev.php`, `.env.example`); a missing or unlisted port is refused for both provisioning commands. `dev:backup-database` only reads `allowed_hosts` and is unchanged. | `DevProvisionTestAccountsCommandTest::test_refuses_loopback_host_on_unlisted_or_missing_port`, `DevProvisionQaAccountsCommandTest::test_refuses_unlisted_database` (fail without the fix) | Fixed | QA run |
| | | | | | | | |

### Remediation 2026-11-18 (after QA-20261118-0215)

| ID | Date | Area | Severity | Summary | Test | Status | Owner |
|----|------|------|----------|---------|------|--------|-------|
| P2-01 | 2026-11-18 | Authorization, `bootstrap/app.php` | S2 | Role gate ran after route-model binding: wrong-role callers got 403 for existing and 404 for missing child ids. Role now runs before binding. | `RoleGateBeforeBindingTest` | Fixed | QA run |
| P3-05 | 2026-11-18 | Authorization, `bootstrap/app.php` | S3 | coach.service ran before active/verified/role (generic 403 instead of `account_disabled` / unverified). Registration reordered. | `RoleGateBeforeBindingTest` | Fixed | QA run |
| P3-01 | 2026-11-18 | `config/cors.php` | S3 | CORS allowed every origin. Now an explicit allow-list (`CORS_ALLOWED_ORIGINS`); production check fails on `*`. | `CorsConfigurationTest`, `ProductionHardeningTest` | Fixed | QA run |
| D-1 | 2026-11-18 | Authorization | S3 | Tested: identical 403 for existing and missing ids on the workouts and progress child routes (progress route fixed in the r1118 run). Cardio and schedule child routes use the same `coach.service`-before-binding order (code review, not separately tested). | J13, `RoleGateBeforeBindingTest` | Fixed | QA run |

Details: `docs/qa/full-system/POST_QA_REMEDIATION_REPORT.md`, `docs/qa/full-system/DEFECT_REMEDIATION_PLAN.md`.
