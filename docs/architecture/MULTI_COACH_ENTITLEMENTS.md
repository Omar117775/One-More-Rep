# Multi-coach relationships and service entitlements

Status: approved product direction (owner, 2026-11-02; `docs/PRODUCT_DECISIONS_R1.md` "Owner decisions 2026-11-02", defaults D-1…D-6). Design by database-specialist, adopted as **hybrid H**. **Phase 1 implemented 2026-11-02** (migrations 2026_11_08_100001/100002, entitlement service layer, authorization switch, admin/trainee APIs, `coaching:grandfather-services`; SQLite feature suite and PostgreSQL integration suite green). **Not applied to the dev DB**: owner runs the rollout steps below. **Nutrition (M7) implemented 2026-11-02** (migrations 2026_11_09_100001..4, see `docs/architecture/NUTRITION.md`; not applied to the dev DB). Paid service plans (D-5) are implemented (phase 2, section 4a; migrations 2026_11_10_* not applied). Nothing is applied to the dev DB without owner approval.

## Model (hybrid H)

- **Platform subscriptions are unchanged** (`subscriptions`, `subscription_plans`). The trainee platform subscription governs app write access (#6, D-1). The coach platform subscription governs coach writes (#7, `subscription.active:coach`).
- **Service entitlements** live in a new `relationship_services` table: one row per (coach relationship, service, period), where service is `workout` or `nutrition`. Access is computed from dates. There are no status labels and no sync job.
- A coach may act on a trainee **for a service** only if all of these hold:
  - an **active relationship** (coach, trainee);
  - a **non-revoked entitlement** for that service covering *now*;
  - for writes, an active **coach platform subscription**.
- Why entitlements are not stored in `subscriptions`: that table enforces one active platform subscription per user, plus per-user stacking. Mixing service rows into it would let a service purchase grant platform access, which is a money and security hazard.

## Schema

### 1. `2026_11_08_100001_allow_multiple_active_relationships_per_trainee` (needs owner approval on the dev DB: drops 2 indexes)

- **Drop** both partial uniques that force one active coach per trainee:
  - `coach_trainee_relationships_one_active_per_trainee`, which is UNIQUE(trainee_id) WHERE status='active';
  - `coach_trainee_relationships_active_primary_unique`, which is UNIQUE(trainee_id) WHERE relationship_type='primary' AND status='active'.
- **Ensure** `coach_trainee_relationships_active_pair_unique` exists: (coach_id, trainee_id) WHERE status='active'.
- **Add** UNIQUE (id, coach_id, trainee_id) as a composite FK target for coach-owned nutrition plans.
- **down()** refuses if any trainee has more than one active relationship; otherwise it recreates both indexes.
- No data is touched.

### 2. `2026_11_08_100002_create_relationship_services_table`

- **Columns:**
  - `relationship_id` (FK RESTRICT)
  - `service` (workout|nutrition)
  - `starts_at` NOT NULL, `ends_at` NULL (NULL = open-ended)
  - `source` (admin_grant|grandfather|payment_approval|activation_code)
  - `payment_id` (FK RESTRICT, null), `plan_id` (FK RESTRICT, null)
  - `granted_by` (FK users, null), `grant_reason`
  - `revoked_at`, `revoked_by` (FK users), `revoke_reason`
  - timestamps
- **NULL-safe pgsql CHECKs:**
  - `service` must be in the enum;
  - `source` must be in the enum;
  - `ends_at IS NULL OR ends_at > starts_at`;
  - grants (admin_grant, grandfather) require `granted_by` and `grant_reason`;
  - purchases (payment_approval, activation_code) require `payment_id`, and grants must not have one;
  - the revoke fields are either all set or all null.
- **Indexes:**
  - (relationship_id, service);
  - UNIQUE (relationship_id, service) WHERE revoked_at IS NULL AND ends_at IS NULL, so at most one open-ended entitlement per service;
  - UNIQUE (payment_id) WHERE payment_id IS NOT NULL.
- **Overlap rule:** the service layer prevents overlapping periods under the lock order trainee → coach → relationship → entitlements. A `btree_gist` exclusion constraint would also enforce this in the DB, but it is optional and needs owner approval for the extension.
- Rows are **never deleted**. Revoking sets the revoke fields, audited.
- **down()** refuses if the table has rows.

### 3. Nutrition (M7): `2026_11_09_100001..100004` (implemented, not applied)

Full design and rules: `docs/architecture/NUTRITION.md`. Coach access uses `coach.service:nutrition` + `coach-nutrition-access` + `CoachServiceAccess`; the trainee keeps read access to historical coach plans after the entitlement lapses (D-4).

- **`nutrition_plans`:**
  - `trainee_id` NOT NULL, `source` (coach|trainee|ai; the app rejects `ai`), `coach_id`, `relationship_id`
  - `title`, `notes`, `is_active`, `starts_on`, `ends_on`
  - soft deletes plus `deleted_by`
  - Composite FK (relationship_id, coach_id, trainee_id) → relationships(id, coach_id, trainee_id) RESTRICT.
  - CHECK: a coach plan has coach_id and relationship_id; trainee and ai plans have neither.
- **`nutrition_plan_days`:** day_of_week 1..7, or NULL for every day.
- **`nutrition_meals`:** name, meal_time, sort_order, notes.
- **`nutrition_items`:** food_name, quantity ≥ 0, unit, kcal, protein_g, carbs_g, fat_g ≥ 0.
- Totals are computed, not stored.
- Edits update the header in place. Tree changes soft-delete the replaced rows and insert new ones, so history is kept.

### 4. Paid service plans (D-5)

- `subscription_plans.service` is nullable. NULL means a platform plan. `workout` or `nutrition` is allowed only when account_type is trainee.
- `payments.relationship_id` and `payments.service` are nullable and must be set together.
- `payments_one_open_per_user_plan` becomes two partial uniques: one for platform payments, one per relationship. This is an index swap on a financial table and needs owner approval.
- `activation_codes.redeemed_relationship_service_id` is nullable.
- On approval or redemption, a service plan creates a `relationship_services` row (`source` payment_approval or activation_code). It stacks after the latest entitlement for that relationship and service, under the relationship lock. A service plan can **never** create a platform subscription, and a platform plan can never create an entitlement.
- The receipt line description snapshots the service, the coach name and the period. There is no receipt schema change.
- Discounts stay trainee-only. Voids do not revoke an entitlement (I-4); an admin revokes it separately, with a reason.

### 4a. Phase 2 status: paid service plans implemented 2026-11-03 (migrations written, NOT run on the dev DB)

- **Migrations (owner approval to run):** `2026_11_10_100001_add_service_to_subscription_plans`, `2026_11_10_100002_add_service_fields_to_payments` (**index swap on a financial table**, add-new-then-drop-old in one migration; existing rows are all `relationship_id IS NULL`, so the platform unique covers exactly what the old one did), `2026_11_10_100003_add_redeemed_relationship_service_to_activation_codes`. Guarded `down()` everywhere. On SQLite the new columns are plain (no FK) because a constrained column rebuilds the table and drops the partial uniques; the FKs and CHECKs are PostgreSQL-only, as elsewhere.
- **Delivery (interpretation, flag for owner):** a trainee service purchase follows the M5 trainee rule (#13): approval issues a receipt and an activation code; **redeeming the code creates the `relationship_services` row** (`source = activation_code`, `payment_id`, `plan_id`, no `granted_by`). Approval only validates (under the lock chain) that the relationship is still the payer's own, active and not ended, and that the stack target is not open-ended; otherwise 409 and the payment stays submitted. `payment_approval` stays unused for trainee purchases. Redeem re-checks all of that under the lock; any failure is the generic 422 and the code stays unredeemed.
- **Period:** `starts_at` = max(now, latest end of unrevoked entitlements for that relationship and service); `ends_at` = `DurationCalculator` in the trainee timezone. An open-ended unrevoked entitlement for the service blocks the purchase (an admin must end or revoke it first). Revoked periods and other services are not stack targets.
- **Never crossed:** `SubscriptionService::createFromPayment` throws for a payment with a relationship; `SubscriptionService::grant` rejects service plans (422); `ActivationCodeService::redeem` branches on `payments.relationship_id`; platform payments never reach `RelationshipService::createPurchasedService`.
- **Plan kind** (`service`) can only change while no payment or subscription references the plan.
- **Lists:** `GET /subscription-plans`, `GET /subscription` `available_plans` and the admin grant list show platform plans only (`service IS NULL`); `GET /api/v1/trainee/coaches/{coach}/service-plans` lists active service plans for the trainee own live relationship with that coach (404 otherwise, same as an unknown coach).
- **Open owner question:** per-coach pricing is out of scope. Plans are admin-managed and global per service, so every coach costs the same for a given service plan. If coaches should set or vary prices, that needs a design (coach-plan table, approval, payout rules).
## Authorization

- `CoachServiceAccess::allows(coach, trainee, service, at = now)` runs a single EXISTS query over active relationship + live entitlement + not revoked.
- **Gates:** `coach-workout-access` and `coach-nutrition-access`. Only a pure super_admin gets the shortcut, as in the existing `access-trainee` gate.
- `access-trainee` stays for **roster and identity only**: any active relationship.
- **Middleware** `coach.service:workout|nutrition` on coach routes with `{trainee}`. It returns the same 403/404 as for an unrelated trainee, so it does not reveal whether a relationship exists.
- **Every data policy and query must use the per-service check, not `isCoaching()`.** Pre-existing places that become cross-coach leaks once multi-coach exists:
  - `WorkoutSessionPolicy`, `CardioSessionPolicy`, `PersonalRecordPolicy`, `BodyMeasurementPolicy` (all use `isCoaching()`);
  - `TraineeCardioController`, which returns all of a trainee's cardio;
  - `AnalyticsService` cardio and body sections, which are unscoped;
  - `AchievementService::overviewForCoach`, which returns all badges.
- **D-3:** measurements and basic profile are readable with either service.
- **Workout data:** a coach sees sessions, PRs, schedule and adherence only for **their own programs**. Personal-program data is never visible to a coach.
- **Achievements (coach view):** only badges whose triggering source session/record belongs to the coach's own program, and never all-training aggregates (`workouts_10/50/100`, `streak_4_weeks`; `AchievementKey::isAllTrainingAggregate()`). **Accepted residual inference:** a PR badge is current across all of the trainee's training, so a coach can infer that a PR exists at a certain level; nothing about other programs' sessions is exposed.
- **Self-dealing:** an admin who is also the coach cannot be assigned as their own coach, nor grant, revoke, extend or end on their own relationships (`CoachTraineeRelationshipPolicy`). The per-service gates have no admin shortcut (admins use admin routes).
- **Grandfather command:** `coaching:grandfather-services --before=YYYY-MM-DD` only selects active relationships started on or before that date that have **never had any entitlement row**; a re-run never undoes a revoke or touches nutrition-only relationships.
- **I-8 removed:** delete the `createOwn` coach check, `CoachManagedTraineeException` and the related tests. Own programs coexist with coach programs.
- **Retire** `DuplicateActiveRelationshipResolver` and `relationships:resolve-active-duplicates`; they would end legitimate coaches.
- **`RelationshipService::assign`** rejects only a duplicate active pair, not "trainee already has a coach". It gains `grantService`, `revokeService` and `extendService`, each audited.

### API: `purchasable_services` (trainee views only)

`GET /api/v1/trainee/relationships` (and `/{id}`) and `GET /api/v1/trainee/coaches/{coach}/workspace` add `purchasable_services`: the subset of `["workout","nutrition"]` that has at least one active trainee service plan (`subscription_plans.service`, `account_type = trainee`, `is_active`). It is `[]` for non-active (pending/ended) relationships. One query per request (`PurchasableServices`); no prices are exposed. Coach and admin relationship responses do not include the field.

## Rollout

1. Docs (done: PRODUCT_DECISIONS_R1 2026-11-02 section; this file).
2. **Owner (migrations are written, not run):** backup, the read-only violation queries in `docs/database/CHECK_CONSTRAINT_NULL_FIX.md`, then `php artisan migrate`.
3. **Owner:** `php artisan coaching:grandfather-services` (dry run), then `--apply --admin=<id>`. Without it, coaches lose access to existing trainees once the code is live, because access now requires an entitlement.
4. Nutrition (M7) is implemented; owner runs the four `2026_11_09_*` migrations. Paid service plans follow.

## Test matrix (must pass on SQLite and PostgreSQL)

**Multi-coach isolation (A and B both coach T):**
- A cannot see B's programs, sessions, PRs, schedule, analytics, cardio, nutrition or badges.
- A cannot assign to, or schedule, B's programs.
- A sees none of T's personal-program data.
- An unrelated trainee and a related trainee without the service return identical responses.

**Service isolation:**
- Workout-only: nutrition access 403. Nutrition-only: workout access 403. Both services: both work.
- An entitlement on relationship R1 never grants anything on R2.
- A revoked or expired entitlement grants nothing.

**Independent trainee:**
- Own programs work with zero, one or two coaches, and stay private.
- A lapsed platform subscription returns `subscription_expired` (#6).

**Expiry:**
- Once `ends_at` passes, access stops immediately.
- An expired coach subscription allows reads but not writes.
- The trainee keeps assigned programs (D-4).
- An ended relationship disables all entitlements.
- Overlapping grants are rejected.

**Database (PostgreSQL):**
- A trainee can have two active coaches; a duplicate active pair is rejected.
- At most one open-ended entitlement per relationship and service.
- The composite FK rejects a mismatched coach or trainee on a nutrition plan.
- The down() guards work.
