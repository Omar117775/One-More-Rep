# One More Rep — Release 1.0 Product Decisions

**Status:** Owner-approved product requirements  
**Scope:** Release 1.0  
**Purpose:** Authoritative decisions for implementation of milestones M3, M4, M5, M7, M11, and related items.

> Implementation rule: These decisions are approved requirements. Do not ask the owner to re-approve routine implementation details already specified here. Preserve existing project architecture and historical data. Existing safety and approval gates remain in force.

---

## M3 — Training Model V2

### 1. Missed workout

**Decision: Approved.**

A `Scheduled` entry becomes `Missed` when no session is completed by the end of its scheduled date.

- Use the trainee's profile timezone, stored as an IANA timezone identifier (for example, `Africa/Cairo`).
- Evaluate missed entries using an hourly scheduler.
- `Rest Day` and `Canceled` entries must never become `Missed`.
- The transition must be idempotent and safe to run repeatedly.
- Date-boundary calculations must use the trainee's timezone, not the server timezone.

### 2. Independent trainees

**Decision: Approved.**

Trainees without an active coach may create their own programs and log sessions.

- Trainee-owned programs are private and visible only to their owner.
- They are not automatically visible to a future coach.
- Sharing with a future coach is outside Release 1.0.
- Backend authorization must enforce ownership.

### 3. Exercise metric types

**Decision: Approved with clarification.**

Supported metric types:

- `weight_reps`: external resistance/weight and repetitions.
- `bodyweight_reps`: bodyweight repetitions, with support for recording additional external load where appropriate.
- `duration`: time-based exercises.
- `distance_duration`: distance and duration, primarily for cardio.

Rules:
- Each exercise has exactly one metric type.
- Validate fields required by the selected metric type.
- Do not change a metric type in a way that corrupts or misinterprets existing historical records.
- Historical sets and exercise records must remain interpretable if an exercise definition is later edited.

### 4. Cardio in programs

**Decision: Approved with clarification.**

Actual cardio activity remains recorded in the separate `cardio_sessions` log.

- A program day may contain a planned cardio item with target duration and/or distance.
- When the trainee completes that planned item, the resulting cardio session must have a clear relationship to the planned item.
- Avoid duplicate or disconnected records for the same activity.
- Preserve planned targets separately from actual completed values.

### 5. Personal records (PRs)

**Decision: Approved with clarification.**

Track per exercise:
- Maximum weight (any valid repetition count).
- Estimated one-repetition maximum using the Epley formula.
- Maximum repetitions at bodyweight.

Rules:
- Calculate PRs only from completed sessions.
- Recalculation must be idempotent and must not create duplicate PR records.
- Validate sensible repetition ranges before applying the Epley formula.
- Preserve the source session/set reference for each PR.
- Do not treat incomplete, canceled, or soft-deleted activity as a qualifying PR.

---

## M4 — Subscriptions

### 6. Trainee free/read-only boundary after expiry

**Decision: Approved with HTTP clarification.**

After a trainee subscription expires, the trainee may log in and view existing history, measurements, and profile.

The trainee may not log new training sessions, cardio sessions, or measurements, or access new coach programs and other subscription-protected features.

For blocked API operations, return HTTP `403` with machine-readable error code `subscription_expired`.

Do not delete or hide existing personal history merely because the subscription expired. Enforce this rule on the backend.

### 7. Coach expiry

**Decision: Approved.**

When a Coach subscription expires:
- The Coach cannot manage trainees.
- The Coach cannot create or edit programs.
- Existing Coach–Trainee relationships remain stored.
- Eligible trainees may continue executing existing assigned programs.
- Renewal restores the Coach's management privileges.
- Expiry does not automatically terminate relationships or delete historical data.

### 8. Flexible subscription plans

**Decision: Approved — replaces the earlier fixed-duration recommendation.**

Do not hardcode a fixed list of subscription durations such as 1, 3, 6, or 12 months.

Implement a flexible, Super Admin-managed subscription plan system. Super Admin must be able to create and manage **separate plans for Coaches and Trainees**. Each plan targets exactly one account type: `coach` or `trainee`. A Coach plan must not be selectable by a Trainee, and a Trainee plan must not be selectable by a Coach.

