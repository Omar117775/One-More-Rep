# One More Rep: complete release gap analysis

**Date:** 2026-11-14
**Type:** audit only. No code, configuration, data or Git state was changed. Nothing was committed, pushed, deployed, published, imported or uploaded. `.env` was not read, and no secrets appear in this document.
**Repository state:** branch `main` at `7360a85`. **830 uncommitted working-tree entries**, and 22 local commits not on `origin/main` (local view).
**Companion documents:**
- [`RELEASE_BLOCKERS.md`](RELEASE_BLOCKERS.md): P0/P1 items only;
- [`RELEASE_ROADMAP.md`](RELEASE_ROADMAP.md): phased plan with estimates;
- [`FINAL_COMPREHENSIVE_PROJECT_REPORT.md`](FINAL_COMPREHENSIVE_PROJECT_REPORT.md): status on 2026-11-12; this audit builds on it and re-checks its claims.

## Evidence conventions
| Label | Meaning |
|---|---|
| **Impl** | Code exists in the repository (inspected in this audit) |
| **Auto** | Automated tests passed. The last full run was on **2026-11-12**. This audit confirmed that no file under `backend/app`, `backend/routes`, `backend/config`, `backend/database`, `backend/tests`, `mobile/lib`, `mobile/test`, `mobile/android/app/src` or `mobile/pubspec.yaml` has changed since then, so the results still apply to the current code. The suites were not re-run, because nothing changed |
| **Emu** | Exercised on the Android emulator (API 35, Pixel 7 profile). Dates: 2026-11-11 for historical runs, 2026-11-12 for the latest cycle |
| **Real** | Verified on a physical phone. **Nothing in the project has reached this level** |
| **Not run** | Never executed by anyone |

**Commands executed in this audit (2026-11-14):**
- `php artisan route:list --json`: 213 API and 124 web routes;
- `composer audit`: 8 advisories;
- `flutter pub outdated`: no direct dependency is out of date; 11 transitive packages are locked to older versions;
- `git status`: 830 entries;
- `git rev-list origin/main..main`: 22 commits;
- targeted source greps, each cited where used;
- web look-ups of the current Google Play policy pages (sources at the end).

---

## 1. Executive summary

**What is genuinely complete.** The core trainee product runs end to end against the local backend on the emulator:
- registration, verification, sign-in, activation and codes;
- programs, sessions and rest timer;
- cardio, progress and schedule;
- nutrition and food logging;
- Spartan AI chat and meal parsing with a real local model.

The automated evidence (2026-11-12) is strong:

| Suite | Result |
|---|---|
| Flutter | 783 / 783 passed |
| Backend | 1,753 / 1,753 passed (16,514 assertions) |
| PostgreSQL integration | 220 / 220 passed |
| Live AI plan generation | 1 / 1 passed |
| QA defects | 21 / 21 fixed |
| API routes referenced by tests | 213 / 213 |

**What this audit found that earlier reports did not:**
1. **Account deletion does not exist** (P0 for Google Play).
   - There is no API route, Flutter screen or web page that deletes an account or its data. A grep for deletion, erasure or anonymization found nothing in `backend/app`, `backend/routes` or `mobile/lib`.
   - The admin "disable" switch exists (`Web/Admin/AdminDashboardController.php` `revokeAccess`, `EnsureUserIsActive`). Google Play explicitly says that deactivating or freezing an account does **not** count as deletion.
   - Play requires an in-app deletion path **and** a web link for any app that lets users create accounts.
2. **The payment model may conflict with the Google Play Payments policy** (P0; owner and legal decision).
   - The app sells platform subscriptions that unlock in-app digital features (workout, nutrition, AI). The in-app screen `mobile/lib/features/subscriptions/payments_screen.dart` (default method `vodafoneCash`) lets the user submit a manual Vodafone Cash payment for a plan.
   - Play's policy lists fitness subscriptions among the purchases that must use Google Play Billing.
   - The exemption for live 1:1 services between two individuals (for example a personal trainer) may cover coach services. It does not obviously cover the platform subscription.
   - Egypt does not appear in the alternative-billing country lists found.
   - This is not something Claude may decide or change: it is an authoritative business rule. It is flagged as a conflict to resolve before submission.
3. **The privacy policy is reachable only from the registration screen** (`register_screen.dart:371-375`). Signed-in users have no link. Play's User Data policy requires the privacy policy inside the app as well as in the listing.
4. **Dependency advisories.** `composer audit` reports 8:
   - `symfony/mime`: medium, email header injection;
   - `laravel/framework`: low;
   - 6 unrated in `symfony/http-foundation`, `http-kernel` and `routing`. One concerns the `private_ranges` trusted-proxies shortcut, which matters only if `TRUSTED_PROXIES` is set to it.

   Patched versions exist. The Flutter dependencies have no advisories reported by the tooling, which has no vulnerability database for Dart.
5. **New personal Play developer accounts** must run a closed test with **at least 12 testers opted in for 14 consecutive days** before production access. That adds at least 2–3 weeks of calendar time, whatever the engineering effort.
6. Play requires the **Health apps declaration** for every app, and an app description disclaimer that it is not a medical device for non-medical health apps. Neither exists yet. There is no Play Console evidence at all.

**What remains unverified** (unchanged since 2026-11-12):
- nothing tested on a real phone (0 / 27 checklist items);
- the coach, payment-submission, admin-approval, receipt and expired-subscription journeys never run on any device;
- the coach and Super Admin web dashboards never QA'd in a browser;
- no signed build;
- no production infrastructure;
- no load test, penetration test, backup drill, CI or monitoring.

**Gap register size:** 62 items: **P0 15, P1 22, P2 15, P3 10** (section 9).

### Three assessments (section 11)
| Area | Status |
|---|---|
| Application functionality | **PARTIALLY READY** |
| Production infrastructure | **NOT READY** |
| Google Play release | **NOT READY** |

**Can it be released today? No.** Even with every engineering item finished, Play's mandatory 14-day closed test for a new personal account means the first production release is at least about 3 weeks away from the day signing, hosting and the legal URLs exist.

---

## 2. Application functionality audit

Status codes:
- **✔E**: emulator-verified;
- **✔A**: automated tests only;
- **Impl**: code only;
- **✘**: missing;
- **B**: blocked.

No row is Real-verified.

