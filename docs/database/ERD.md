# One More Rep — Database ERD

## 1. Overview

One More Rep is a fitness platform consisting of:
- Flutter trainee mobile application
- Laravel REST API
- Coach dashboard
- Super Admin dashboard
- PostgreSQL database

The database must support role-based access, coach-trainee relationships, workout tracking, subscriptions, manual payment verification, vouchers, and future AI features.

## 2. Core Design Decisions

- A user can have multiple roles.
- A trainee has at most one active coach at a time. Secondary coaches are **not supported** by the current rules (the `relationship_type` column still exists; new rows are always `primary`, and any active row counts as "has a coach").
- Only super_admin creates coach/trainee accounts and assigns or ends relationships.
- The Super Admin controls coach platform subscription plans and pricing.
- Subscription records preserve the price and duration agreed at purchase time.
- Manual payment requests require server-side verification.
- Activation codes (planned; admin-generated, unique, single-use) and individually granted special discounts (planned; separate negative receipt line) are validated by the backend. The `VOUCHERS` tables in the diagram below are an early design and are **not implemented**; the activation-code/discount model is planned.
- Every coach-owned resource must be protected against cross-coach access.
- Sensitive configuration and credentials must never be stored in source control.

## 3. ERD

```mermaid
erDiagram
    USERS ||--o{ USER_ROLES : has
    ROLES ||--o{ USER_ROLES : assigned
    USERS ||--o| COACH_PROFILES : has
    USERS ||--o| TRAINEE_PROFILES : has

    USERS ||--o{ COACH_TRAINEE_RELATIONSHIPS : coach
    USERS ||--o{ COACH_TRAINEE_RELATIONSHIPS : trainee

    USERS ||--o{ SUBSCRIPTIONS : owns
    SUBSCRIPTION_PLANS ||--o{ SUBSCRIPTIONS : selected
    USERS ||--o{ SUBSCRIPTION_PLANS : creates

    VOUCHERS ||--o{ VOUCHER_REDEMPTIONS : redeemed
    USERS ||--o{ VOUCHER_REDEMPTIONS : redeems
    SUBSCRIPTIONS ||--o{ VOUCHER_REDEMPTIONS : applies

    USERS ||--o{ PAYMENT_REQUESTS : submits
    SUBSCRIPTIONS ||--o{ PAYMENT_REQUESTS : pays_for
    PAYMENT_REQUESTS ||--o{ PAYMENT_TRANSACTIONS : records

    USERS ||--o{ EXERCISES : creates
    USERS ||--o{ WORKOUT_PROGRAMS : creates
    WORKOUT_PROGRAMS ||--o{ WORKOUT_PROGRAM_DAYS : contains
    WORKOUT_PROGRAM_DAYS ||--o{ WORKOUT_DAY_EXERCISES : contains
    WORKOUT_PROGRAM_DAYS ||--o{ WORKOUT_DAY_CARDIO_ITEMS : plans
    USERS ||--o{ SCHEDULE_ENTRIES : scheduled
    WORKOUT_ASSIGNMENTS ||--o{ SCHEDULE_ENTRIES : generates
    WORKOUT_DAY_CARDIO_ITEMS ||--o{ CARDIO_SESSIONS : fulfilled_by
    SCHEDULE_ENTRIES ||--o{ CARDIO_SESSIONS : fulfilled_by
    EXERCISES ||--o{ WORKOUT_DAY_EXERCISES : references

    WORKOUT_PROGRAMS ||--o{ WORKOUT_ASSIGNMENTS : assigned
    USERS ||--o{ WORKOUT_ASSIGNMENTS : trainee
    USERS ||--o{ WORKOUT_ASSIGNMENTS : assigned_by

    WORKOUT_ASSIGNMENTS ||--o{ WORKOUT_SESSIONS : tracks
    WORKOUT_SESSIONS ||--o{ WORKOUT_SETS : contains
    EXERCISES ||--o{ WORKOUT_SETS : performed
    USERS ||--o{ PERSONAL_RECORDS : holds
    USERS ||--o{ USER_ACHIEVEMENTS : earns
    EXERCISES ||--o{ PERSONAL_RECORDS : for
    WORKOUT_SESSIONS ||--o{ PERSONAL_RECORDS : source

    USERS ||--o{ CARDIO_SESSIONS : records
    USERS ||--o{ BODY_MEASUREMENTS : records
    USERS ||--o{ AUDIT_LOGS : performs

    USERS {
        bigint id PK
        string name
        string email UK
        string password
        timestamp email_verified_at
        timestamp created_at
        timestamp updated_at
    }

    ROLES {
        bigint id PK
        string name UK
    }

    USER_ROLES {
        bigint user_id PK, FK
        bigint role_id PK, FK
    }

    COACH_PROFILES {
        bigint id PK
        bigint user_id FK, UK
        string display_name
        text bio
        boolean is_active
    }

    TRAINEE_PROFILES {
        bigint id PK
        bigint user_id FK, UK
        date date_of_birth
        string sex
        decimal height_cm
        decimal initial_weight_kg
    }

    COACH_TRAINEE_RELATIONSHIPS {
        bigint id PK
        bigint coach_id FK
        bigint trainee_id FK
        string relationship_type
        string status
        timestamp started_at
        timestamp responded_at
        timestamp ended_at
    }

    SUBSCRIPTION_PLANS {
        bigint id PK
        bigint created_by FK
        string audience
        string name
        decimal price
        string currency
        integer duration_days
        boolean is_active
    }

    SUBSCRIPTIONS {
        bigint id PK
        bigint user_id FK
        bigint plan_id FK
        string status
        decimal price_snapshot
        string currency_snapshot
        integer duration_days_snapshot
        timestamp starts_at
        timestamp ends_at
    }

    VOUCHERS {
        bigint id PK
        string code UK
        string discount_type
        decimal discount_value
        integer max_redemptions
        timestamp starts_at
        timestamp expires_at
        boolean is_active
    }

    VOUCHER_REDEMPTIONS {
        bigint id PK
        bigint voucher_id FK
        bigint user_id FK
        bigint subscription_id FK
        decimal discount_amount
        timestamp redeemed_at
    }

    PAYMENT_REQUESTS {
        bigint id PK
        bigint user_id FK
        bigint subscription_id FK
        decimal amount
        string currency
        string method
        string payment_reference
        string status
        bigint reviewed_by FK
        timestamp reviewed_at
    }

    PAYMENT_TRANSACTIONS {
        bigint id PK
        bigint payment_request_id FK
        string transaction_type
        string provider_reference
        decimal amount
        string status
        timestamp created_at
    }

    EXERCISES {
        bigint id PK
        bigint created_by FK
        string name
        string muscle_group
        string equipment
        string metric_type
        text instructions
        boolean is_public
    }

    WORKOUT_PROGRAMS {
        bigint id PK
        string owner_type "coach|trainee"
        bigint coach_id FK "null for trainee-owned"
        bigint trainee_owner_id FK "null for coach-owned"
        string name
        text description
        boolean is_active
    }

    WORKOUT_PROGRAM_DAYS {
        bigint id PK
        bigint workout_program_id FK
        integer day_number
        string name
    }

    WORKOUT_DAY_EXERCISES {
        bigint id PK
        bigint workout_program_day_id FK
        bigint exercise_id FK
        integer sort_order
        integer target_sets
        integer target_reps_min
        integer target_reps_max
        decimal target_weight_kg
        integer target_duration_seconds
        decimal target_distance_km
        integer rest_seconds
    }

    WORKOUT_ASSIGNMENTS {
        bigint id PK
        bigint workout_program_id FK
        bigint trainee_id FK
        bigint assigned_by FK
        date starts_on
        date ends_on
        string status
    }

    WORKOUT_SESSIONS {
        bigint id PK
        bigint workout_assignment_id FK
        bigint trainee_id FK
        timestamp started_at
        timestamp completed_at
        text notes
        timestamp deleted_at
        bigint deleted_by FK
    }

    WORKOUT_SETS {
        bigint id PK
        bigint workout_session_id FK
        bigint exercise_id FK
        integer set_number
        string metric_type
        decimal weight_kg
        decimal added_load_kg
        integer reps
        integer duration_seconds
        decimal distance_km
        boolean is_completed
    }

    USER_ACHIEVEMENTS {
        bigint id PK
        bigint user_id FK
        string achievement_key
        timestamp earned_at
        string source_type
        bigint source_id
        json meta
    }

    PERSONAL_RECORDS {
        bigint id PK
        bigint trainee_id FK
        bigint exercise_id FK
        string record_type
        decimal value
        integer reps
        bigint workout_session_id FK
        bigint workout_set_id FK
        timestamp achieved_at
    }

    WORKOUT_DAY_CARDIO_ITEMS {
        bigint id PK
        bigint workout_program_day_id FK
        smallint sort_order
        string activity_type
        integer target_duration_seconds
        decimal target_distance_km
        text notes
    }

    SCHEDULE_ENTRIES {
        bigint id PK
        bigint trainee_id FK
        bigint workout_assignment_id FK
        bigint workout_program_day_id FK
        date scheduled_date "trainee-local"
        string status "scheduled|completed|rest_day|missed|canceled"
        bigint workout_session_id FK
        timestamp status_changed_at
    }

    CARDIO_SESSIONS {
        bigint workout_day_cardio_item_id FK
        bigint schedule_entry_id FK
        bigint id PK
        bigint trainee_id FK
        string activity_type
        integer duration_seconds
        decimal distance_km
        integer average_heart_rate
        timestamp performed_at
    }

    BODY_MEASUREMENTS {
        bigint id PK
        bigint trainee_id FK
        decimal weight_kg
        decimal body_fat_percentage
        decimal waist_cm
        decimal chest_cm
        decimal arm_cm
        date measured_on
    }

    AUDIT_LOGS {
        bigint id PK
        bigint actor_user_id FK
        string action
        string entity_type
        bigint entity_id
        json metadata
        timestamp created_at
    }
```

