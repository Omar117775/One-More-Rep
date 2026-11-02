# ONE MORE REP --- RELEASE 1.0

## Master Execution Playbook

**Repository:** `D:\FitnessApp`\
**Stack:** Laravel 13 / PHP 8.5 / PostgreSQL 18.6 / Flutter\
**Roles:** Super Admin, Coach, Trainee\
**Starting point:** Master Project Audit and M0-A read-only Git & Security
Baseline Audit were completed and reported on 2026-11-01. The owner later
confirmed that the repository is PRIVATE. Implementation is authorized
under the autonomous execution contract below, subject to explicit
safety and approval gates.

------------------------------------------------------------------------

## 1. Mandatory execution contract

This file is the single execution roadmap and source of truth. Read it,
the repository `AGENTS.md` / `CLAUDE.md` files, and only relevant
supporting documentation before acting. Do not silently change approved
product rules.

### Autonomous sequential execution

1. Inspect the actual repository state, implementation, Git status,
   recent commits, and `docs/EXECUTION_STATE.md` if present.
2. Find the earliest incomplete phase whose prerequisites are met.
3. Execute eligible phases sequentially. Complete and verify the current
   phase, update the records, then continue automatically.
4. Do not ask the owner for permission merely to continue to the next
   ordinary development phase.
5. Do not skip dependencies, unresolved business decisions, failed
   tests, or approval gates. If a phase is blocked, record the blocker
   and continue only with independent safe work.
6. Do not duplicate completed work. Verify implementation before
   marking any task complete.
7. Continue until all approved Release 1.0 scope is implemented and
   verified, or a genuine blocker / approval gate prevents safe progress.

### Work authorized without further approval

The owner authorizes normal, reversible development work:
- Editing and creating application source files, tests, and docs.
- Creating local migration files without applying them to a persistent DB.
- Refactoring within the active scope while preserving existing behavior.
- Running safe local tests, static analysis, formatters, and read-only
  inspections.
- Creating and maintaining `docs/EXECUTION_STATE.md`.
- Updating this playbook's Progress Register.
- Creating focused Git commits for verified project changes.
- Pushing those commits to the existing `origin` remote and current
  branch, after the Git safety checks below.

This does not authorize destructive actions or changes to persistent
databases, credentials, production systems, or Git history.

### Explicit approval gates

Stop before:
- Applying migrations to an existing / persistent database.
- Resetting, dropping, truncating, reseeding, or destructively changing
  any database.
- Applying data-cleanup scripts or changing existing / historical data.
- Rotating credentials, changing passwords, revoking live sessions or
  tokens, or changing production secrets.
- Rewriting Git history, force-pushing, deleting branches, or changing
  the configured remote / repository visibility.
- Deploying, publishing, submitting to an app store, or changing live
  infrastructure.
- Sending emails, notifications, payments, or other consequential
  external side effects.
- Installing dependencies with material security, licensing, cost, or
  architectural implications.
- Deleting or overwriting pre-existing user work where ownership or
  intent is unclear.
- Making a product/business decision not resolved by the specification.

For each gate, state the exact proposed action, target, reason, impact,
risk, backup / rollback plan, and exact command where applicable.
Approval for one action does not authorize another. Continue independent
safe work while waiting; never bypass a gate.

### Git commit and push contract

For each completed and verified milestone, and for safe context / usage
checkpoints when appropriate:

1. Inspect `git status` and the complete intended diff.
2. Separate task-created changes from pre-existing user changes.
3. Scan changed and staged content for credentials, tokens, private
   keys, `.env` files, personal data, and other secrets.
4. Run relevant tests and checks; do not label unverified work complete.
5. Stage only explicitly reviewed files.
6. Create a concise, milestone-specific commit.
7. Push to the existing `origin` remote and current branch.
8. Verify the push and record the commit hash.

Never use `git reset --hard`, `git clean`, forced checkout, force push,
history rewrite, or broad `git add .` as a shortcut. Never include
secrets or unrelated pre-existing user changes. If the tree contains
mixed or ambiguous changes, isolate your own changes safely; if that
cannot be done confidently, do not commit or push and report the blocker.
If push fails, preserve the local commit and report why.

The repository was previously public and contained exposed demo
credentials. The owner reports it is now PRIVATE, but prior public
exposure remains. Privacy changes do not revoke credentials or erase
historical exposure. Do not rewrite history or rotate credentials without
separate approval.

### Safety, quality, and evidence

- Preserve existing user work. Never assume an uncommitted change is
  disposable or generated.
- Never reveal passwords, hashes, tokens, keys, or secret values.
- Use isolated test fixtures, not real customer data.
- Never run tests against a development / production DB unless the
  exact target and impact are verified and any required approval exists.