#### Plan management

Only Super Admin may create, edit, activate, deactivate, and manage plans and pricing.

Each plan must support:
- Plan name.
- Optional description.
- Target account type: `coach` or `trainee`.
- Duration type: `days`, `months`, or `years`.
- Duration value: a positive integer.
- Price.
- Currency.
- Active/inactive status.

Examples include 7 days, 15 days, 45 days, 1 month, 2 months, 6 months, 18 months, and 2 years. These are examples, not a fixed catalog. Super Admin may configure other valid durations.

#### Subscription snapshots

When a subscription is purchased or issued, preserve an immutable snapshot of:
- Plan name.
- Target account type.
- Duration type and value.
- Price.
- Currency.

Editing, repricing, renaming, or deactivating a plan must not change existing subscriptions, expiry dates, or historical receipts.

#### Duration calculation

- Use calendar-aware calculations for months and years.
- Handle month-end dates and leap years deterministically.
- Document and test the rule when the target day does not exist in the destination month (for example, adding one month to January 31).
- Store and calculate timestamps consistently, using the user's configured timezone where date-based business rules require it.
- Reject zero or negative durations.
- No grace period by default.

#### Account-type separation

- Coach and Trainee plans are separate offerings with independently configurable names, durations, and prices.
- A plan is never implicitly valid for both account types.
- Enforce target account type in backend validation and authorization, not only in the UI.
- Plan management and subscription pricing remain exclusively under Super Admin control.

---

## M5 — Activation Codes, Discounts, Payments, and Receipts

> **Superseded 2026-11-19 (owner-approved).** The purchase flow in §10 (manual Vodafone Cash / bank transfer with admin approval), §12 (id-based fixed/percent discounts) and §13 (activation codes issued after approval) is replaced by Paymob online checkout and super-admin percentage discount vouchers (15%-100%, zero-value activation without Paymob, verified webhooks, refunds). The text below is kept as the historical record of the legacy flow, whose records remain valid history. Current rules: `AGENTS.md` (Subscriptions, Payments and Vouchers) and `docs/architecture/PAYMENTS.md`.

### 9. Currency and monetary precision

**Decision: Approved.**

- Default currency: EGP.
- Use two decimal places.
- Use half-up rounding.
- Avoid binary floating-point arithmetic for monetary calculations; use decimal or integer-minor-unit representation.
- Preserve currency and amount snapshots on financial records.

### 10. Payment methods and evidence

**Decision: Approved.**

Supported Release 1.0 payment methods:
- Vodafone Cash.
- Bank transfer.

Payment verification is manual and performed by an authorized Super Admin.

Required payment evidence fields:
- Payer phone number or account identifier.
- Transaction reference.
- Amount.
- Transaction date.

Screenshot upload is optional.

Security requirements:
- Payment evidence and screenshots must not be publicly accessible.
- Enforce authorization on viewing and downloading evidence.
- Validate uploaded file type and size.
- Do not store sensitive payment evidence in a public web directory.

### 11. Receipt numbering

**Decision: Approved.**

Format: `OMR-YYYY-000001`

- Sequential numbering resets per calendar year.
- Issue the receipt number on admin approval.
- Number allocation must be concurrency-safe.
- Do not reuse numbers after a receipt is voided.
- Preserve the original receipt and its number permanently.

### 12. Discounts

**Decision: Approved.**

- At most one active discount may apply to a purchase.
- A discount may be a fixed amount or a percentage.
- The final payable amount must never be below zero.
- Discounts cannot be combined with an activation code.
- Store a snapshot of the applied discount and calculation on the financial record.
- Enforce discount eligibility and limits on the backend.

### 13. Activation code and payment relationship

**Decision: Approved.**

- Issue an activation code only after payment approval.
- Tie each code to one specific trainee and one specific plan.
- A code is single-use.
- An unredeemed code expires 30 days after issue.
- Validate trainee, plan, expiry, and redemption state on the backend.
- Redemption must be atomic to prevent concurrent reuse.
- An activation code is not a discount and does not replace payment approval.