## 4. Important Constraints

1. Enforce one active coach per trainee using a PostgreSQL partial unique index on `trainee_id WHERE status = 'active'` (`coach_trainee_relationships_one_active_per_trainee`, migration `2026_11_01_000001`, written and tested on SQLite, **not yet run on PostgreSQL**; it fails fast if duplicates exist, so run `php artisan relationships:resolve-active-duplicates --apply` first). The earlier primary-only index remains and is redundant.
2. Prevent a user from being assigned as their own coach.
3. Validate coach-trainee relationships on the backend.
4. Store subscription price, currency, and duration snapshots.
5. Enforce voucher limits and redemption rules inside database transactions.
6. Store payment review status, reviewer, and review timestamp.
7. Use foreign keys and appropriate indexes for relationship columns.
8. Use decimal/numeric database types for monetary amounts and weights.
9. Use UTC timestamps where applicable.
10. Never store plaintext passwords or payment card details.
11. `coach_trainee_relationships.status` is limited to `pending`, `active`, `rejected`, `cancelled`, `ended`.
12. Only one `pending` row may exist per coach-trainee pair, and only one `pending` **primary** request per trainee (partial unique indexes). Only one `active` pair per coach-trainee and (service-enforced now, index-enforced after the new migration) one `active` row of any type per trainee are allowed. Ending a relationship sets `status = 'ended'` and `ended_at` and never deletes the row.
13. Lifecycle timestamp rules are enforced by a check constraint: `pending` has no lifecycle timestamps, `active` has `started_at`, rejected/cancelled/ended rows have `ended_at`, and rejected rows have `responded_at`.
14. `body_measurements` rows belong to a trainee, require at least one measurement value, and enforce documented ranges (weight 20-500 kg, body fat 0-100%, waist/chest 20-300 cm, arm 5-150 cm). Deleting a trainee is RESTRICTed while measurements exist (P2-A, see 5e).
15. `workout_programs` are coach-owned. A coach has a maximum of 7 program days, and `day_number` must be between 1 and 7.
16. `workout_day_exercises.sort_order` is unique **per program day** (not globally); target sets/reps, target weight, and rest values are range-checked.
17. A trainee may have at most one active assignment per program (partial unique index). `workout_assignments.status` is limited to `active`/`ended`; ended rows require `ends_on >= starts_on`.
18. `workout_sets` are unique by `(workout_session_id, exercise_id, set_number)`; set number, reps, and weight are range-checked. Session completion cannot precede session start.
19. `cardio_sessions.activity_type` is a controlled enum; duration, distance, and average heart rate are range-checked. Deleting a trainee is RESTRICTed while cardio records exist (P2-A, see 5e).
20. `exercises` and `workout_programs` referenced by training history use restrictive deletes where history must be preserved; program/day/exercise children cascade within their owning program.
21. **M3a metric types.** `exercises.metric_type` is one of `weight_reps`, `bodyweight_reps`, `duration`, `distance_duration` (PostgreSQL CHECK; default `weight_reps`; existing `equipment = 'bodyweight'` exercises backfilled to `bodyweight_reps`). `workout_sets.metric_type` snapshots the exercise type when the set is logged (backfilled from the parent exercise) so history stays interpretable; `reps` is nullable and per-type CHECKs require/forbid `reps`, `added_load_kg`, `duration_seconds`, `distance_km`. `weight_kg` on legacy rows is not further constrained. An exercise's metric type cannot be changed once it has logged sets. `workout_day_exercises` gains `target_duration_seconds` and `target_distance_km`; target reps may both be NULL (both-or-neither CHECK).
22. **M3a soft deletes (decision #18).** `workout_sessions`, `cardio_sessions` and `body_measurements` carry `deleted_at` and `deleted_by` (FK `users`, `ON DELETE RESTRICT` since P2-A; was SET NULL); CHECK `deleted_by IS NULL OR deleted_at IS NOT NULL`; index `(trainee_id, deleted_at)`. Trainee DELETE endpoints soft delete; soft-deleted rows are excluded from lists, coach views, dashboards, analytics and personal records. No restore route exists in R1.
23. **M3a personal records (decision #5).** `personal_records` is a derived table: one row per `(trainee_id, exercise_id, record_type)` (unique), `record_type` in `max_weight`, `estimated_1rm`, `max_bodyweight_reps`, `value > 0`, `reps` NULL or 1..1000, with source `workout_session_id`/`workout_set_id` (cascade) and `achieved_at`. Rebuilt idempotently from completed sets of completed, non-deleted sessions. Epley 1RM (`w * (1 + reps/30)`) only for 1..12 reps.
24. **M3b ownership.** `workout_programs.owner_type` (`coach` default | `trainee`), nullable `coach_id`, nullable `trainee_owner_id` (FK `users`, RESTRICT since P2-A; was cascade); CHECK `(owner_type='coach' AND coach_id IS NOT NULL AND trainee_owner_id IS NULL) OR (owner_type='trainee' AND trainee_owner_id IS NOT NULL AND coach_id IS NULL)`; index `(trainee_owner_id, is_active)`. A trainee-owned program has a self `workout_assignments` row (`assigned_by` = trainee).
25. **M3b timezone.** `trainee_profiles.timezone` (varchar 64, NOT NULL, default from `config('app.default_user_timezone')` = `DEFAULT_USER_TIMEZONE`, `Africa/Cairo`). IANA validity is enforced in the profile update request (`timezone_identifiers_list()`), not by a CHECK. Existing rows are backfilled from `users.timezone` when it is a valid non-`UTC` IANA zone (PHP, chunked); `down()` refuses once any profile differs from the default (`schedule_entries` `down()` refuses when rows exist). The profile endpoint writes the same value to `users.timezone` for compatibility.
26. **M3b planned cardio.** `workout_day_cardio_items` (`workout_program_day_id` cascade, `sort_order` 0..50 unique per day, `activity_type` same enum as `cardio_sessions`, `target_duration_seconds` 1..86400, `target_distance_km` > 0 and ≤ 1000, at least one target, `notes`). Targets stay on the item; actuals stay on `cardio_sessions`.
27. **M3b schedule.** `schedule_entries` (`trainee_id` RESTRICT since P2-A, `workout_assignment_id` RESTRICT, `workout_program_day_id` SET NULL, `scheduled_date` trainee-local date, `status` in `scheduled|completed|rest_day|missed|canceled`, `workout_session_id` SET NULL, `status_changed_at`). CHECKs: `rest_day` implies no day and no session; a session implies `completed`. Indexes: `(trainee_id, scheduled_date)`; partial `(scheduled_date, trainee_id) WHERE status='scheduled'` (used by `schedule:mark-missed`). Partial uniques: `(trainee_id, workout_assignment_id, workout_program_day_id, scheduled_date) WHERE day IS NOT NULL AND status <> 'canceled'`; `(trainee_id, workout_assignment_id, scheduled_date) WHERE status='rest_day'`; `(workout_session_id) WHERE NOT NULL`.
28. **M3b planned-cardio links.** `cardio_sessions.workout_day_cardio_item_id` and `schedule_entry_id` (both nullable, SET NULL); partial unique `(schedule_entry_id, workout_day_cardio_item_id) WHERE both NOT NULL AND deleted_at IS NULL` so a planned item is completed at most once per entry.
29. **M4 subscription plans.** `subscription_plans` (`name`, `name_normalized` lowercased and trimmed, `description`, `account_type` coach|trainee, `duration_unit` days|months|years, `duration_value`, `price_minor` bigint >= 0, `currency` char(3) default `EGP`, `is_active`, `created_by`/`updated_by` FK `users` RESTRICT). Unique `(account_type, name_normalized)`; index `(account_type, is_active)`. PostgreSQL CHECKs: account type, duration bounds per unit (days 1..3650, months 1..120, years 1..10), price >= 0, currency pattern. No delete path.
30. **M4 subscriptions.** `subscriptions` (`user_id` RESTRICT, `account_type`, `plan_id` nullable RESTRICT, immutable plan snapshot `plan_name`/`plan_account_type`/`duration_unit`/`duration_value`/`price_minor`/`currency`, `status` scheduled|active|expired|canceled, `starts_at`/`ends_at` UTC, `source` payment_approval|activation_code|admin_grant, `payment_id` nullable bigint with **no FK yet** (M5), `granted_by`, `grant_reason`, `canceled_at`/`canceled_by`/`cancel_reason`). Indexes: `(user_id, status)`; partial `(ends_at) WHERE status='active'`, `(starts_at) WHERE status='scheduled'`. Partial uniques: `(user_id) WHERE status='active'` (one active per user) and `(user_id, starts_at) WHERE status IN ('scheduled','active')`. PostgreSQL CHECKs: enums, `ends_at > starts_at`, `source='admin_grant'` requires `granted_by` and `grant_reason`, `status='canceled'` requires the three `canceled_*` columns, `plan_account_type = account_type`. Access is computed from `starts_at <= now < ends_at`; see `docs/architecture/SUBSCRIPTIONS.md`. Both `down()` methods refuse when rows exist.
31. **M11 achievements.** `user_achievements` (`user_id` RESTRICT since P2-A, `achievement_key` in `first_workout|workouts_10|workouts_50|workouts_100|streak_4_weeks|first_pr|prs_10`, `earned_at` = source event time, `source_type` NULL or `workout_session|personal_record` with `source_id` (soft reference, no FK; both NULL or both set), `meta` json). `UNIQUE (user_id, achievement_key)`: each achievement once per user, awarded by insert-or-ignore. Rows are history and are never revoked when a source is soft-deleted. Definitions live in code (`App\Enums\Enums\AchievementKey`). `down()` refuses while rows exist. See `docs/architecture/ACHIEVEMENTS.md`.

## 5. Implementation Notes

- Use Laravel migrations as the source of truth for the physical schema.
- Use Laravel authorization policies to enforce ownership, relationship, and role boundaries.
- Add automated tests for authentication, authorization, subscription limits, vouchers, and payment approval.
- Treat this ERD as the initial logical model; refine it before creating production migrations.
- P4 delivers the coach-trainee join-request lifecycle and dated body-measurement progress records.
- P5 delivers the exercise library, coach programs, assignments, workout sessions/sets, cardio, and date-ranged analytics. Subscription/payment and AI tables remain planned for later phases.

## 5b. M5 payments schema (implemented, migrations `2026_11_04_100001`-`100008`)

| Table | Purpose and key constraints |
|---|---|
| `discounts` | Trainee-specific, single-use. `type` fixed (`amount_minor`, `currency`) or percent (`percent_bp` 1..10000); optional `plan_id`, `valid_from/until`; `consumed_at`; `revoked_at/by/reason`. |
| `payments` | User, account type, plan snapshot, `price_minor`, discount snapshot, `discount_minor`, `final_minor = price - discount`, method (`vodafone_cash|bank_transfer`), payer identifier, reference + normalized reference, reported amount, transaction date, private evidence path/mime/size, status `submitted|approved|rejected`, reviewer, rejection reason. Partial uniques: normalized reference while submitted/approved; one submitted per (user, plan); discount reserved by one submitted/approved payment. PG CHECKs for amounts, evidence-required-unless-zero, review fields, no coach discounts. |
| `receipt_counters` | `year` PK, `last_sequence`; row-locked to allocate numbers. |
| `receipts` | Immutable. `payment_id` unique, `(year, sequence)` unique, `number` `OMR-YYYY-NNNNNN` unique (PG CHECK on format), customer/plan snapshot, `total_minor`. PG trigger blocks UPDATE/DELETE. |
| `receipt_lines` | Immutable. `(receipt_id, position)` unique, `kind` price (>= 0) or discount (< 0). PG trigger. |
| `receipt_voids` | Insert-only, unique per receipt, mandatory reason. PG trigger. |
| `activation_codes` | `code_hash` (HMAC-SHA256, unique, never plaintext), `prefix`, payment, user, plan, `expires_at`, `redeemed_at`, `redeemed_subscription_id`, `revoked_*`, `replaced_by_id`. Partial unique: one non-revoked code per payment. |
| `subscriptions.payment_id` | FK to `payments` RESTRICT (PG), CHECK admin_grant has no payment and other sources have one, unique per payment. |

All financial FKs are RESTRICT. Details: `docs/architecture/PAYMENTS.md`.

## 5c. Exercise catalog categories (migrations `2026_11_05_000001`-`000002`)

```mermaid
erDiagram
    exercise_categories {
        bigint id PK
        varchar slug UK
        varchar name UK
        smallint sort_order
        timestamp created_at
        timestamp updated_at
    }
    exercise_category_exercise {
        bigint id PK
        bigint exercise_id FK
        bigint exercise_category_id FK
        timestamp created_at
        timestamp updated_at
    }
    exercises ||--o{ exercise_category_exercise : "categorised in"
    exercise_categories ||--o{ exercise_category_exercise : groups
```

- Many-to-many: an exercise can sit in several workbook categories. `UNIQUE (exercise_id, exercise_category_id)`; both FKs are `RESTRICT`, so linked exercises and categories cannot be deleted.
- PostgreSQL CHECKs: `char_length(trim(name)) >= 2` and a lowercase-hyphen slug pattern. `down()` refuses to drop either table while it holds rows.
- Source data is `database/data/exercise_catalog.json` (173 workbook rows, 163 unique names). Loaded by `php artisan exercises:import-catalog` (dry run by default; `--apply` writes).

## 5d. Nutrition (M7, migrations `2026_11_09_100001`-`100004`; written, not applied to the dev DB)

```mermaid
erDiagram
    nutrition_plans {
        bigint id PK
        bigint trainee_id FK
        varchar source "coach|trainee|ai"
        bigint coach_id FK "null unless coach"
        bigint relationship_id "null unless coach"
        varchar title
        text notes
        boolean is_active
        date starts_on
        date ends_on
        timestamp deleted_at
        bigint deleted_by FK
    }
    nutrition_plan_days {
        bigint id PK
        bigint nutrition_plan_id FK
        smallint day_of_week "1..7 or NULL = every day"
        timestamp deleted_at
        bigint deleted_by FK
    }
    nutrition_meals {
        bigint id PK
        bigint nutrition_plan_day_id FK
        varchar name
        time meal_time
        smallint sort_order
        text notes
        timestamp deleted_at
        bigint deleted_by FK
    }
    nutrition_items {
        bigint id PK
        bigint nutrition_meal_id FK
        varchar food_name
        decimal quantity
        varchar unit
        decimal kcal
        decimal protein_g
        decimal carbs_g
        decimal fat_g
        smallint sort_order
        timestamp deleted_at
        bigint deleted_by FK
    }
    users ||--o{ nutrition_plans : "subject (trainee_id)"
    coach_trainee_relationships ||--o{ nutrition_plans : "composite FK (relationship_id, coach_id, trainee_id)"
    nutrition_plans ||--o{ nutrition_plan_days : has
    nutrition_plan_days ||--o{ nutrition_meals : has
    nutrition_meals ||--o{ nutrition_items : has
```

- Composite FK `(relationship_id, coach_id, trainee_id)` to `coach_trainee_relationships (id, coach_id, trainee_id)`, RESTRICT (MATCH SIMPLE, so it is inert for trainee/ai plans). A mismatched coach or trainee is impossible.
- NULL-safe CHECKs (PostgreSQL): `source` in (coach, trainee, ai); coach plan requires `coach_id` and `relationship_id`, trainee and ai plans have neither; non-blank `title`/`name`/`food_name`; `ends_on >= starts_on` when both set; `day_of_week` NULL or 1..7; `sort_order` ranges; `unit` in the nine units; `quantity`, `kcal`, `protein_g`, `carbs_g`, `fat_g` NOT NULL and >= 0; `deleted_by` only with `deleted_at`.
- Partial uniques per active row (`deleted_at IS NULL`): `(plan, day_of_week)` for weekdays, one NULL every-day row per plan, `(day, sort_order)` for meals. The service additionally enforces "one every-day row OR distinct weekdays".
- Children use RESTRICT FKs; all deletes are soft. A tree replacement soft-deletes the old rows and inserts new ones. `down()` refuses while any table holds rows. Totals are computed, never stored. Details: `docs/architecture/NUTRITION.md`.

## 5e. P2-A schema hardening (migrations `2026_11_11_100001`-`100007`)

Source: `docs/architecture/BACKEND_AUDIT_2026-11-04.md`, "Decisions - schema". PostgreSQL-specific parts are no-ops
on SQLite. Pre-flight data queries: `docs/database/PRECHECKS_2026_11_11.md`. Tests: `backend/tests/Integration/SchemaHardeningP2Test.php`.

- **User FKs (100001, M-A).** `ON DELETE RESTRICT` (was CASCADE) on `coach_trainee_relationships.coach_id/trainee_id`, `workout_programs.coach_id/trainee_owner_id`, `workout_assignments.trainee_id`, `workout_sessions.trainee_id`, `cardio_sessions.trainee_id`, `body_measurements.trainee_id`, `personal_records.trainee_id`, `schedule_entries.trainee_id`, `user_achievements.user_id`. Account data (`user_roles`, profiles) stays CASCADE. A blocked delete reports SQLSTATE 23001.
- **Attribution FKs (100002, M-B).** `ON DELETE RESTRICT` (was SET NULL) on `audit_logs.actor_user_id`, `exercise_requests.reviewed_by`, `workout_assignments.assigned_by`, and `deleted_by` on `workout_sessions`, `cardio_sessions`, `body_measurements`, `nutrition_plans`, `nutrition_plan_days`, `nutrition_meals`, `nutrition_items`. `exercises.created_by` stays SET NULL.
- **Indexes (100003, M-C).** `payments(relationship_id) WHERE NOT NULL`, `payments(plan_id)`, `personal_records(exercise_id)`, `(workout_session_id)`, `(workout_set_id)`, `schedule_entries(workout_assignment_id)` and `(workout_program_day_id)` (partial, NOT NULL), `cardio_sessions(schedule_entry_id)` and `(workout_day_cardio_item_id)` (partial), `nutrition_plans(relationship_id)` (partial), `audit_logs(created_at)`, `workout_sessions(trainee_id, completed_at) WHERE deleted_at IS NULL AND completed_at IS NOT NULL`, and `plan_id` on `subscriptions`, `activation_codes`, `discounts`, `relationship_services`.
- **Payment and activation CHECKs (100004, M-D).** `payments_discount_value_check` (fixed: positive `discount_amount_minor`, no percent; percent: `discount_percent_bp` 1..10000, no amount; NULL type passes), `payments_amount_sign_check` (`reported_amount_minor` and `evidence_size` >= 0 or NULL), `{payments,subscriptions,receipts}_currency_check` (`^[A-Z]{3}$`, NOT NULL), `{payments,receipts}_duration_unit_check` (`days|months|years`), `receipts_method_check` (NULL or `vodafone_cash|bank_transfer`), `activation_codes_redeemed_target_check` (`redeemed_at` is set iff a subscription or relationship-service target is set), `workout_sets_weight_reps_no_load_check` (`weight_reps` sets have no `added_load_kg`). Partial uniques `activation_codes(redeemed_subscription_id)` and `(redeemed_relationship_service_id)` WHERE NOT NULL. All CHECKs are added NOT VALID, then VALIDATEd. Because the redemption check is not deferrable, `redeemed_at` and the target must be written in the same UPDATE (create the subscription or entitlement first).
- **Exercise request state (100005, M-E).** `exercise_requests_state_check`: pending has no reviewer, review time, exercise or reason; approved has reviewer, review time and `approved_exercise_id`; rejected has reviewer and review time and no exercise.
- **Public exercise names (100006, M9).** `UNIQUE (lower(btrim(name))) WHERE is_public` (`exercises_public_name_unique`), PostgreSQL only.
- **Pending-primary index (100007, M8).** `coach_trainee_relationships_pending_primary_unique` dropped (multi-coach); `down()` recreates it only when no trainee has more than one pending primary request. This supersedes any earlier note that a trainee has one pending primary request.

## 6. Planned Schema (not implemented)
- Schedule statuses: Scheduled, Completed, Rest Day, Missed, Canceled (a Rest Day is never Missed).
- AI-authored nutrition plans (`source = ai` is reserved in the schema; the application rejects it).
- Exercise request/approval records for the global library (only super_admin publishes; `exercises.is_public` is set by super_admin only).

## 5c. Paid service plans (D-5, migrations `2026_11_10_100001`-`100003`, written, not run on the dev DB)

| Change | Detail |
|---|---|
| `subscription_plans.service` | Nullable `workout|nutrition`; NULL = platform plan. PG CHECK `service IS NULL OR (service IN (...) AND account_type = 'trainee')`. |
| `payments.relationship_id` | Nullable FK to `coach_trainee_relationships` RESTRICT (PG). |
| `payments.service` | Nullable; PG CHECKs: set together with `relationship_id`, enum, trainee only. |
| `payments` partial uniques | Replace `payments_one_open_per_user_plan` with `payments_one_open_platform` (user, plan) WHERE submitted AND relationship_id IS NULL, and `payments_one_open_service` (user, plan, relationship_id) WHERE submitted AND relationship_id IS NOT NULL. Add-new-then-drop-old in one migration; owner approval required. |
| `activation_codes.redeemed_relationship_service_id` | Nullable FK to `relationship_services` RESTRICT (PG); CHECK: not together with `redeemed_subscription_id`. |

`down()` refuses while service plans, service payments or redeemed service codes exist. Rollback order: `100003`, `100002`, `100001`, then `relationship_services`.

## Independent workouts: custom exercises (migration 2026_11_12_100001, additive)

| Column | Notes |
|---|---|
| `exercises.archived_at` | Nullable timestamp. Set when a trainee "deletes" a custom exercise that plans or logged sets still reference (the RESTRICT FKs stay). CHECK `exercises_archived_private_check`: `archived_at IS NULL OR is_public = false` (PostgreSQL). |
| `workout_day_exercises.notes` | Nullable text; CHECK `notes IS NULL OR char_length(notes) <= 500` (PostgreSQL). |
| index `exercises_private_owner_name_index` | `(created_by, lower(btrim(name))) WHERE is_public = false` (PostgreSQL, non-unique: legacy private coach exercises may repeat names). SQLite gets `(created_by, archived_at)`. |

A custom exercise is an `exercises` row with `created_by` = trainee, `is_public = false`, `muscle_group = 'full_body'` (column stays NOT NULL, value already in the CHECK list). The public-name unique index is unaffected. `down()` drops the columns, index and checks.


## Spartan AI (migrations 2026_11_13_100001-100002, additive, written, not applied to the dev DB)

```mermaid
erDiagram
    users ||--o{ ai_conversations : "user_id RESTRICT"
    ai_conversations ||--o{ ai_messages : "ai_conversation_id RESTRICT"
    ai_messages ||--o{ ai_plan_adoptions : "ai_message_id RESTRICT"
    users ||--o{ ai_plan_adoptions : "user_id RESTRICT"
    workout_programs ||--o| ai_plan_adoptions : "workout_program_id RESTRICT"
    nutrition_plans ||--o| ai_plan_adoptions : "nutrition_plan_id RESTRICT"
```

- `ai_conversations`: user_id, title(120, null), timestamps, soft deletes; index (user_id, deleted_at, updated_at).
- `ai_messages`: role user|assistant, content text (1..20000), kind text|workout_plan|nutrition_plan|refusal, structured jsonb (set exactly for plan kinds), language en|ar, model, tokens, created_at. CHECKs: role, kind, shape (role/kind/structured combination), language, content; all NULL-safe.
- `ai_plan_adoptions`: message, user, plan_type workout|nutrition, exactly one of workout_program_id / nutrition_plan_id matching the type; UNIQUE (ai_message_id, plan_type).
- `workout_programs.origin` varchar(16) default `manual`, CHECK in (manual, ai) and `ai` only for trainee-owned programs (`workout_programs_origin_check`, `workout_programs_ai_owner_check`).

## Activation, coach pricing and performance history (migrations `2026_11_14_100001`-`100007`, written, not run on the dev DB; M8 deferred)

- `users.activated_at`, `users.activation_source` (`grandfathered|code|admin_grant`), CHECK both NULL or both set; partial index on unactivated users. Trainee accounts backfilled as `grandfathered`.
- `activation_requests` (user, unique non-secret `reference`, requested plan, note, `status` pending|fulfilled|canceled, handler, `fulfilled_code_id`); one pending per user (partial unique).
- `activation_codes` + `source` (`payment|admin_issue`), `note`, `activation_request_id`; `payment_id`/`plan_id` nullable; shape and redeemed-target CHECK v2.
- `activation_code_items` (`kind` platform|service, plan, relationship, service, plan name/duration/effective price/currency snapshot, per-item redeemed target); partial uniques: one platform item per code, one item per (code, relationship, service), unique redeemed targets.
- `coach_plan_prices` (plan, coach, `price_minor`, `is_available`, creator, deactivation stamp); append-only; one active row per (plan, coach).
- `workout_sets` + `trainee_id`, `exercise_name_snapshot`, `performed_at`, `notes` (<= 500), `revision_count`; `workout_sessions.program_name_snapshot`; partial indexes on completed sets for history and same-weight comparison. Backfilled in id chunks.
- `workout_set_revisions` (append-only journal: `original_set_id` without FK, `edit_batch_id`, `change_type` added|updated|removed, `before`/`after` jsonb tied to the type, reason, actor); trigger `omr_forbid_modification` blocks UPDATE/DELETE.
- **M8 (deferred, `database/deferred_migrations/2026_11_14_100008_enforce_performance_snapshots_not_null.php`)**: CHECK ... NOT VALID then VALIDATE that the four snapshot columns are not NULL. Run only after the M6 code is verified.

## Plan-based activation codes (migrations `2026_11_15_100001`-`100004`, additive; written, applied by the main session after a backup)

- `subscription_plans` + `includes_workout`, `includes_nutrition` (boolean NOT NULL default TRUE, which backfills existing plans), `payment_instructions` (text <= 4000). CHECK `subscription_plans_features_check`: a platform trainee plan (`account_type = 'trainee' AND service IS NULL`) has at least one feature.
- `subscriptions` + `features_workout`, `features_nutrition` (boolean NOT NULL default TRUE, which backfills existing rows; immutable snapshot in the model).
- Migration `2026_11_15_100005`: `activation_code_batches` + `duration_unit`, `duration_value`, `includes_workout`, `includes_nutrition`, `price_minor`, `currency` (snapshot of the plan at generation; backfilled from the plan; NOT NULL and `activation_code_batches_snapshot_check` on PostgreSQL).
- `activation_code_batches` (`plan_id` RESTRICT, `quantity` 1..5000, `expires_at` NULL = no expiry, `note` <= 500, `created_by`).
- `activation_codes` + `batch_id` (FK RESTRICT on PostgreSQL), `code_encrypted` (text, unused batch codes only); `user_id` and `expires_at` are now nullable. `source` adds `batch`. CHECKs replaced: `source_check`, `shape_check` (payment and admin_issue still require user and expiry and have no batch; batch requires plan and batch, no payment, and `user_id IS NULL` iff `redeemed_at IS NULL`), `redeemed_target_check` (batch: no service target, a subscription implies `redeemed_at`), new `encrypted_check` (a copy exists only on an unredeemed, unrevoked batch code). Indexes `activation_codes_batch_state_index` and partial `activation_codes_encrypted_expiry_index`.