- Do not weaken or delete failing tests merely to obtain a green suite.
- Report exact commands, environment, and pass / fail / skipped totals.
- If a test cannot run, mark it **NOT VERIFIED**, explain why, and give
  the next safe action.
- Avoid broad refactors unrelated to the approved scope.
- Use available specialist agents and skills where useful; avoid
  duplicate or conflicting work.
- Do not let multiple agents modify the same files simultaneously.
- Label claims **verified**, **inferred**, **planned**, or
  **not verified**.
- Never claim PostgreSQL compatibility based only on SQLite tests.

### Completion standard

A phase is complete only when its acceptance criteria are met, relevant
tests and reviews have been run, results are recorded, and its changes
are safely committed and pushed where possible. A phase blocked by an
approval gate must be marked **BLOCKED / APPROVAL REQUIRED**, not
complete. The project is complete only when all approved Release 1.0
scope and final acceptance requirements are verified.

------------------------------------------------------------------------

## 2. Approved product rules

Do not reinterpret these rules. Where a required detail is not
specified, request a decision before implementation.

### Accounts and roles

-   Roles: Super Admin, Coach, Trainee.
-   Only Super Admin creates Coach and Trainee accounts and activates
    Trainee accounts.
-   Public self-registration is disabled.
-   Coaches cannot create trainee accounts, activate subscriptions,
    issue activation codes, grant discounts, or assign/unassign
    trainees.
-   Super Admin alone manages Coach--Trainee relationships.

### Coach--Trainee relationships

-   A trainee may have at most one active Coach, or may be independent.
-   Only Super Admin creates, assigns, or terminates relationships.
-   Ending a relationship changes its status; it must not physically
    delete historical records.
-   Preserve historical programs, sessions, sets, measurements, cardio,
    and audit history.

### Coach subscriptions

-   Independent from trainee subscriptions.
-   Expired Coach cannot manage trainees or create/edit programs.
-   Existing assigned programs remain visible to eligible trainees.
-   Eligible trainees can continue executing existing programs.
-   Renewal restores Coach management privileges.
-   Relationship history remains stored after Coach subscription expiry.

### Trainee subscriptions

-   Independent from Coach subscriptions.
-   Backend enforcement is mandatory; UI-only restrictions are
    insufficient.
-   Expired trainee can log in and view their own existing personal
    data.
-   Subscription-protected features are disabled after expiry.
-   Renewal restores access.
-   Exact free/read-only feature boundaries require a product decision
    before enforcement is implemented.

### Activation codes, discounts, payments, receipts

-   Only Super Admin generates/issues activation codes.
-   Codes are unique, secure, single-use, tracked, and associated with
    the relevant subscription.
-   Special discounts are granted only by Super Admin to a specific
    trainee; no generic public voucher.
-   Super Admin sets the discount value.
-   Receipt shows discount as a separate negative line.
-   Final amount = subscription price − discount.
-   Discount does not activate a subscription.
-   Activation code is not a discount.
-   Current approved payment approach is manual/off-platform
    verification. Do not implement a payment gateway without new
    explicit approval.
-   Payment methods, evidence/reference format, receipt numbering,
    currency, rounding, and discount stacking need decisions before
    implementation.

### Exercise library

-   Super Admin exclusively manages the approved global library.
-   Coaches select approved exercises.
-   Coaches may request missing exercises; Super Admin approves/rejects.
-   Coaches cannot publish global exercises or create private exercises
    to bypass approval.
-   Preserve legacy exercise references and historical usage.

### Training

Implement the agreed scope for workout programs/splits, exercises,
sets/reps/weights, sessions/history, rest days/calendar, cardio,
personal records, achievements, measurements, rest timer, progress
tracking, coach analytics, and adherence. - Schedule statuses:
`Scheduled`, `Completed`, `Rest Day`, `Missed`, `Canceled`. - `Rest Day`
must never be treated as `Missed`. - Definition and timezone boundary
for `Missed` require explicit decision.

### Nutrition

-   Nutrition plans are in Release 1.0 scope.
-   Coaches may create plans for trainees.
-   Track source distinctly: Coach-created, Trainee-created,
    AI-generated.
-   AI-generated nutrition is postponed; reserve the source
    classification without implementing AI generation.

### Historical data

Protect workout sessions, sets, measurements, cardio, historical program
references, relationship history, subscriptions, receipts, and audit
logs. Do not physically delete historical business records as a routine
workflow. Any user-facing deletion behavior needs explicit decision and
appropriate archive/soft-delete semantics.

------------------------------------------------------------------------

## 3. Brand, design and motion

### Brand direction

-   Brand: **One More Rep**.
-   Spartan-inspired, premium and professional.
-   Dark premium palette from the audit: deep black `#080808`, charcoal
    `#111111` / `#191919`, metallic gold `#C6A15B`, bronze `#9B763B`,
    warm white `#F3F0E8`.