### 14. Refunds and receipt corrections

**Decision: Approved.**

- No in-app refunds in Release 1.0.
- An authorized admin may void a receipt with a mandatory reason.
- Preserve the original receipt unchanged.
- Create a separate auditable void record.
- Do not silently delete or rewrite financial history.
- Any subscription or activation-code correction must be explicitly recorded and auditable.

---

## M7 — Nutrition

### 15. Nutrition structure

**Decision: Approved.**

Structure: `Plan → Days (or Every Day) → Meals → Items`

Each item includes:
- Food name.
- Quantity.
- Unit.
- Calories (kcal).
- Protein.
- Carbohydrates.
- Fat.

Rules:
- No food database is required in Release 1.0.
- Food items are entered as free-form values.
- Nutritional values are stored per item and associated with the specified quantity.
- Validate non-negative quantities and nutritional values.
- Preserve historical nutrition plans and items.

### 16. Nutrition editing permissions

**Decision: Approved.**

- A Coach may edit nutrition plans they created for their active trainees.
- A Trainee may edit only their own trainee-created plans.
- Source must be one of `coach`, `trainee`, or `ai`.
- `ai` is created only by the server-side AI adoption path (owner decision 2026-11-04, see the end of this file); it is never accepted from a client.
- Backend authorization must enforce ownership and active Coach–Trainee relationships.
- A Coach cannot edit another Coach's plans.

---

## M11 — Achievements

### 17. Achievement rules

**Decision: Approved with weekly-target clarification.**

Release 1.0 achievements:
- First completed workout.
- 10 completed workouts.
- 50 completed workouts.
- 100 completed workouts.
- 4-week streak.
- First personal record.
- 10 personal records.

Rules:
- Each achievement is earned once per user.
- Only completed workouts count toward workout-count achievements.
- Only qualifying PRs count toward PR achievements.
- Achievement awarding must be idempotent.
- A user must not receive duplicate awards when jobs or calculations are rerun.

#### Weekly streak definition

- The weekly target is the number of training days specified in the trainee's applicable active program for that week.
- A week meets its target when the trainee completes at least that number of qualifying training days during the applicable week.
- Rest days do not break a streak.
- A missed required training day breaks the streak.
- Week boundaries respect the trainee's profile timezone.
- Define and test behavior for weeks with no active program or a program change during the week; do not silently invent a target. Use an explicit, documented fallback or treat the week as ineligible for streak evaluation.

---

## Other Release 1.0 Decisions

### 18. Trainee delete endpoints for sessions, cardio, and measurements

**Decision: Approved.**

Replace trainee-facing hard deletes with soft deletes.

- Preserve underlying records in the database.
- Exclude soft-deleted records from active calculations, dashboards, and current history views where appropriate.
- Preserve audit history, including who deleted the record and when.
- Do not physically delete historical records as part of routine application behavior.
- Restrict restoration and administrative access according to backend authorization.
- Ensure relationships and historical references remain valid.

### 19. Legacy Coach-private exercises

**Decision: Approved.**

- Legacy Coach-private exercises remain visible in read-only form to their original creator.
- They must not become globally visible or editable by other Coaches.
- They cannot be published through a private bypass.
- New global exercises must follow the Super Admin exercise library approval workflow.
- Preserve historical references to legacy exercises.

---

## Implementation and Release Governance

1. Treat this document as the approved Release 1.0 product-decision source.
2. Update the execution state and Progress Register to reflect these decisions.
3. Implement milestones in dependency order and preserve existing completed work.
4. Enforce business rules in the backend; frontend restrictions are supplementary.
5. Add migrations and tests for approved behavior.
6. Preserve historical records and existing user data.
7. Run relevant tests, full test suites where feasible, formatting, static analysis, and security reviews.
8. Record actual test results. Clearly distinguish SQLite results from PostgreSQL results.
9. Review diffs and scan for secrets before commits and pushes.
10. Continue autonomously through unblocked implementation tasks without asking for routine approval.
11. Existing safety gates remain in force for destructive database operations, credential rotation, session/token revocation, Git history rewriting, force pushes, deployment, publication, and irreversible external actions.
12. Do not claim a milestone is complete until its acceptance criteria and verification have passed.