### A. Authentication and accounts
| Feature | Status | Evidence | Gap |
|---|---|---|---|
| Registration and validation, consent | ✔E (2026-11-11) | `RegistrationService`, `register_screen.dart`, `activation_gate_test` | Email existence is disclosed (L4, accepted). Timezone defaults to UTC (O4) |
| Email verification (signed link) | ✔E via the dev **log** mailer (2026-11-11) | `EmailVerificationController`, route `verification.verify` | **No production mail transport** (`MAIL_MAILER=log` in `.env.example`) |
| Login / logout / logout-all | ✔E | `routes/api.php:88-100` | — |
| Password reset: request | ✔E (2026-11-12, D21 fixed) | `auth_gate_routes_test` | — |
| Password reset: completion with the link | ✔A only | `PasswordResetService` | Never completed on a device |
| Session persistence (secure storage, 10 s keystore budget) | ✔E (2026-11-11) | D7 | Real-device keystore behaviour untested (P1–P8) |
| Token expiry | Impl ✔A | `config/sanctum.php:53`: `SANCTUM_EXPIRATION` defaults to 10,080 min (7 days); `sanctum:prune-expired` runs daily (`routes/console.php:28`) | — |
| Account management (profile view and edit) | ✔E | `/profile` GET/PATCH | No in-app email or password change while signed in (only reset) |
| Role-based access | ✔A (J13 matrix) | `EnsureUserIsActive`, role middleware | — |
| Account suspension | Impl ✔A. **Web only**: admin enable/disable revokes tokens and sessions (`AdminDashboardController::revokeAccess`); login refuses inactive accounts (`LoginService.php:71`) | No API route to suspend (the admin API has only `/users` GET/POST) | No browser QA |
| **Account deletion** (user and admin) | **✘ Missing** | no route, screen or service | **P0** (Play account-deletion policy; privacy) |
| Unauthorized access handling | ✔A ✔E (401: single sign-out) | D21, `release_foundation_test` | — |

### B. Trainee application
| Feature | Status | Gap |
|---|---|---|
| Dashboard (home) | ✔E | — |
| Profile, settings, language persistence | ✔E (D19 2026-11-12) | No privacy or terms link in settings (P0) |
| Coach relationship (trainee view) | ✔E only for the "No coach assigned" empty state | Assigned-coach states never seen on a device (B: fixtures) |
| Workout programs, builder, detail editing | ✔E (2026-11-12) | — |
| Exercise catalog and details | ✔E. **Guidance empty** ("pending coach review", O6) | Content import not approved (`DATA_IMPORT_REVIEW_2026-11-12.md`) |
| Custom exercises | ✔E (D20 fixed 2026-11-12) | — |
| Workout execution, rest timer | ✔E | In the background the alert fires only on resume (L2). Doze untested |
| Cardio | ✔E | — |
| Weight and progress (dated records) | ✔E | — |
| Workout history, records, performance | ✔E | No previous-session hints (L3) |
| Schedule, rest days | ✔E | — |
| Nutrition dashboard, targets from the active plan | ✔E | — |
| Food search EN/AR | ✔E (Arabic via the API; adb cannot type Arabic) | **`name_ar` is empty for catalog foods**, so the Arabic UI shows English food names (O5) |
| Food logging, daily calories and macros | ✔E | — |
| AI Coach (Spartan) | Chat ✔E with the real model; meal parse ✔E. Async plan flow: **✔A only** (dev DB lacks the table) | Section 2G |
| Subscription status, code activation | ✔E (2026-11-11/12) | — |
| Payment submission | **B** (only the view was verified) | Payments-policy conflict (P0) |
| Receipts | **B** | — |
| Notifications | Empty state ✔E (D16 removed fabricated items) | **No notification backend, no push** (`pubspec.yaml` has no FCM or local-notification packages). Product decision |
| Empty states, offline, connection lost | ✔E (2026-11-11) | Wi-Fi to cellular switch untested (P2) |

### C. Coach functionality
| Feature | Status | Gap |
|---|---|---|
| Coach account creation by the Super Admin | ✔A (admin API and web) | Never done live in a browser |
| Coach profile and coach subscription (`subscription.active:coach`) | ✔A | Never on a device or in a browser |
| Trainee management, assignment, termination rules | ✔A (`RelationshipController`, duplicate-relationship enforcement, termination tests) | Never live |
| Program creation, editing and assignment | ✔A (coach API 33 routes) | Never live |
| Monitoring progress, trainee analytics, nutrition and history views | ✔A (`coach.service:*` gating) | Never live |
| Coach-specific pricing (`CoachPlanPrice`) | ✔A | `admin/coach-prices/{id}/deactivate` web route has no test reference |
| Isolation between coaches | ✔A (tenant-isolation suites; J13-D1 fixed) | No penetration test |
| Coach app screens (workspace, service plans, assignment detail) | ✔A widget tests; **B** on the device | Super Admin token needed for fixtures |

**Summary:** the coach functionality is implemented and tested at the automated level only.

### D. Super Admin
| Feature | Status | Gap |
|---|---|---|
| Admin auth and authorization | ✔A (86 admin API routes plus web) | Browser QA never run |
| Coach management, users, plans, prices | ✔A | User **deletion** is missing (only disable) |
| Activation codes and batches (generate, reveal-once, export, revoke) | ✔A; live API calls (2026-11-1x, temporary token) | — |
| Discount vouchers | ✔A (PG concurrency) | Never live |
| Subscriptions, payments approve/reject, receipts and void | ✔A (`J10PaymentJourneyTest`) | Never live |
| Food, alias and exercise content admin | ✔A | Exercise content still draft |
| Knowledge base administration | ✔A | `admin/knowledge/{id}/retire` untested. **No approved documents** |
| Audit logs | ✔A; read live (H) | — |
| Administrative reporting | Dashboard counts only (`AdminDashboardController::index`) | **No revenue, subscription or usage reports**. Product decision (P2) |

### E. Subscriptions and payments
These are the authoritative business rules. They were verified against the code and **not changed**.