-   Manrope is the current font.
-   Inspect and reuse approved assets before replacing or generating
    any.
-   Do not replace the Spartan identity without approval.

### Fully animated means purposeful, system-wide motion

Apply a cohesive motion language to Flutter trainee app, Coach
Dashboard, Super Admin Dashboard, authentication/onboarding, navigation,
buttons/forms, loading/empty/error/success states, workout set
completion, rest timer, charts, milestones, achievements, and Spartan
Warrior states.

"Fully animated" does not mean continuous motion on every element.
Motion must communicate state, hierarchy, feedback, or continuity
without harming usability or performance.

### Centralized Design and Motion Systems

-   Central tokens for color, typography, spacing, radius, elevation,
    components and states.
-   Central motion tokens for durations, easing/curves, stagger, page
    transitions and interaction feedback.
-   Shared semantic definitions across platforms;
    generated/platform-specific outputs are acceptable.
-   No scattered hard-coded colors or animation durations in feature
    code.
-   Reusable motion components, not one-off animations.
-   Skeletons, empty states, success/error feedback, chart motion, rest
    timer and workout feedback.
-   Reduced-motion support with equivalent usable static states.
-   WCAG AA contrast where applicable; minimum 44dp touch targets.
-   RTL/Arabic and English support.
-   Performance budget and profiling on a mid-range Android device.

### Spartan Warrior

-   Existing `CustomPaint` implementation is the Release 1.0 starting
    point unless audit proves otherwise.
-   Use a documented state machine driven by real training/progress
    events (e.g. idle, ready, training, rest, set-done, PR, milestone,
    returning).
-   No fabricated progress or achievements.
-   AI-specific Warrior states are post-release.
-   Rive/Lottie is optional, not a prerequisite; justify before
    adopting.

------------------------------------------------------------------------

## 4. Audited starting baseline

These are reported findings from the read-only Master Audit on
2026-11-01. Re-verify relevant facts before relying on them.

### Reported checks

-   Backend SQLite suite: 260 passed, 0 failed, 1,311 assertions.
-   Flutter analysis: no issues; Flutter tests: 59 passed.
-   Flutter 3.47.8 stable reported.
-   87 non-vendor routes.
-   Development DB reported as `one_more_rep` at `127.0.0.1`, PostgreSQL
    18.6; read-only inspection only.
-   Pending migration:
    `2026_11_01_000001_add_one_active_relationship_per_trainee_index`.
-   Earlier dry run found no duplicate active relationships.
-   PostgreSQL integration suite not run; resetting `one_more_rep_test`
    requires explicit approval.
-   Git HEAD reported `fc912cd`; 95 uncommitted paths; nothing staged.
    Stabilization work Fix-1 through Fix-7b reported uncommitted.
-   Whole-backend Pint reportedly fails on
    `app/Http/Middleware/EnsureUserHasRole.php` formatting and UTF-8 BOM
    in `config/dev.php`; changed files reportedly pass.
-   Audit reported no project files, database data, or Git state
    changed; tests wrote only ignored cache/build folders.

### Reported implemented

-   Sanctum authentication, admin-only account provisioning,
    invitations, password reset.
-   Role/tenant isolation and Admin-managed Coach--Trainee assignment.
-   Exercise library lockdown and Super Admin exercise API.
-   Coach programs, assignments, sessions/sets, cardio, measurements,
    analytics.
-   Audit logging.
-   Flutter sign-in/session restore/sign-out; Train, Cardio and Progress
    use real APIs.
-   Dark Spartan design tokens on web and Flutter; partial Flutter
    motion foundation and Spartan Companion.
-   Basic Admin stats/user management; Coach dashboard is read-only.

### Reported missing/incomplete

-   Coach/Trainee subscriptions and backend enforcement.
-   Activation codes, discounts, manual payment verification, receipts.
-   Independent trainee workout logging; schema reportedly requires
    coach assignment.
-   Dated schedule/calendar and five schedule statuses.
-   Personal records and achievements backend.
-   Exercise request/approval workflow.
-   Nutrition plans.
-   Notifications/reminders/expiry jobs.
-   Coach Dashboard program management, assignments, requests,
    nutrition, adherence, subscription-aware UI.
-   Full Super Admin operations UI.
-   Flutter Library, Programs, Profile, Subscriptions and Nutrition
    reportedly use mock repositories; registration calls removed
    `/auth/register`; guest demo mode exists.
-   Production infrastructure, CI,
    HTTPS/mail/queue/scheduler/monitoring/backups.
-   Android release signing; debug signing key reportedly used.
-   Web motion and shared tokens incomplete.