---

## Implementation interpretations (recorded 2026-11-01, derived from the decisions above)

Details the decisions leave open, resolved conservatively during implementation. The owner can override any item. Each one is reversible without data loss.

- **I-1 Coach purchases (#7, #13):** Coaches use the same manual payment flow (#10). On approval the coach subscription is created directly, with no activation code (#13 ties codes to a trainee). Discounts are trainee-only (§2: "to a specific trainee").
- **I-2 Zero final amount (#12):** A discount may reduce the final amount to exactly 0. That purchase still needs admin approval, but no transaction reference, payer identifier or evidence is required.
- **I-3 Discount reuse (#12):** Each discount is single-use. It is reserved by one submitted payment and consumed on approval. Rejection releases it.
- **I-4 Void effects (#14):** Voiding a receipt does not automatically cancel the subscription or revoke a code. Corrections are separate, explicit, reasoned and audited admin actions.
- **I-5 Renewal while active (#8):** A new subscription is stacked. It starts when the latest active or scheduled subscription ends, with no overlap.
- **I-6 Receipt year (#11):** The year comes from the approval timestamp in the business timezone (config `app.business_timezone`, default `Africa/Cairo`).
- **I-7 Money storage (#9):** Amounts are stored as integer minor units (piastres) and percentages as basis points. Half-up rounding is done in one money helper.
- **I-8 Trainee with a coach (#2):** A trainee who gains a coach keeps read, update and logging access to their own programs, but cannot create new own programs while the coach relationship is active.

---

## Owner decisions 2026-11-02 (authoritative; supersede playbook §2 "at most one active Coach" and interpretation I-8)

**A. Multiple coaches.** A trainee may have several active coaches at the same time. Each coach has an isolated workspace and sees only their own trainees and the data their entitlement authorizes.

**B. Independent service entitlements.** Workout Coaching and Nutrition Coaching are separate entitlements attached to a specific coach relationship (workout only, nutrition only, or both). Neither ever grants the other. Enforced in the backend.

**C. Independent trainee.** Personal workout functionality (catalog, own programs, days, exercises, targets, sessions, history, progress) needs no coach or service entitlement. Personal programs coexist with coach-assigned programs. **I-8 is withdrawn**: having a coach no longer blocks own programs.

### Implementation defaults (assumed until the owner says otherwise)

- **D-1** The platform trainee subscription (#6) still governs app write access, including personal logging. "No coach subscription needed" means no coach/service entitlement is needed.
- **D-2** Existing active relationships receive **no** entitlement automatically. A dry-run-first admin command can grant `workout` (never `nutrition`) to them with a recorded reason. Running it requires owner approval.
- **D-3** Body measurements and basic profile (height, date of birth, sex) are readable by a coach holding **either** service with the trainee.
- **D-4** When a workout entitlement lapses, the trainee keeps executing already-assigned programs (consistent with #7). The coach loses reads/writes for that service. Nutrition history stays readable by the trainee.
- **D-5** Service entitlements are bought by the **trainee** through admin-managed service plans (price, duration per #8), or granted by a Super Admin with a reason. Same manual payment, discount, activation-code and receipt rules as M5.
- **D-6** `relationship_type` (primary/secondary) is kept for history but no longer has meaning. New relationships are written as `primary`.

---

## Owner decisions 2026-11-05 (authoritative)

- **E. Visual identity "Obsidian Gold" (final):** Obsidian Black #090A0C, Metallic Gold #C6A45C, Platinum Silver #D5D7DA, Graphite #25272B, Antique Gold #8B713C, Muted Gray #85898F, Deep Surface #141619. Balance about 80% black/graphite, 15% silver, 5% gold; gold is strategic only.
- **F. Full onboarding:** 7 screens (Welcome; Train With a Coach; Independent Workout Plans; Tracking & Performance Progress; Nutrition Planning; Chat with Spartan AI; Personal Fitness Journey). Shown on first launch, completion stored locally, replayable. Onboarding is not activation.
- **G. Public trainee registration** is now allowed. This **supersedes** "Public self-registration is disabled" (playbook §2). Coaches and Super Admins remain admin-created.
- **H. Strict activation gate:** a trainee cannot use any protected functionality or API until activated with a valid, user-bound, single-purpose activation code issued manually by the Super Admin (any communication or payment confirmation happens manually outside the application; see L). Codes activate only the issued services; there are no universal codes. **Existing legitimate users are grandfathered:** existing access is preserved and never auto-revoked.
- **I. Coach-specific pricing** for service plans, under Super Admin control.
- **J. Real progress tracking:** set history carries exercise-name snapshots and is never rewritten by plan edits. Corrections keep an audit trail. Comparisons are made only between equivalent configurations (same exercise and metric; reps are compared at the same weight).
- **K. Strictly sequential rest timer:** exactly one rest timer at a time; it never auto-starts the next interval; it is bound to a session, exercise and set; its state is persisted and restored, with no duplicates.


---

## Owner decision 2026-11-04: AI-generated plans may be saved as independent plans

**Decision: Approved by the owner (supersedes the "`ai` cannot be created in Release 1.0" line of decision #16).**

- AI-generated workout AND nutrition plans (Spartan AI) may be saved as the trainee's own, independent plans.
- Workout programs are marked `origin = 'ai'`; nutrition plans use `source = 'ai'`. Both are owned by the trainee, never assigned to a coach, and editable by the trainee like any own plan.
- `ai` is still never accepted from a client payload; it is written only by the server-side adoption path after the plan was re-validated.
- Details: `docs/architecture/SPARTAN_AI.md`.- **L. No messaging integration (owner clarification, 2026-11-05):** WhatsApp, or any other messaging channel, is not an application feature or technical integration. The application contains no deep links, intents, packages or configuration for it. Communication with users is a manual administrative business process outside the app. The activation workflow is: the trainee submits a request in the app → the Super Admin reviews it in the dashboard → the administrator handles communication or payment confirmation manually outside the app → the Super Admin issues a user-bound code → the trainee redeems it in the app → the backend validates it and activates the issued entitlements. All code security controls (user binding, single use, expiry, revocation, rate limiting, audit) remain.
- **M. Plan-based activation codes (owner, 2026-11-06; supersedes the user-bound part of H for new codes):** the trainee journey is register → view plans → read the plan's payment instructions → pay outside the app → enter a code for the selected plan → redeem. The Super Admin manages plans (any duration in days, price, currency, payment instructions, included services Workout and/or Nutrition) and generates any quantity of codes per plan. **Codes are not pre-assigned to an email or account.** Each code belongs to one plan, is unique, and is redeemable **once globally**. The first successful redemption binds it to that account. States are unused, redeemed, expired and revoked. Redemption is atomic, rate-limited and audited; the plaintext is never logged. The subscription starts at redemption (or stacks after an active one) and activates only the plan's included services. Existing subscribers keep full access. Design: `docs/architecture/PLAN_CODES.md`.
- **N. Exercise catalog scope (owner, 2026-11-06):** Release 1.0 imports only the 163 exercise **names** (with categories) for search and selection in workout plans. Descriptions, instructions, images, videos and content review are **not required** for Release 1.0. The drafted content file and the review workflow remain optional.
- **O. AI runtime and model (owner, 2026-11-09; supersedes the Groq recommendation in `AI_PROVIDER_EVALUATION.md`):** Ollama is the selected AI runtime, called only server-side and reachable only on a private network. The provisional default model is `qwen2.5:3b`, configured once (`OLLAMA_MODEL`). No paid external AI API is used in production. The 4B benchmark is not re-run on the owner's laptop, and no further large models are downloaded there. For food logging, the preview, quantity clarification and explicit user confirmation are mandatory. Food logs are never saved automatically, and the model never produces nutrition values. Details and benchmark: `docs/architecture/OLLAMA_RUNTIME.md`.
