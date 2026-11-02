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
14. `body_measurements` rows belong to a trainee, require at least one measurement value, and enforce documented ranges (weight 20-500 kg, body fat 0-100%, waist/chest 20-300 cm, arm 5-150 cm). Deleting a trainee cascades their measurement records.
15. `workout_programs` are coach-owned. A coach has a maximum of 7 program days, and `day_number` must be between 1 and 7.
16. `workout_day_exercises.sort_order` is unique **per program day** (not globally); target sets/reps, target weight, and rest values are range-checked.
17. A trainee may have at most one active assignment per program (partial unique index). `workout_assignments.status` is limited to `active`/`ended`; ended rows require `ends_on >= starts_on`.
18. `workout_sets` are unique by `(workout_session_id, exercise_id, set_number)`; set number, reps, and weight are range-checked. Session completion cannot precede session start.
19. `cardio_sessions.activity_type` is a controlled enum; duration, distance, and average heart rate are range-checked. Deleting a trainee cascades cardio records.
20. `exercises` and `workout_programs` referenced by training history use restrictive deletes where history must be preserved; program/day/exercise children cascade within their owning program.
21. **M3a metric types.** `exercises.metric_type` is one of `weight_reps`, `bodyweight_reps`, `duration`, `distance_duration` (PostgreSQL CHECK; default `weight_reps`; existing `equipment = 'bodyweight'` exercises backfilled to `bodyweight_reps`). `workout_sets.metric_type` snapshots the exercise type when the set is logged (backfilled from the parent exercise) so history stays interpretable; `reps` is nullable and per-type CHECKs require/forbid `reps`, `added_load_kg`, `duration_seconds`, `distance_km`. `weight_kg` on legacy rows is not further constrained. An exercise's metric type cannot be changed once it has logged sets. `workout_day_exercises` gains `target_duration_seconds` and `target_distance_km`; target reps may both be NULL (both-or-neither CHECK).
22. **M3a soft deletes (decision #18).** `workout_sessions`, `cardio_sessions` and `body_measurements` carry `deleted_at` and `deleted_by` (FK `users`, `ON DELETE SET NULL`); CHECK `deleted_by IS NULL OR deleted_at IS NOT NULL`; index `(trainee_id, deleted_at)`. Trainee DELETE endpoints soft delete; soft-deleted rows are excluded from lists, coach views, dashboards, analytics and personal records. No restore route exists in R1.
23. **M3a personal records (decision #5).** `personal_records` is a derived table: one row per `(trainee_id, exercise_id, record_type)` (unique), `record_type` in `max_weight`, `estimated_1rm`, `max_bodyweight_reps`, `value > 0`, `reps` NULL or 1..1000, with source `workout_session_id`/`workout_set_id` (cascade) and `achieved_at`. Rebuilt idempotently from completed sets of completed, non-deleted sessions. Epley 1RM (`w * (1 + reps/30)`) only for 1..12 reps.
24. **M3b ownership.** `workout_programs.owner_type` (`coach` default | `trainee`), nullable `coach_id`, nullable `trainee_owner_id` (FK `users`, cascade); CHECK `(owner_type='coach' AND coach_id IS NOT NULL AND trainee_owner_id IS NULL) OR (owner_type='trainee' AND trainee_owner_id IS NOT NULL AND coach_id IS NULL)`; index `(trainee_owner_id, is_active)`. A trainee-owned program has a self `workout_assignments` row (`assigned_by` = trainee).
25. **M3b timezone.** `trainee_profiles.timezone` (varchar 64, NOT NULL, default from `config('app.default_user_timezone')` = `DEFAULT_USER_TIMEZONE`, `Africa/Cairo`). IANA validity is enforced in the profile update request (`timezone_identifiers_list()`), not by a CHECK. Existing rows are backfilled from `users.timezone` when it is a valid non-`UTC` IANA zone (PHP, chunked); `down()` refuses once any profile differs from the default (`schedule_entries` `down()` refuses when rows exist). The profile endpoint writes the same value to `users.timezone` for compatibility.
26. **M3b planned cardio.** `workout_day_cardio_items` (`workout_program_day_id` cascade, `sort_order` 0..50 unique per day, `activity_type` same enum as `cardio_sessions`, `target_duration_seconds` 1..86400, `target_distance_km` > 0 and ≤ 1000, at least one target, `notes`). Targets stay on the item; actuals stay on `cardio_sessions`.
27. **M3b schedule.** `schedule_entries` (`trainee_id` cascade, `workout_assignment_id` RESTRICT, `workout_program_day_id` SET NULL, `scheduled_date` trainee-local date, `status` in `scheduled|completed|rest_day|missed|canceled`, `workout_session_id` SET NULL, `status_changed_at`). CHECKs: `rest_day` implies no day and no session; a session implies `completed`. Indexes: `(trainee_id, scheduled_date)`; partial `(scheduled_date, trainee_id) WHERE status='scheduled'` (used by `schedule:mark-missed`). Partial uniques: `(trainee_id, workout_assignment_id, workout_program_day_id, scheduled_date) WHERE day IS NOT NULL AND status <> 'canceled'`; `(trainee_id, workout_assignment_id, scheduled_date) WHERE status='rest_day'`; `(workout_session_id) WHERE NOT NULL`.
28. **M3b planned-cardio links.** `cardio_sessions.workout_day_cardio_item_id` and `schedule_entry_id` (both nullable, SET NULL); partial unique `(schedule_entry_id, workout_day_cardio_item_id) WHERE both NOT NULL AND deleted_at IS NULL` so a planned item is completed at most once per entry.
29. **M4 subscription plans.** `subscription_plans` (`name`, `name_normalized` lowercased and trimmed, `description`, `account_type` coach|trainee, `duration_unit` days|months|years, `duration_value`, `price_minor` bigint >= 0, `currency` char(3) default `EGP`, `is_active`, `created_by`/`updated_by` FK `users` RESTRICT). Unique `(account_type, name_normalized)`; index `(account_type, is_active)`. PostgreSQL CHECKs: account type, duration bounds per unit (days 1..3650, months 1..120, years 1..10), price >= 0, currency pattern. No delete path.
30. **M4 subscriptions.** `subscriptions` (`user_id` RESTRICT, `account_type`, `plan_id` nullable RESTRICT, immutable plan snapshot `plan_name`/`plan_account_type`/`duration_unit`/`duration_value`/`price_minor`/`currency`, `status` scheduled|active|expired|canceled, `starts_at`/`ends_at` UTC, `source` payment_approval|activation_code|admin_grant, `payment_id` nullable bigint with **no FK yet** (M5), `granted_by`, `grant_reason`, `canceled_at`/`canceled_by`/`cancel_reason`). Indexes: `(user_id, status)`; partial `(ends_at) WHERE status='active'`, `(starts_at) WHERE status='scheduled'`. Partial uniques: `(user_id) WHERE status='active'` (one active per user) and `(user_id, starts_at) WHERE status IN ('scheduled','active')`. PostgreSQL CHECKs: enums, `ends_at > starts_at`, `source='admin_grant'` requires `granted_by` and `grant_reason`, `status='canceled'` requires the three `canceled_*` columns, `plan_account_type = account_type`. Access is computed from `starts_at <= now < ends_at`; see `docs/architecture/SUBSCRIPTIONS.md`. Both `down()` methods refuse when rows exist.
31. **M11 achievements.** `user_achievements` (`user_id` cascade, `achievement_key` in `first_workout|workouts_10|workouts_50|workouts_100|streak_4_weeks|first_pr|prs_10`, `earned_at` = source event time, `source_type` NULL or `workout_session|personal_record` with `source_id` (soft reference, no FK; both NULL or both set), `meta` json). `UNIQUE (user_id, achievement_key)`: each achievement once per user, awarded by insert-or-ignore. Rows are history and are never revoked when a source is soft-deleted. Definitions live in code (`App\Enums\Enums\AchievementKey`). `down()` refuses while rows exist. See `docs/architecture/ACHIEVEMENTS.md`.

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

## 6. Planned Schema (not implemented)
- Schedule statuses: Scheduled, Completed, Rest Day, Missed, Canceled (a Rest Day is never Missed).
- Optional nutrition plans with source/ownership (coach, trainee, AI).
- Exercise request/approval records for the global library (only super_admin publishes; `exercises.is_public` is set by super_admin only).