### Reported open security/engineering findings

-   Demo credentials exist in committed Git history; rotate dev/shared
    credentials. No history rewrite without approval.
-   `opencode.json` is tracked and was not inspected for secrets.
-   Subscription enforcement absent.
-   User FKs reportedly cascade on delete; model-level guard does not
    prevent query-builder deletes.
-   Trusted proxy/host config and security headers absent.
-   Flutter token reportedly stored in SharedPreferences in plaintext;
    secure storage and HTTPS needed.
-   Session revocation depends on database session driver.
-   Legacy coach-directory/request routes may expose coach directory
    data to trainees; re-check.
-   Email verification route needs review.
-   Sanctum `token_prefix` reportedly duplicated and expired tokens are
    not pruned.
-   Invite reset flow, super-admin operational tooling, audit-log
    pagination/filtering, and guest demo mode need review.
-   Cross-coach visibility of measurements/cardio recorded before
    current coach assignment needs a product decision.
-   Trainees reportedly have delete endpoints for
    sessions/cardio/measurements; reconcile with history policy.
-   PostgreSQL locking, partial indexes, constraint error mapping and FK
    restrictions are unverified.
-   Docs/status tables are stale.

### Reported schema blockers

-   `workout_sessions.workout_assignment_id` and
    `workout_programs.coach_id` reportedly `NOT NULL`, blocking
    independent trainee-owned training.
-   Program days are weekday indexes 1--7, not dated schedule entries.
-   `workout_sets.reps` reportedly requires a value; no exercise metric
    type for timed/distance movements.
-   Cardio-as-muscle-group overlaps with cardio sessions.
-   Likely new domains: plans/subscriptions, activation codes,
    discounts, payment verification, receipts/lines, nutrition, schedule
    entries, personal records, cardio programs, exercise requests.
    Design against actual schema and approved rules, not this list
    alone.

------------------------------------------------------------------------

## 5. Release 1.0 phase roadmap

This is a dependency plan, not blanket permission. Split phases further
when scope/risk requires it.

### M0 --- Baseline lock-in and PostgreSQL verification

#### M0-A --- Git & Security Baseline Audit (read-only)

-   Re-check branch, HEAD, staged/unstaged/untracked files and diffs.
-   Classify changes into pre-existing user work, stabilization work,
    generated/cache files, and unknown changes. Never infer from
    filenames alone.
-   Inspect `opencode.json` and tracked configuration for secrets;
    report redacted findings.
-   Identify committed demo credentials and exposure/rotation
    requirements.
-   Produce focused commit plan, preserving pre-existing user changes
    separately.
-   Verify legacy duplicate relationship retention rule: prefer active
    Primary; if multiple Primary, retain oldest; if none Primary, retain
    oldest active; use ID as deterministic tie-breaker. Do not apply
    cleanup.
-   **No edits, commits, pushes, credential changes, or history
    rewrite.**
-   Exit: user reviews findings and approves any next state-changing
    action.

#### M0-B --- PostgreSQL Test Readiness

-   Inspect test configuration and exact DB names/hosts.
-   Prove test commands cannot target `one_more_rep`.
-   Propose backup command, destination, and verification procedure.
-   Propose isolated test DB reset only after disclosing exact target
    and destructive impact.
-   Run non-destructive checks only until separately approved.
-   Exit: test environment and backup/reset approvals explicitly
    obtained.

#### M0-C --- PostgreSQL Integration and Pending Migration

-   After approvals, run approved backup and verify it.
-   Reset only the approved test DB.
-   Run PostgreSQL integration suite and record failures.
-   Add integration tests for assignment concurrency, partial unique
    index violation mapping, exercise FK violation mapping, and session
    deletion/revocation paths where appropriate.
-   Review pending index migration using `migrate:status`,
    `migrate --pretend`, and SQL/index verification.
-   Run migration only after separate approval; verify actual PostgreSQL
    index definition and behavior.
-   Do not apply legacy cleanup unless dry run and approved retention
    algorithm are both verified.
-   Exit: PostgreSQL suite and migration evidence reviewed.

#### M0-D --- History Protection and Stabilization Acceptance

-   Design FK `RESTRICT`/archive protections from actual FK inventory.
-   Assess PostgreSQL transaction behavior, deployment ordering, data
    impact and rollback.
-   Do not run FK migration without separate approval.
-   Reconcile open M0 security issues and update docs.
-   Prepare focused commits; commit only after approval, no push.
-   Exit: explicit M0 acceptance.

### M1 --- Exercise Request Workflow

-   Coach requests missing exercise.
-   Super Admin reviews, approves/rejects with reason/status and audit
    trail.
-   Approved exercise enters global library; Coach cannot publish or
    bypass approval.