| Feature | Status | Gap |
|---|---|---|
| Trainee subscription lifecycle (grant, active, expiry sync hourly `subscriptions:sync-status`) | ✔A ✔E (active) | Expiry on a device: **B** (owner decision) |
| Coach subscription lifecycle | ✔A | Never live |
| Activation codes (single-use, peppered hash, sweep hourly) | ✔A ✔E | — |
| Discount vouchers (unique, concurrency-safe) | ✔A (PG) | Never live |
| Invoice/receipt: original, negative discount line, final amount | ✔A | Never seen rendered |
| **Payment integration** | **Manual Vodafone Cash only**: reference plus optional evidence file (jpg/png/webp/pdf ≤ 5 MB, `StorePaymentRequest.php:45`) and explicit admin approval | **No gateway, so no webhooks.** The webhook-verification requirement is not applicable. **Play Payments-policy conflict (P0)** |
| Duplicate payment prevention | ✔A: partial unique index on the normalized reference while submitted or approved (`2026_11_04_100002_create_payments_table.php:61`) | — |
| Payment failure | Admin reject ✔A | — |
| Renewal | Manual: pay or redeem again (`routes/api.php:150` comment) | No automatic renewal (by design of the manual model) |
| Expired access restrictions (read-only) | ✔A (`J09ExpiryJourneyTest`) | Device **B** |
| Refund and cancellation | Receipt **void** ✔A; codes for voided receipts become unredeemable (`ActivationCodeService.php:320`, `:586`). The money refund is manual, outside the system (`UnredeemableServiceCodesCommand`, PRODUCT_DECISIONS_R1 #14) | Documented business decision. The refund itself is not recorded as a money movement (P3) |
| Payment security | No card data stored. Evidence is on the `local` disk (`FILESYSTEM_DISK=local`) | Production needs private, persistent, backed-up storage (P1) |

### F. Nutrition system
| Feature | Status | Gap |
|---|---|---|
| Catalog | 374 USDA Foundation foods (CC0) with provenance and quality badges | **Small catalog**; no plain white rice (O5); FNDDS (5,431 dishes) not imported, pending a product decision |
| Arabic/English search, ranking, aliases | ✔A (PG pg_trgm) ✔E (2026-11-11). D15 fixed | Arabic names are missing at the data level. The curated aliases exist but are limited |
| Raw vs cooked | Distinct foods with `kind` and quality badge | Limited by the catalog |
| Portions and unit conversion (`FoodUnit`, `FoodPortion`) | ✔A | — |
| Calories, macros, fiber, sodium (deterministic engine; nulls stay unknown) | ✔A ✔E | — |
| AI meal parsing with confirmation before saving | ✔E (real model) | Preview shows no calories before confirming (O2) |
| Provenance and accuracy | ✔ (source, source_ref, release, license per row) | — |
| Import readiness | Importers gated and idempotent | Owner approvals (section 9) |

### G. Spartan AI: what is real, what is deterministic, what is incomplete
| Category | Feature | Evidence |
|---|---|---|
| **Works with a real model** (Flutter → Laravel → Ollama `qwen2.5:3b` → Laravel → Flutter) | Chat EN/AR with domain guard, refusal and output safety | ✔E (2026-11-11 and 2026-11-12). The first turn on a cold model fails (L6); Retry worked |
| | Meal parsing to a food id and amount; numbers come from the DB | ✔E (2026-11-11) |
| | Workout plan generation via the async job | **Live backend test only** (2026-11-12, 246 s, valid 3-day plan). The app flow has not run on a device (dev DB lacks `ai_plan_requests`; no worker) |
| **Deterministic, no AI** | Nutrition totals and targets, BMR/TDEE, volume, e1RM, records, food ranking, entitlement checks, plan adoption caps | ✔A |
| **Implemented, not usable yet** | Knowledge base / RAG (`bge-m3` embeddings) | No approved documents, so answers say "not covered by approved sources" |
| | Nutrition plan generation via AI | Same async path. **Not verified live** (only the workout plan live test exists) |
| **Partial / limited** | Chat history and context | ✔A. Conversation caps (`ai_conversation_full`) |
| | Timeouts, retries, rate limits | ✔A: per-user, global and daily caps; job timeout 600 s, failOnTimeout; 2 tries for connection errors only |
| | Preview and explicit adoption; coach-plan priority | ✔A. Adoption ✔E (H). Coach-plan priority never on a device |
| | Legacy synchronous plan path | Cannot finish on CPU (>88 s, H). Should be retired or limited (P2) |
| **Not implemented** | Streaming or two-phase plan generation, progress indicator, "plan ready" notification | Deferred (P3) |
| **Production hosting** | Ollama on a private network, a Linux queue worker (pcntl), a shared cache, the scheduler, `OLLAMA_KEEP_ALIVE`, and a hardware decision (CPU: chat 24–65 s, plan about 4 min) | **Nothing provisioned** |

---

## 3. Backend and database audit

| Area | Finding | Evidence |
|---|---|---|
| Endpoints | **213 API routes, 124 web routes** (route:list, 2026-11-14) | — |
| Tested endpoints | API **213 / 213** referenced by tests; web **119 / 124**. The 5 unreferenced are `/`, `up`, `sanctum/csrf-cookie`, `admin/coach-prices/{id}/deactivate`, `admin/knowledge/{id}/retire` | 2026-11-12 coverage scan; `docs/qa/evidence/api-coverage.json` |
| Exercised live | About 69 API routes from the app (2026-11-11/12). **Coach and payments areas: 0** | — |
| Validation and contracts | Form Requests and API Resources; one error shape `{message, code, errors?}` | `docs/architecture/API_CONVENTIONS.md` |
| API documentation | Markdown conventions only. **No OpenAPI or machine-readable spec** | P2 |
| AuthN/AuthZ | Sanctum tokens (`omr_` prefix, 7-day expiry), role middleware, `EnsureUserIsActive`, coach service gating, policies | ✔A |
| Relationships, FKs, constraints | 94 migrations; RESTRICT FKs on history; NULL-safe CHECKs; partial unique indexes | PG suite 220 / 220 (2026-11-12) |
| Migration completeness | Dev DB **missing at least `2026_11_20_100001_create_ai_plan_requests_table`** (42P01 observed 2026-11-12). `migrate:status` was refused by the session permission policy, so the full status is unknown. A deferred migration exists in `database/deferred_migrations/2026_11_14_100008` (recorded as applied, H) | P0 for the dev environment |
| Rollback safety | Additive; `down()` guards; rollback order tested in PG | ✔A |
| Transactions and consistency | Payments, codes and redemptions are transactional, with concurrency tests | ✔A (PG) |
| Timezones | `config/app.php:68` is UTC; API instants carry `Z` (D9); profile timezone | One dev session keeps a wrong timestamp (accepted QA data) |
| Duplicate and orphaned records | **Scans never run** on the dev DB (DB commands need approval) | P2 |
| Query performance | 60 controller files paginate. **No `EXPLAIN` ever run**; **no load test** (`docs/LOAD_TEST_PLAN.md` is a plan only) | P2 |
| Logging and exceptions | Localized errors, no PII or SQL in user output. `.env.example` has `LOG_LEVEL=debug`, `APP_DEBUG=true` (dev defaults; `app:production-check` flags them) | **No error tracking (Sentry or similar) configured** (P1) |
| Scheduler | 5 scheduled commands (`routes/console.php`): missed-schedule marking, subscription sync, code sweep, AI sweep, token prune | Needs cron in production |
| Queues | `database` connection; dedicated `database-ai` for plans | Supervised worker needed in production |
| File storage | `local` disk for payment evidence and knowledge documents | Production needs persistent, private storage with backups |
| Backup and restore | Documented (`docs/operations/PRODUCTION_READINESS.md`) | **Never drilled** (P1) |
| Static analysis | **PHPStan/Larastan not configured** (`composer.json`) | P2 |
| Dependency security | 8 advisories (section 5) | P0 (patch before exposure) |

---

## 4. Flutter application audit

### 4.1 Cross-cutting
| Area | Status | Evidence / gap |
|---|---|---|
| Design system (Obsidian Gold dark-first, Barlow Condensed, Phosphor) | ✔E | Owner visual sign-off pending (M8). Final launcher artwork pending (`BRAND_ASSETS.md`) |
| Responsive layouts | Pixel 7 profile only | Small screens, tablets and landscape untested (P2) |
| Arabic RTL / English LTR | ✔E; numerals and plurals fixed (D13/D14/D18) | Arabic-keyboard digits on a real keyboard untested (R13); Arabic food names missing |
| Localization completeness | EN/AR string sets in `mobile/lib/localization/*` | No automated check that all keys exist in both languages was found (P3) |
| Form validation | ✔A ✔E | — |
| Loading, empty and error states | ✔E (skeletons, empty states, localized errors) | — |
| Accessibility | 45 files use `Semantics`, `semanticLabel` or `tooltip`; some text-scale widget tests | **No TalkBack pass, no font-scale device pass, no contrast audit** (P2) |
| Performance and memory | Debug cold start 8.8–11.6 s on the emulator | **Release build never measured; no DevTools profiling** (P1) |
| Session persistence | ✔E | Real keystore untested |
| Network interruption and recovery | ✔E (airplane mode, server stop); `connectivity_plus` | Cellular switch untested |
| Android compatibility | minSdk 24, targetSdk 36 (Flutter default `FlutterExtension.kt`; `verify-release.ps1` asserts 36); meets Play's API 36 requirement for new apps (deadline 2026-08-31) | Only API 35 exercised |
| Permissions | Manifest: **INTERNET only**; `allowBackup=false` | Minimal; good for the data-safety form |
| Notifications | None (no push or local notifications) | Product decision (P3) |
| Deep links | None (only a launcher intent filter) | Email links open the web/API, not the app. Acceptable; P3 |

### 4.2 Screen-by-screen status (46 screens, `mobile/lib/features/**/*_screen.dart`)
| # | Screen | Emu | Date | Real | Notes |
|---|---|---|---|---|---|
| 1 | splash | PASS | 11-11 | ✘ | |
| 2 | onboarding | PASS | 11-11 | ✘ | D1 |
| 3 | sign_in | PASS | 11-12 | ✘ | |
| 4 | register | PASS | 11-11 | ✘ | Terms/Privacy links appear only when the URLs are configured |
| 5 | forgot_password | PASS | 11-12 | ✘ | D21; reset completion not run |
| 6 | activation | PASS | 11-11 | ✘ | |
| 7 | plans | PASS | 11-11 | ✘ | |
| 8 | home | PASS | 11-11 | ✘ | |
| 9 | train | PASS | 11-11 | ✘ | |
| 10 | programs | PASS | 11-11 | ✘ | |
| 11 | program_builder | PASS | 11-11 | ✘ | |
| 12 | exercise_picker | PASS | 11-11 | ✘ | |
| 13 | program_detail | PASS | 11-12 | ✘ | |
| 14 | my_exercises | PASS | 11-12 | ✘ | D20 |
| 15 | session_log | PASS | 11-11 | ✘ | Background timer (L2) |
| 16 | session_history | PASS | 11-11 | ✘ | |
| 17 | library | PASS | 11-11 | ✘ | |
| 18 | exercise_detail | **PARTIAL** | 11-11 | ✘ | Guidance empty |
| 19 | exercise_performance | PASS | 11-12 | ✘ | |
| 20 | performance_summary | PASS | 11-12 | ✘ | |
| 21 | progress | PASS | 11-11 | ✘ | |
| 22 | progress_form | PASS | 11-11 | ✘ | |
| 23 | cardio | PASS | 11-11 | ✘ | |
| 24 | cardio_form | PASS | 11-11 | ✘ | |
| 25 | personal_records | PASS | 11-11 | ✘ | |
| 26 | achievements | PASS | 11-11 | ✘ | |
| 27 | schedule | PASS | 11-11 | ✘ | |
| 28 | nutrition | PASS | 11-11 | ✘ | |
| 29 | nutrition_builder | PASS | 11-12 | ✘ | |
| 30 | nutrition_detail | PASS | 11-12 | ✘ | |
| 31 | food_log | PASS | 11-11 | ✘ | |
| 32 | food_search | PASS | 11-11 | ✘ | English names in the Arabic UI |
| 33 | food_ai | PASS | 11-11 | ✘ | O2 |
| 34 | spartan_ai | PASS (chat) | 11-12 | ✘ | Plan flow not on the device |
| 35 | profile | PASS | 11-11 | ✘ | No deletion entry, no privacy link |
| 36 | profile_edit | PASS | 11-11 | ✘ | |
| 37 | settings | PASS | 11-12 | ✘ | No privacy or terms link |
| 38 | subscriptions | PASS | 11-12 | ✘ | |
| 39 | notifications | PASS (empty) | 11-11 | ✘ | No backend |
| 40 | connection_lost | PASS | 11-11 | ✘ | |
| 41 | payments | **PARTIAL** (view) | 11-12 | ✘ | Submission blocked; Play policy |
| 42 | coach | **PARTIAL** (empty) | 11-11 | ✘ | |
| 43 | receipts | **BLOCKED** | — | ✘ | |
| 44 | coach_workspace | **BLOCKED** | — | ✘ | |
| 45 | coach_service_plans | **BLOCKED** | — | ✘ | |
| 46 | assignment_detail | **BLOCKED** | — | ✘ | |

**Totals:** 39 PASS / 3 PARTIAL / 4 BLOCKED on the emulator; **0 / 46 Real**. Screens from 2026-11-11 were not re-run after the 2026-11-12 code changes. They are covered only by the automated suites since then.

---

## 5. Security audit

No Critical issues were found in the application code. Nothing below was exploited; this is a review of code and configuration.

| ID | Sev. | Area | Finding | Evidence | Action |
|---|---|---|---|---|---|
| S1 | **High** (privacy/compliance) | Personal data | **No account or data deletion path** for users; no documented data-retention policy (AI request text is stored twice, L8) | Section 2A | Implement deletion with a financial-record retention rule; write the retention policy |
| S2 | Medium | Dependencies | 8 advisories: `symfony/mime` CVE-2026-45070 (medium, header injection), `laravel/framework` CVE-2026-128083 (low), plus 6 unrated in `symfony/http-foundation`, `http-kernel` and `routing` (trusted-proxy `private_ranges`, HEAD bypass of access_control, script-name path bypass, client-chosen host in generated URLs, forwarded-header host, routing host placeholder) | `composer audit` 2026-11-14 | `composer update` for the patched versions, then the full suites (needs approval: dependency change) |
| S3 | Medium | Deployment | Trusted proxies and hosts depend on correct production env values (`config/security.php:8` `TRUSTED_PROXIES`). A misconfiguration combined with S2 widens host and header spoofing | — | Set explicit proxy IPs; patch S2; run `app:production-check` |
| S4 | Medium | Assurance | **No penetration test, no DAST, no SAST/PHPStan, no CI** | — | Run before the production launch |
| S5 | Medium | Payment evidence | Uploaded receipts (personal financial images) are on the `local` disk; production storage, encryption and backup are undefined | `PaymentService.php:390`, `FILESYSTEM_DISK=local` | Private persistent volume or bucket with backups; access remains via authorized controllers |
| S6 | Medium | Operations | No error tracking or alerting, so breaches and abuse would go unnoticed | — | Sentry or similar plus log alerts |
| S7 | Low | AI abuse | Rate limits exist (per-user, global, daily, plan cap). Failed turns do not count toward the token budget (L5). Rejected plan POSTs consume counters (L7, accepted) | `AppServiceProvider` limiters | Fix L5 |
| S8 | Low | Enumeration | Registration reveals that an email exists (L4, accepted and rate-limited) | — | Accepted |
| S9 | Low | Tokens | 7-day bearer tokens in Android secure storage; logout-all exists; disable revokes tokens | `config/sanctum.php`, `TokenService.php:36` | Consider shorter expiry with refresh (P3) |
| S10 | Low | Cache dependency | The AI cancel marker and rate limits need a shared cache in production (L9); the production check warns about this | — | Redis or database cache |
| S11 | Info | Debug defaults | `.env.example` has `APP_DEBUG=true`, `LOG_LEVEL=debug` (dev). `app:production-check` fails on debug in production (H) | — | Production env must pass the check |
| S12 | Info | HTTPS | The release build refuses non-https `API_BASE_URL` (H); HSTS, CSP and secure cookies are implemented | `build-release.ps1`, M12 | Needs TLS on the host |

**Already controlled** (automated tests, 2026-11-12):
- SQL injection: Eloquent and bound parameters; no raw user input found in queries by earlier audits.
- IDOR and tenant isolation: J13 matrix and isolation suites.
- Mass assignment.
- Activation-code hashing.
- Voucher concurrency.
- Upload MIME and size validation.
- Secrets kept out of the repository (`.gitignore` covers keystores and `.env`).

---

## 6. Infrastructure and production readiness

**Nothing exists outside the development laptop.**

| Component | Requirement | State | Free option? | Paid / hardware |
|---|---|---|---|---|
| Laravel API hosting | PHP 8.4+ FPM, nginx, Linux | ✘ | Free tiers exist, but few run persistent PHP plus a worker well | Small VPS, about $5–20 / month (estimate) |
| PostgreSQL | v16+, pg_trgm, daily backups, PITR preferred | ✘ | Limited free tiers (size and pausing) | Managed DB or the same VPS |
| Domain and DNS | API domain, web pages for Terms, Privacy and account deletion | ✘ | — | Domain about $10–15 / year (estimate) |
| HTTPS / TLS | Required by the release build | ✘ | Let's Encrypt (free) | — |
| Queue workers | `database` and `database-ai` (Linux, pcntl, supervisor) | ✘ | On the same VPS | — |
| Scheduler | cron `schedule:run` every minute | ✘ | Same | — |
| Shared cache | redis or database (database works now) | ✘ | Database cache is free | Redis optional |
| AI (Ollama) | Private network only; warm model; GPU for acceptable latency | ✘ | CPU-only on the VPS is possible but slow (chat up to about 1 min, plan about 4 min, measured on a 4-core laptop) | A GPU server is the largest cost; alternatively launch with AI disabled (`AI_PROVIDER` empty) |
| File storage | Private persistent volume or S3-compatible bucket | ✘ | VPS disk | Bucket optional |
| Email delivery | Transactional SMTP or API (verification, reset) | ✘ (`MAIL_MAILER=log`) | Some providers have free tiers | Possibly paid at volume |
| Monitoring and error tracking | Uptime, error tracking, log alerts | ✘ | Free tiers exist | — |
| Logging | Rotated files or shipping | Config only | — | — |
| Backups and DR | Nightly dump plus off-site copy; restore drill | Documented only | — | Off-site storage |
| Scaling and concurrency | — | **No load test**; AI is the bottleneck (one Ollama request at a time on CPU) | — | — |
| Deployment and rollback | `docs/operations/DEPLOYMENT.md` | **Never executed** | — | — |
| CI | — | Proposal only (`CI_PROPOSAL.md`) | GitHub Actions free minutes | — |

Prices are rough estimates for orientation and were not checked; the owner must confirm current pricing.

---

## 7. Google Play release readiness

### 7.1 Technical
| Requirement | State | Evidence |
|---|---|---|
| Application ID | ✔ `com.onemorerep.mobile` | `build.gradle.kts:44`. **Permanent after first upload**; the owner should confirm it |
| Version name / code | ✔ `1.0.0+1` | `pubspec.yaml:5` |
| Target SDK | ✔ 36 (Play requires 36 for new apps from 2026-08-31) | Flutter `FlutterExtension.kt`; `verify-release.ps1:15` |
| Permissions | ✔ INTERNET only | `AndroidManifest.xml` |
| Release config (R8, signing fail-fast, https-only, not debuggable) | ✔ (throwaway-key test, 2026-11-0x) | `KEYSTORE_PROCEDURE.md` |
| Upload keystore | ✘. `D:\SecureKeys\OneMoreRep` is empty; the password prompt is pending | Owner |
| Signed AAB / APK | ✘ | Needs the keystore and production URLs |
| App icon and splash | ✔ generated original artwork; 512 px Play icon exists | Final artwork and owner sign-off pending |
| In-app privacy policy access | ✘ partial (register screen only) | P0 |
| In-app account deletion | ✘ | P0 |
| Billing compliance | ✘ **conflict** (manual Vodafone Cash for digital subscriptions) | P0, owner/legal |

### 7.2 Play Console, policy and account
None of these can be done by Claude.

| Requirement | State |
|---|---|
| Developer account | No evidence. A new **personal** account must run a closed test with at least **12 testers opted in for 14 consecutive days** before applying for production. An organization account avoids this, but requires a D-U-N-S number |
| Privacy policy URL (public) | ✘ |
| Account-deletion web link (in the Data safety form) | ✘ |
| Terms of service URL | ✘ (required by the app's registration design, not by Play) |
| Data safety form | ✘. Must declare: email and name, health and fitness data (weight, measurements, workouts, nutrition), financial info (payment reference and evidence images), app interactions; encryption in transit; the deletion path |
| Content rating (IARC questionnaire) | ✘ |
| Health apps declaration (mandatory for all apps) | ✘ |
| "Not a medical device" disclaimer in the description (non-medical health apps) | ✘ |
| Target audience and ads declaration | ✘ |
| Store listing (title, short and full description EN/AR) | ✘ |
| Screenshots (phone), feature graphic 1024×500 | ✘. Emulator QA screenshots exist but are not store-ready; the marketing videos can supply a promo video link |
| Play App Signing | ✘ (enable at the first upload) |
| Testing tracks | ✘ internal, then closed (12 × 14 days), then production |
| Payments policy | ✘ unresolved (section 2E) |

---

## 8. Testing and acceptance matrix

| Test type | Status | Last executed | Result / note |
|---|---|---|---|
| Backend feature and unit (SQLite) | **Passed** | 2026-11-12 | 1,753 / 1,753, 16,514 assertions. Code unchanged since |
| PostgreSQL integration | **Passed** | 2026-11-12 | 220 / 220 |
| Flutter widget and unit | **Passed** | 2026-11-12 | 783 / 783; analyze 0 issues |
| Live AI (Ollama) | **Passed** (plans only) | 2026-11-12 | 1 / 1, 246 s. Chat and parse live tests: historical |
| Pint (style) | Passed | 2026-11-12 | — |
| PHP static analysis | **Never executed** | — | Not configured |
| Dependency audit | **Executed: 8 advisories** | 2026-11-14 | Section 5 S2 |
| API integration from a real client (emulator app → dev API) | **Partial** | 2026-11-11/12 | About 69 routes live; coach and payments 0 |
| E2E trainee journeys | **Partial** (emulator) | 2026-11-11/12 | Registration → activation → training → nutrition → AI chat passed |
| E2E coach journeys | **Never executed** | — | Fixtures need a Super Admin token |
| E2E admin (browser dashboards) | **Never executed** | — | — |
| Security: automated authorization tests | Passed | 2026-11-12 | J13 matrix, isolation |
| Security: penetration / DAST | **Never executed** | — | — |
| Performance: load test | **Never executed** | — | Plan only |
| Performance: release-build app | **Never executed** | — | No signed build |
| Arabic/English | **Partial** | 2026-11-12 | RTL ✔E; Arabic keyboard input untested; Arabic food names missing |
| Emulator tests | **Partial** | 2026-11-12 | 39 / 46 PASS |
| Real physical Android | **Never executed** | — | 0 / 27 |
| Payment sandbox | **Not applicable / never executed** | — | There is no gateway. The manual flow was never run live |
| Subscription expiration | Auto passed; device **never executed** | 2026-11-12 | `J09ExpiryJourneyTest` |
| AI failure and recovery | **Partial** | 2026-11-12 | Localized failure ✔E (missing table); cold-model failure then Retry ✔E; timeouts ✔A |
| Backup restore drill | **Never executed** | — | — |
| Account deletion | **Not applicable**: the feature does not exist | — | — |

---

## 9. Final gap register

**Priorities:**
- **P0:** must fix before any release, including closed testing with external testers.
- **P1:** must fix before the production launch.
- **P2:** important improvement.
- **P3:** optional enhancement.

**"Claude?" column:**
- **Yes:** Claude can complete it independently, given the normal approvals for code changes.
- **Partly:** Claude can draft or prepare it, but an owner action is needed.
- **No:** owner, credential, money, hardware or external account.

| ID | Pri | Module | Missing requirement | Current state | Severity | Release impact | Required action | Claude? |
|---|---|---|---|---|---|---|---|---|
| G01 | P0 | Repository | Work is safely versioned | 830 uncommitted entries, 22 unpushed commits | High | Total-loss risk | Review, then commit in focused commits and push | Partly (with approval) |
| G02 | P0 | Accounts / Play | In-app account and data deletion | Missing | High | Play rejection; privacy | Design the deletion (retain receipts and audit rows legally; anonymize the rest), API, Flutter entry, admin view, tests, security review | Yes (retention rule needs an owner decision) |
| G03 | P0 | Accounts / Play | Public web page to request account deletion | Missing | High | Play Data safety requirement | Simple page or form on the production domain | Partly (Claude builds it; hosting is the owner's) |
| G04 | P0 | Payments / Play | Payments-policy compliance for digital subscriptions | Manual Vodafone Cash in the app | Critical (business) | Possible rejection or removal | Owner and legal decision: Play Billing for the platform subscription; or no in-app purchase or steering (codes bought outside, no in-app payment instructions, subject to policy); or confirm an exemption (1:1 coaching) | No (decision); Yes (implementation afterwards) |
| G05 | P0 | Legal | Published Privacy Policy and Terms | None | High | Play requirement; registration links hidden | Write (lawyer review recommended) and publish | Partly (Claude can draft) |
| G06 | P0 | App | Privacy and terms links inside the app after sign-in | Register screen only | Medium | Play User Data policy | Add to settings or profile | Yes |
| G07 | P0 | Signing | Permanent upload keystore plus backup | Not created | High | No signed build | Owner enters the password; two offline backups | No |
| G08 | P0 | Release | Signed AAB/APK verified ("ALL CHECKS PASSED") | Not built | High | Nothing to upload | `build-release.ps1` with production URLs | Partly (after G07/G09) |
| G09 | P0 | Infra | Production API host, domain, TLS | None | High | App cannot function | Choose a provider; deploy per `DEPLOYMENT.md` | Partly (needs an account and money) |
| G10 | P0 | Infra | Production PostgreSQL with backups | None | High | — | Provision, migrate, nightly off-site dumps | Partly |
| G11 | P0 | Infra | Production mail transport | `log` mailer | High | Users cannot verify email or reset passwords | Choose a provider; set the env | No (account) |
| G12 | P0 | Security | Patch the 8 dependency advisories | Open | Medium | Exposure once public | `composer update` (patch level), full suites | Yes (with approval) |
| G13 | P0 | QA | Real-phone acceptance (R1–R19, P1–P8) | 0 / 27 | High | Unknown device behaviour | Two phones (Android 13+, 10–12); `device-preflight.ps1`; checklist | No (hardware); Claude can run it once connected |
| G14 | P0 | QA | Coach, payment, receipt and expired journeys on a device | Blocked | High | Revenue path unproven | Super Admin token, then `create-qa-fixtures.ps1`; expiry decision | Partly |
| G15 | P0 | Play | Developer account; 12-tester, 14-day closed test (personal account) | No evidence | High | Production access gated | Create the account; recruit 12+ testers | No |
| G16 | P1 | Play | Data safety, content rating, health declaration, target audience, medical disclaimer, listing EN/AR, screenshots, feature graphic | None | High | Submission incomplete | Fill in the Play Console | Partly (Claude drafts the texts and captures screenshots) |
| G17 | P1 | Dashboards | Browser QA of the Super Admin and coach dashboards | Never | High | Payment approvals happen here | Full browser pass with fixture accounts | Partly (credentials) |
| G18 | P1 | Infra | Queue workers (default and `database-ai`) and cron scheduler, supervised | None | High | Sweeps, expiry sync and AI plans do not run | systemd or supervisor plus cron | Partly |
| G19 | P1 | Infra | Persistent private file storage plus backup (payment evidence, knowledge docs) | `local` | Medium | Evidence loss | Volume or bucket config | Partly |
| G20 | P1 | Ops | Error tracking, uptime monitoring, alerting | None | Medium | Blind operation | Sentry (or similar) plus uptime checks | Partly (account) |
| G21 | P1 | Ops | Backup restore drill | Never | High | Unverified recovery | Restore into a scratch DB and verify | Partly |
| G22 | P1 | Ops | Deployment and rollback rehearsal | Never | Medium | Risky first deploy | Staging deploy plus rollback | Partly |
| G23 | P1 | AI | Production AI decision and hosting (private Ollama, warm model, Linux worker) or launch with AI disabled | Laptop only | High | AI tab unusable in production | Owner decides hardware or budget | No (decision and money) |
| G24 | P1 | AI | Cold-model first-turn failure (L6) | Open | Medium | First impression | Keep-alive and warm-up, or raise the classifier timeout | Yes (config) / infra |
| G25 | P1 | Dev env | Apply `ai_plan_requests` to the dev DB; run R19 | Pending | Medium | Async plan unproven on a device | `migrate:status`, `migrate`, `queue:work database-ai` | Yes, if DB commands are approved |
| G26 | P1 | Content | Exercise guidance import (163 drafts) plus coach review | Not imported | Medium | Empty detail pages | Owner approval and operator name; coach review | Partly |
| G27 | P1 | Content | Arabic food names (`name_ar`), staples (white rice), FNDDS decision | Empty or missing | Medium | Arabic UX shows English names | Product decision; curated translations; import | Partly |
| G28 | P1 | Privacy | Data-retention policy (AI messages duplicated, L8; receipts; logs) | None | Medium | Privacy policy cannot be accurate | Write the policy; implement pruning where needed | Partly |
| G29 | P1 | Security | Penetration test or DAST before launch | Never | Medium | Unknown exposure | External test or OWASP ZAP baseline | Partly (ZAP yes; external no) |
| G30 | P1 | QA | Release-build performance (cold start, jank, memory) | Never | Medium | — | Measure on real phones | Partly |
| G31 | P1 | QA | Password-reset completion end to end | Auto only | Medium | Account recovery unproven | Run with a disposable synthetic account | Yes (on the emulator) |
| G32 | P1 | QA | Arabic-keyboard digit entry on a device | Untested | Low | Arabic users | R13 on a real phone | No (hardware) |
| G33 | P1 | AI | Nutrition-plan generation live verification | Not run live | Medium | Feature unproven | Live test like `AiPlanJobLiveTest` | Yes |
| G34 | P1 | Accounts | Admin API or web action for account deletion and data export on request | Missing | Medium | Support requests | Part of the G02 design | Yes |
| G35 | P1 | Payments | Payment evidence retention and access audit in production | Undefined | Medium | Financial PII | Policy plus storage config | Partly |
| G36 | P1 | Release | Owner design sign-off and final launcher artwork | Pending | Low | Brand | Approve or supply artwork | No |
| G37 | P1 | Release | Confirm the permanent application ID `com.onemorerep.mobile` | Unconfirmed | Medium | Cannot change after upload | Owner confirms | No |
| G38 | P2 | Ops | CI pipeline (tests, Pint, analyze) | Proposal | Medium | Regressions | GitHub Actions | Yes (needs a repo host) |
| G39 | P2 | Backend | PHPStan/Larastan | None | Low | — | Add at a baseline level | Yes |
| G40 | P2 | Backend | Load test | Plan only | Medium | Capacity unknown | k6 against staging | Partly |
| G41 | P2 | DB | `EXPLAIN` on hot queries; orphan and duplicate scans | Never | Low | — | Read-only queries (approval) | Yes, with approval |
| G42 | P2 | API | OpenAPI spec | None | Low | Integration and support | Generate or author | Yes |
| G43 | P2 | Web | Tests for the 2 unreferenced admin web routes | Missing | Low | — | Add feature tests | Yes |
| G44 | P2 | AI | Retire or limit the legacy synchronous plan endpoint | Kept; cannot finish on CPU | Low | Confusing failures for old clients | Deprecate | Yes |
| G45 | P2 | AI | Token budget counts failed turns (L5) | Open | Low | Abuse cost | Fix | Yes |
| G46 | P2 | AI | Knowledge base with rights-cleared documents | None approved | Low | RAG idle | Owner supplies documents | No |
| G47 | P2 | Flutter | Accessibility pass (TalkBack, 130 % font, contrast) | Never | Medium | Usability and compliance | Emulator pass, then fixes | Yes |
| G48 | P2 | Flutter | Small screens, tablets, landscape | Never | Low | — | Emulator profiles | Yes |
| G49 | P2 | Nutrition | Meal-parse preview shows calories (O2) | Missing | Low | UX | Small change | Yes |
| G50 | P2 | Accounts | Registration timezone from the device (O4) | UTC default | Low | Day boundaries | Small change | Yes |
| G51 | P2 | Admin | Revenue, subscription and usage reports | Counts only | Low | Business visibility | Product spec | Yes (after spec) |
| G52 | P2 | Accounts | Change email or password while signed in | Reset only | Low | — | Product decision | Yes |
| G53 | P3 | App | Notifications backend and push (FCM) | None | Low | Engagement | Product decision; FCM adds a Play data declaration | Yes (after decision) |
| G54 | P3 | Workout | Background rest-timer alert (L2) | Fires on resume | Low | — | Local notification | Yes |
| G55 | P3 | Workout | Previous-session hints (L3) | Missing | Low | — | Implement | Yes |
| G56 | P3 | AI | Streaming or two-phase plans, progress indicator, "plan ready" notification | Missing | Low | UX on CPU | Implement | Yes |
| G57 | P3 | AI | Terse follow-ups refused (L1); copy grammar (O3); answer variance (O7) | Accepted | Low | — | Prompt tuning | Yes |
| G58 | P3 | Activation | Confirm the `admin_grant` source semantics (O1) | Unconfirmed | Low | — | Owner confirms | No |
| G59 | P3 | Payments | Record refunds as money movements, not just voids | Manual by decision | Low | Bookkeeping | Product decision | Yes (after decision) |
| G60 | P3 | Flutter | Automated EN/AR key-parity check | None | Low | — | Add a test | Yes |
| G61 | P3 | Security | Shorter token lifetime with refresh | 7 days | Low | — | Optional | Yes |
| G62 | P3 | Deep links | App links for verification and reset emails | None | Low | UX | Optional (needs the domain) | Yes (after the domain exists) |

**Counts:** P0 15 · P1 22 · P2 15 · P3 10 · **total 62**.
**Who can close them:** Claude independently or with routine approval 30; partly 21; owner only 11. G04 is counted as owner-only, because the decision comes first.

---

## 10. Release roadmap (summary)

The full detail is in [`RELEASE_ROADMAP.md`](RELEASE_ROADMAP.md). **All hours are estimates**; the measured facts are in sections 1–9.

| Phase | Content | Estimate (engineering hours) | Blocks release |
|---|---|---|---|
| 1 | Critical defects and security: commit and push, dependency patches, deletion design, privacy links | 26–40 | Yes |
| 2 | Application functionality: account deletion end to end, reset completion, open low items | 20–34 | Yes (deletion) |
| 3 | Coach, admin, subscription and payment verification, plus the payments-policy remediation | 24–40 without Play Billing; **+60–120 with Play Billing** | Yes |
| 4 | AI production readiness | 12–24 (plus hardware decision) | Yes if AI ships |
| 5 | Infrastructure and deployment | 30–50 | Yes |
| 6 | Physical-device acceptance | 16–28 | Yes |
| 7 | Signing and Play preparation | 12–20 engineering, **plus at least 14 calendar days of closed testing**, plus review time | Yes |
| 8 | Final production acceptance | 8–16 | Yes |
| **Total** | | **About 150–250 h without Play Billing; about 210–370 h with it** | |

---

## 11. Final verdict

| Assessment | Status | Reason |
|---|---|---|
| **1. Application functionality** | **PARTIALLY READY** | The trainee core is implemented and emulator-verified (39 / 46 screens) with full automated suites passing. However: account deletion is missing; the coach, admin-approval, payment, receipt and expiry journeys were never run live; the AI plan flow was never run in the app; and the guidance and Arabic food data are incomplete. Nothing is real-device verified |
| **2. Production infrastructure** | **NOT READY** | No host, database, domain, TLS, mail, worker, scheduler, storage, monitoring, backups or CI exists. Deployment and restore were never rehearsed |
| **3. Google Play release** | **NOT READY** | No keystore and no signed AAB. No privacy policy, deletion link or console declarations. An unresolved Payments-policy conflict. No developer-account evidence. A mandatory 14-day closed test lies ahead |

**No new completion percentage is given.** The 2026-11-12 acceptance figure (41 / 88 = 46.6 %, fully verified items only) was computed before this audit added the account-deletion, payments-policy, privacy-link, dependency and Play-console items. Re-weighting would not add information beyond the gap counts above.

---

## 12. Exact next actions

**Owner, in order:**
1. Commit and push (G01), or authorize Claude to prepare focused commits for your review.
2. Decide the **payments model** against the Play policy (G04). Get legal advice if the coaching exemption is relied on.
3. Decide the account-deletion retention rule (G02): which financial and audit records must be kept, and for how long.
4. Create the keystore (G07) and back it up.
5. Choose hosting, database, domain and mail (G09–G11); decide AI hosting or launch without AI (G23).
6. Create the Play developer account (G15) and start recruiting at least 12 testers.
7. Create the Super Admin token for the QA fixtures (G14); decide the expiry test approach.
8. Connect two physical phones (G13).
9. Approve the content imports (G26/G27) and name a coach reviewer.

**Claude, without further involvement** (each still needs the normal "go ahead" for code changes, and a security review where CLAUDE.md requires it):
- G06 privacy and terms links;
- G12 dependency patches;
- G02/G34 account deletion (after the retention decision);
- G31 password-reset completion test;
- G33 nutrition-plan live test;
- G38–G39, G42–G45, G47–G50, G60;
- drafts for G05 (policy texts, for lawyer review) and G16 (listing texts, data-safety answers);
- G03 deletion web page;
- G25 once DB commands are approved.

---

## Sources (Google Play policy, checked 2026-11-14)
- [Target API level requirements (Play Console Help)](https://support.google.com/googleplay/android-developer/answer/11926878?hl=en)
- [Policy announcement, 15 July 2026](https://support.google.com/googleplay/android-developer/answer/17134731?hl=en)
- [Understanding Google Play's app account deletion requirements](https://support.google.com/googleplay/android-developer/answer/13327111?hl=en)
- [User Data policy](https://support.google.com/googleplay/android-developer/answer/10144311?hl=en)
- [App testing requirements for new personal developer accounts](https://support.google.com/googleplay/android-developer/answer/14151465?hl=en)
- [Health apps declaration form](https://support.google.com/googleplay/android-developer/answer/14738291?hl=en)
- [Health Content and Services policy](https://support.google.com/googleplay/android-developer/answer/16679511?hl=en)
- [Understanding Google Play's Payments policy](https://support.google.com/googleplay/android-developer/answer/10281818?hl=en)
- [Payments policy](https://support.google.com/googleplay/android-developer/answer/9858738?hl=en)
- [Enrolling in the billing choice program](https://support.google.com/googleplay/android-developer/answer/17161464)
- [Learn about Google Play and alternative billing systems](https://support.google.com/googleplay/answer/11174377?hl=en)

These are policy pages, and policy changes. The owner should re-check them in the Play Console at submission time. This audit is not legal advice.