-   Preserve legacy references.
-   Implement API, policies, validation, services, web UI and tests.
-   PostgreSQL tests for constraints/transactions.
-   Exit: Coach request → Admin decision → approved exercise available
    to Coach.

### M2 --- Super Admin Operations Dashboard

-   Relationship management UI (assign/end, preserve history).
-   Exercise library and request queue.
-   User detail/status management.
-   Audit log viewer with pagination and filters.
-   Permission boundaries and audit events.
-   Do not add subscription/payment UI before domain implementation.
-   Exit: Admin can operate implemented account, relationship and
    exercise workflows through UI.

### M3 --- Training Model V2

-   Resolve independent trainee logging and trainee-owned programs
    according to approved scope.
-   Design ownership/assignment semantics without breaking Coach
    programs/history.
-   Add dated schedule entries and statuses: Scheduled, Completed, Rest
    Day, Missed, Canceled.
-   Define timezone-aware missed-workout transition with user approval.
-   Define exercise metric types from product decisions; do not assume
    list is final.
-   Decide cardio program structure and reconcile current
    representation.
-   Implement personal-record rules and history.
-   Preserve existing data; PostgreSQL concurrency/constraint tests.
-   Exit: Coach-led and independent trainee journeys work without
    breaking history.

### M4 --- Subscription Core

-   Define separate Coach and Trainee plans/subscriptions.
-   Store price/currency snapshots; later plan price changes must not
    rewrite history.
-   Implement approved lifecycle and expiry scheduler.
-   Enforce subscriptions on backend routes.
-   Coach expiry: block management; preserve eligible trainee execution
    of existing programs.
-   Trainee expiry: allow login and own-history viewing; disable only
    approved protected features.
-   Renewal restores permissions.
-   Test every protected backend route.
-   Exit: server-side enforcement is consistent across API, web and
    mobile.

### M5 --- Activation Codes, Discounts, Payments and Receipts

-   Admin-only secure single-use codes; hash codes at rest where
    appropriate.
-   Prevent double redemption including concurrent requests.
-   Individual Super Admin-granted discounts; keep discount and
    activation separate.
-   Manual payment verification only unless scope is explicitly changed.
-   Store evidence/reference, reviewer, timestamps, decision and audit
    trail.
-   Receipt with price line, separate negative discount line and final
    amount.
-   Decide numbering, currency, rounding, correction/refund policy and
    code/discount interaction first.
-   Exit: auditable purchase/verification/activation journey works
    without gateway integration.

### M6 --- Coach Dashboard Management

-   Program builder/editing and assignment.
-   Exercise request submission/status.
-   Nutrition management once M7 exists.
-   Adherence/analytics based on dated schedules.
-   Subscription-aware UI consistent with backend enforcement.
-   Coach sees only own current trainees and authorized history.
-   Exit: Coach manages permitted trainee training workflows end-to-end.

### M7 --- Nutrition

-   Coach-created and trainee-created plans.
-   Explicit source: coach, trainee, AI (AI source reserved; generation
    disabled).
-   Define meal/item structure, macros, calories, quantities and
    ownership before schema work.
-   Access control, history and subscription rules.
-   Exit: create, assign/view and update plans according to approved
    permissions.

### M8 --- Spartan Design & Motion Foundation

-   Audit existing tokens/assets before refactor.
-   Canonical token spec and platform outputs.
-   Flutter and web motion tokens/components.
-   Reduced-motion support throughout.
-   Skeletons, empty states, success/error feedback, transitions,
    charts, rest timer and workout feedback.
-   Warrior state machine driven by real events.
-   RTL/Arabic and English, contrast, touch targets.
-   Profile mid-range Android performance and define measurable
    frame/jank budget.
-   No feature-screen redesign before design-system approval.
-   Exit: foundation accepted on web and Flutter.

### M9 --- Flutter Foundation

-   Remove public registration and release guest/mock mode.
-   Secure token storage and HTTPS-configured environments/flavors.
-   Replace hard-coded API URL.
-   Standardize API errors/loading/auth expiry.
-   Replace mock repositories on release paths with real APIs.
-   App name, launcher icon and splash branding.
-   Hide/disable AI Trainer for Release 1.0 unless scope changes.
-   Dependency additions require approval.
-   Exit: Flutter connects securely to real backend without production
    mock paths.

### M10 --- Flutter Trainee Features

-   Workout execution, set logging, rest timer and feedback.
-   Calendar and schedule states.
-   History, PRs, cardio and measurements.
-   Coach relationship section according to permissions.
-   Subscription status and activation-code redemption.
-   Nutrition view.
-   No mock data in release journeys.
-   Exit: trainee journeys tested against backend.

### M11 --- Achievements & Warrior Reactions

-   Approved rule-based achievements only.
-   Ensure achievements derive from valid data and cannot be trivially
    duplicated.
-   Warrior reacts to real training, rest, PR and milestone states.
-   No AI-driven states or AI Coach in Release 1.0.
-   Exit: accurate, accessible, reduced-motion-compatible and tested.

### M12 --- Production Infrastructure & Hardening

-   Hosting/region, domain, mail, monitoring, backup storage and CI
    require user approval.
-   HTTPS, trusted hosts/proxies, security headers, secrets management.
-   Real mail, queue worker and scheduler.
-   Backup/restore drill, logging and monitoring.
-   CI for tests, formatting, static analysis and builds.
-   Deployment, rollback and incident procedures.
-   Production session/token configuration and Sanctum pruning.
-   Exit: staging passes security, backup/restore and operational
    checks. Production deployment needs separate approval.

### M13 --- Android Release Readiness

-   Production application ID/name, launcher icon and splash assets.
-   Release signing key stored securely; never commit it.
-   Privacy policy, Data Safety declarations, permissions and
    data-collection review.
-   Store listing/assets.
-   Internal testing track and install/upgrade testing.
-   No public rollout without explicit approval.
-   Exit: signed Release Candidate available for internal testing.

### M14 --- Release Candidate QA

-   Full backend SQLite and PostgreSQL suites.
-   Flutter analyze, tests, build and integration/E2E coverage.
-   Coach, trainee, Super Admin and subscription edge-case journeys.
-   Security review and authorization matrix.
-   Migration/backup/restore validation.
-   Performance/load testing using project load-test plan if valid.
-   Manual UX, RTL, accessibility and reduced-motion review.
-   Verify no mock data/debug credentials in release paths.
-   Produce go/no-go report with residual risks.
-   Exit: explicit user release sign-off. No automatic
    deployment/publication.

------------------------------------------------------------------------

## 6. Post-Release --- excluded from Release 1.0

Unless explicitly re-approved, do not implement: - AI Coach / AI Trainer
functionality. - AI Nutrition Builder or AI-generated meal plans. -
Advanced AI model orchestration / production Ollama integration. -
AI-driven Warrior states. - Advanced challenges and leaderboards. -
Coach--trainee messaging. - Wearables and non-essential third-party
integrations. - iOS release (not configured/verified in audit). -
Rive-based Warrior renderer unless separately justified and approved.

------------------------------------------------------------------------

## 7. Mandatory testing and review strategy

### Backend

-   Unit tests for domain rules/calculations.
-   Feature tests for HTTP/API, validation, authentication and
    authorization.
-   PostgreSQL integration tests for locks, partial indexes,
    constraints, transactions and race conditions.
-   Regression tests for historical records and legacy program/exercise
    compatibility.
-   Negative tests for forbidden role access and cross-tenant access.

### Flutter

-   Unit tests for repositories, state/view models and business logic.
-   Widget tests for key UI/loading/error/empty states.
-   Integration tests for critical journeys against controlled backend.
-   `flutter analyze` and release-mode build checks.
-   Secure storage, token expiry, network failure and RTL tests.

### Web dashboards

-   Feature tests for role boundaries and validation.
-   Browser/E2E tests for critical Admin/Coach workflows where
    infrastructure supports them.
-   Responsive layout, keyboard accessibility, RTL and reduced-motion
    checks.

### Security

-   Independent review for authentication, authorization, subscriptions,
    activation codes, payments, personal data, file handling if added,
    and production config.
-   Test IDOR/BOLA, cross-coach access, privilege escalation,
    replay/double redemption, race conditions, mass assignment, unsafe
    deletion and secret exposure.
-   A reviewer summary is not proof; inspect findings and their
    disposition.

### Definition of Done

A phase is complete only when: 1. Requirements and acceptance criteria
are met. 2. Changes are limited to the approved phase. 3. Relevant tests
pass; unrun tests are listed. 4. PostgreSQL is tested for
PostgreSQL-specific behavior; SQLite alone is insufficient. 5. Static
analysis and formatting pass for touched code; pre-existing whole-repo
failures are separately reported. 6. Security review is completed for
sensitive changes. 7. Docs and relevant architecture/ERD/status records
are updated. 8. No mock data remains in the release path for the
feature. 9. Git diff/status is reviewed; no unrelated work is lost. 10.
The owner receives an evidence-based report; the agent then continues
automatically to the next eligible phase unless an explicit approval
gate, unresolved essential decision, or critical blocker applies.

A green suite is necessary but not sufficient. It does not prove absence
of all defects. Never claim "zero bugs" or "bug-free."

------------------------------------------------------------------------

## 8. Required phase completion report

At each phase end, provide: 1. Phase and objective. 2. Outcome: PASS /
PASS WITH KNOWN LIMITATIONS / BLOCKED / FAIL. 3. Acceptance criteria
completed. 4. Files changed, grouped by
backend/database/Flutter/web/docs/config. 5. Database impact: engine,
target, migrations, backup and data impact. 6. Commands executed. 7.
Test results: exact totals, failures, skips and environment. 8. Static
analysis and formatting. 9. Independent review: findings, severity,
fixes and accepted risks. 10. Security and business-rule verification.
11. Git status: branch, HEAD, staged/unstaged/untracked summary. 12.
Known limitations and NOT VERIFIED items. 13. Rollback/recovery notes.
14. Next eligible phase and whether it can proceed automatically. 15.
Any approval gates / blockers, with exact proposed actions. 16. Commit
hash and GitHub push verification. Continue to the next eligible phase
after reporting; do not wait for routine phase-by-phase approval.

------------------------------------------------------------------------

## 9. Progress Register

Update status only with evidence. Do not mark a phase accepted merely
because implementation is finished.

  -----------------------------------------------------------------------
  Phase                   Status                  Acceptance evidence
  ----------------------- ----------------------- -----------------------
  Master Audit            COMPLETE --- report     Read-only audit,
                          reviewed                2026-11-01

  M0-A Git & Security     COMPLETE --- report reviewed 2026-11-01                 
  Baseline Audit                                  

  M0-B PostgreSQL Test    BLOCKED / APPROVAL      Guards fixed + unit
  Readiness               REQUIRED (backup, test  tested 2026-11-01; see
                          DB reset)               docs/EXECUTION_STATE.md

  M0-C PostgreSQL         BLOCKED / APPROVAL      Depends on M0-B
  Integration & Pending   REQUIRED                approvals
  Migration                                       

  M0-D History Protection IN PROGRESS --- FK     FK proposal in
  & Stabilization         migration approval      docs/database/
                          pending                 FK_HISTORY_PROTECTION_PROPOSAL.md
  Acceptance                                      

  M1 Exercise Request     PASS WITH KNOWN         SQLite 286 passed;
  Workflow                LIMITATIONS --- PG      security review fixed;
                          tests written, not run  see EXECUTION_STATE

  M2 Super Admin          COMPLETE                ddce1d2; SQLite 294
  Operations Dashboard                            passed; security review
                                                  fixed

  M3 Training Model V2    PASS WITH KNOWN         f5324d7 + M3b; SQLite
                          LIMITATIONS --- PG      361 passed; security
                          tests not run           reviews fixed

  M4 Subscription Core    PASS WITH KNOWN         SQLite 429 passed;
                          LIMITATIONS --- PG      security review fixed
                          not run                 

  M5 Activation Codes,    PASS WITH KNOWN         SQLite 496 passed;
  Discounts, Payments &   LIMITATIONS --- PG      security review fixed
  Receipts                not run                 

  M6 Coach Dashboard      PENDING                 
  Management                                      

  M7 Nutrition            PENDING --- decisions   #15-16
                          approved                

  M8 Spartan Design &     PENDING --- design      
  Motion Foundation       sign-off required       

  M9 Flutter Foundation   PASS WITH KNOWN         2467b19; flutter test
                          LIMITATIONS             70 passed; security
                                                  review fixed

  M10 Flutter Trainee     PENDING                 
  Features                                        

  M11 Achievements &      PENDING --- rules       #17
  Warrior Reactions       approved                

  M12 Production          PENDING ---             
  Infrastructure &        vendor/hosting approval 
  Hardening               required                

  M13 Android Release     PENDING ---             
  Readiness               signing/store approval  
                          required                

  M14 Release Candidate   PENDING --- final       
  QA                      go/no-go required       
  -----------------------------------------------------------------------

------------------------------------------------------------------------

## 10. Instructions for every Claude Code session

This playbook has already been initialized and M0-A has already been
audited. Do not repeat M0-A unless a later change requires a targeted
re-audit.

At the start of every session:

1. Read `docs/EXECUTION_STATE.md` if it exists.
2. Read this playbook and relevant repository instructions.
3. Inspect `git status`, branch, HEAD, recent commits, and actual code.
4. Verify the last recorded checkpoint; do not trust the state file
   without checking the repository.
5. Identify the earliest incomplete, unblocked task.
6. Begin implementation immediately. Do not produce another general
   roadmap or repeat completed audits.
7. Continue autonomously through eligible phases under Section 1.
8. Stop only for an explicit approval gate, an essential unresolved
   product decision, a critical safety issue, or Release 1.0 completion.

M0-A is complete based on the read-only audit report dated 2026-11-01.
M0-B is the next planned phase, subject to verifying prerequisites.


------------------------------------------------------------------------

## 12. Usage-aware execution, daily limits, and safe checkpoints

This section is mandatory throughout the project. It preserves work
before context or usage exhaustion; it does not bypass account limits
or keep Claude running after the computer or process stops.

### A. Usage and context awareness

- Monitor only usage / context indicators actually exposed by Claude Code.
- Never invent a remaining-usage percentage or claim account-level
  daily quota access when unavailable.
- Do not waste usage repeatedly querying status. Check at natural
  boundaries: before substantial tasks, after milestones, and when
  context / usage warnings appear.
- Estimate the next task's size. Do not start a large task if there may
  not be enough capacity to finish or safely checkpoint it.
- Prefer small bounded batches and concise agent reports. Never weaken
  quality, tests, security, or correctness to save tokens.

### B. Reserve capacity

Do not wait for the literal last token. When context / usage is low,
when a warning appears, or when remaining capacity may not cover both
the current atomic task and a safe handoff, stop starting new work.

Reserve capacity for:
- Finishing or safely stopping the current operation.
- Updating `docs/EXECUTION_STATE.md` and the Progress Register.
- Essential checks where feasible.
- Reviewing `git status` and the exact diff.
- Scanning changed / staged files for secrets.
- Creating a safe checkpoint commit and pushing where safe and possible.
- Producing a concise handoff report.

### C. Checkpoint frequency

Checkpoint:
1. After every completed milestone.
2. After substantial independently useful implementation batches.
3. Before a predictable context / usage stop.
4. Before voluntarily ending a session.

Avoid noisy commits for trivial edits. Group related work coherently.

### D. Safe-stop procedure

When capacity is getting low or a usage limit is reached:

1. Stop starting new tasks immediately.
2. Finish the current atomic operation if safe; otherwise leave it
   recoverable and record exactly what remains incomplete.
3. Save completed work and identify modified / untracked files.
4. Update `docs/EXECUTION_STATE.md` with the exact milestone, task,
   current state, next action, tests, blockers, and Git state.
5. Update the Progress Register without falsely marking incomplete
   work complete.
6. Run essential checks only if sufficient capacity remains.
7. Review the diff and scan for secrets before staging.
8. Commit only coherent, safe, accurately described work. Use a
   `checkpoint:` commit message for incomplete but recoverable work.
   Never represent a checkpoint as a completed milestone.
9. Push to the existing `origin` / current branch if authentication,
   capacity, and safety checks permit.
10. Verify the push. If it is unavailable or unsafe, preserve local
    work and report that it was not pushed.
11. Stop implementation and provide the handoff report.

Never discard user work to make the tree clean. Never stage unrelated
changes. Never commit secrets, broken experiments, or changes whose
ownership is unclear. A safe local checkpoint is preferable to an
unsafe push.

### E. Persistent continuation record

Maintain `docs/EXECUTION_STATE.md` as the concise continuation record.
Create it if missing. Update it after every milestone and safe checkpoint.

It must contain:
- Last updated date / time, current branch, and HEAD.
- Current milestone and phase.
- Completed milestones with commit hashes.
- Current task and precise implementation status.
- Exact next task / command or file area to resume.
- Files changed and whether changes are committed / pushed.
- Tests run, exact outcomes, and tests not run.
- Known failures, risks, and unresolved decisions.
- Approval gates awaiting the owner.
- Last verified GitHub push status.
- Short instructions for a new session.

Do not copy the entire playbook into this file. Keep only the state
needed to resume accurately.

### F. Mandatory handoff report on every stop

When stopping because of context / usage limits, provide:

**Execution checkpoint**
- Current milestone / phase:
- Last completed task:
- Exact stopping point:
- Next task:
- Implementation status:
- Tests run and results:
- Known failures / risks:
- Files changed:
- Local checkpoint commit:
- GitHub push status:
- Approval gates:
- Usage / context signal actually observed, or state that it was
  unavailable:

State clearly that execution is paused, progress is recorded in
`docs/EXECUTION_STATE.md`, and a new Claude Code session must resume
from that record after the daily limit resets.

### G. Resume after daily reset or computer shutdown

Claude Code cannot be assumed to keep running after laptop shutdown,
process exit, or usage exhaustion. It cannot guarantee automatic
detection of a daily reset or automatic restart.

When the owner starts a new session:

1. Read `docs/EXECUTION_STATE.md` and this playbook.
2. Inspect actual Git status, branch, HEAD, and recent commits.
3. Verify local and remote checkpoint state.
4. Compare the recorded state with actual files and tests.
5. Resume at the exact next incomplete task without repeating work.
6. Continue autonomous sequential execution under Section 1.

If the state file is missing or stale, reconstruct state from Git and
the actual code before editing. Never assume uncommitted work was saved
or pushed.

------------------------------------------------------------------------
