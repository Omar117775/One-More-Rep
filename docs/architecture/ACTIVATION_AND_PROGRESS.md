# Registration, activation gate, coach pricing, performance history (design, 2026-11-05)

Status: **implemented in the backend (2026-11-05, uncommitted)**; migrations written, NOT run on the dev DB (the main session applies them after a verified backup). M8 is a separate file in `backend/database/deferred_migrations/` and is NOT picked up by `php artisan migrate`; run it only after the M6 code is verified (`php artisan migrate --path=database/deferred_migrations`). See "Implementation notes" at the end.

Original status: **design adopted by the main agent (Opus)** under owner decisions G–K of 2026-11-05 (`docs/PRODUCT_DECISIONS_R1.md`). Proposed by database-specialist and escalated for Opus review. Migrations are additive. On the dev DB they run only after a verified `dev:backup-database`.

## Defaults adopted

1. **Grandfathering:** every existing trainee account is grandfathered as activated (`activation_source='grandfathered'`). Nothing in subscriptions, entitlements, relationships or payments is touched or revoked.
2. **Admin-created trainees** go through the gate. A Super Admin can activate one with a reason (`admin_grant`) or issue a code. Dev provisioning sets `activated_at`.
3. **Redeeming** a code requires a verified email. The activation *request* does not.
4. **Payments before activation** are blocked. A never-activated user activates through the request → admin code path.
5. **Any successfully redeemed code** activates the account. A service-only code activates the account but grants no platform write access, because `subscription.active` still applies.
6. **Codes are single-use and bound to one user.** The "usage limit" is the single atomic redemption plus `expires_at` (1–90 days). There are no multi-use codes.

## Schema (migrations `2026_11_14_1000NN`)

### M1 `users.activated_at` and `activation_source`

- Both columns are added together.
- CHECKs:
  - `(activated_at IS NULL) = (activation_source IS NULL)`;
  - `activation_source IS NULL OR activation_source IN ('grandfathered','code','admin_grant')`.
- Partial index `WHERE activated_at IS NULL`.
- Backfill: trainee-role users get `grandfathered`. Coaches and admins keep NULL; they are exempt in middleware.
- **Activation is a permanent "first unlock" flag.** It is independent of subscription expiry; the lapsed-subscription rules under #6 are unchanged.

### M2 `activation_requests`

- Columns:
  - `user_id`;
  - a unique non-secret `reference` (e.g. `AR-7K3F9Q`), shown to the trainee and the admin to match the request (not a secret and grants nothing);
  - `requested_plan_id` (nullable), `note` (≤ 500 chars);
  - `status` (pending | fulfilled | canceled);
  - `handled_by`, `handled_at`, `resolution_note`, `fulfilled_code_id`.
- CHECKs:
  - pending if and only if `handled_at` is NULL;
  - fulfilled requires a code;
  - canceled requires a note.
- A partial unique allows only one pending request per user, so a repeat request is idempotent.

### M3 Extend `activation_codes` (alters existing constraints; metadata-only)

- New columns:
  - `source` (`payment` | `admin_issue`, default `payment`);
  - `note`;
  - `activation_request_id`.
- `payment_id` and `plan_id` become nullable.
- Shape CHECK: `payment` requires a payment and a plan; `admin_issue` requires neither and needs a note.
- The redeemed-target CHECK v2 keeps the payment branch exactly as today. For `admin_issue`, redemption targets live on the items (M4).
- On SQLite, recreate the partial unique indexes after any `->change()`, or use pgsql-only raw ALTERs.

### M4 `activation_code_items`

- Each item is either platform (plan) or service (plan + relationship + service).
- Snapshots: plan name, duration, effective (coach) price, currency.
- Per-item `redeemed_at` and target FK. Target CHECKs mirror the code-level ones.
- Partial uniques:
  - one platform item per code;
  - one item per (code, relationship, service);
  - unique redeemed targets.

### M5 `coach_plan_prices`

- An override of a global service plan for a coach: `price_minor ≥ 0` and `is_available`.
- Append-only: a change inserts a new row and deactivates the old one.
- Unique active row per (plan, coach). Currency is inherited from the plan.
- `PlanPriceResolver`:
  1. The plan is an active service plan.
  2. If an active override exists, use its price. An unavailable override means the plan cannot be bought.
  3. Otherwise use `plan.price_minor`.
- The client never supplies a price. Payments and code items snapshot the resolved price.

### M6 Performance snapshots on `workout_sets`

- New columns: `trainee_id`, `exercise_name_snapshot`, `performed_at`, `notes` (≤ 500), `revision_count`.
- New column `workout_sessions.program_name_snapshot`.
- Chunked backfill: name from the exercise, trainee and `performed_at` from the session (`performed_at` approximated by `started_at` for history).
- Partial indexes on completed sets: `(trainee_id, exercise_id, performed_at DESC)` and `(trainee_id, exercise_id, metric_type, weight_kg, performed_at)`.
- A model `creating` hook fills any missing snapshot fields.

### M7 `workout_set_revisions` (append-only correction journal)

- Columns:
  - `original_set_id` (no FK), `workout_session_id`, `trainee_id`, `exercise_id`;
  - `edit_batch_id` (uuid);
  - `change_type` (added | updated | removed);
  - `before` and `after` (jsonb);
  - `reason`, `changed_by`, `changed_at`.
- CHECKs tie `change_type` to the before/after nullability.

### M8 Enforce snapshots NOT NULL (`NOT VALID` → `VALIDATE`)

Runs only after the code that writes the snapshots is deployed.

## Session edits (fixes a confirmed defect)

`WorkoutSessionService::update()` currently **hard-deletes and re-inserts all sets**, so set history is lost and personal-record rows are wiped. New behaviour:

- Diff by `(exercise_id, set_number)`.
- Update changed rows **in place**, keeping stable ids so personal-record pointers survive.
- Insert new rows; delete only rows absent from the payload.
- Write one revision per change with a shared batch id, and increment `revision_count`.
- Accept an optional `reason`, plus `performed_at` and `notes` per set.

## Gate

- **Middleware** `activated` (`EnsureTraineeActivated`) has a kill-switch, `ACTIVATION_GATE_ENABLED` (default true).
- **Unactivated trainees** get `403 {message, code:'activation_required', activation:{status:'none'|'pending'}}`.
- **Coaches and admins** are exempt.
- **Middleware order:** `auth:sanctum, active, throttle, verified, role, activated`, then `subscription.active`, then `coach.service`.
- **Open routes (no activation needed):**
  - `/health`;
  - `/auth/register`, `login`, `forgot-password`, `reset-password`;
  - the email-verify link;
  - `/auth/me`, which includes `activation:{status, pending_request}`;
  - `logout` and `logout-all`;
  - the verification-notification resend;
  - `GET /activation`;
  - `POST /activation/requests`;
  - `POST /activation-codes/redeem`, which needs a verified email.
- **Gated routes:**
  - `/trainee/*` and `/ai/*`;
  - `/profile`;
  - `/coaches*`;
  - `/exercises*` and `/exercise-categories`;
  - `/subscription` and `/subscription-plans`;
  - `/payments*` and `/receipts*`;
  - `/discounts`.
- **No external contact link:** the API exposes no messaging link or contact configuration. Communication between the Super Admin and the trainee is a manual process outside the app (owner decision L).

## Registration

- **Endpoint:** `POST /api/v1/auth/register`.
- **Fields:** name, email (lowercased, unique), password plus confirmation (the same password rules as reset), locale, timezone, and `accept_terms`.
- **Rejected fields:** role, roles, is_active, activated_at, email_verified_at, coach_id, user_id. The role is forced to trainee.
- **Rate limits:** 5/hour per IP, 3/day per email HMAC, and a global breaker.
- **Creation:** in one transaction, the user, the trainee role, the trainee profile and an audit row (`USER_REGISTERED`).
- **After commit:** the verification email is deferred, and a token is issued with `activation:{status:'none'}`.
- **Email enumeration** (422 when the email is taken) is accepted because a token is issued; it is mitigated by the limits.
- **Email verification:** add a **public signed** verify route (signed URL plus a hash check, no bearer token). Today's link 401s when it is opened from a mail client.

## Redemption (extends `ActivationCodeService::redeem`)

1. Failed-attempt limiter: 10 per hour per user, then 429.
2. Lock the user.
3. Claim the code with `FOR UPDATE`, as today.
4. **`payment` codes:** unchanged.
5. **`admin_issue` codes:** lock the items in id order. For each item:
   - platform → `SubscriptionService::createFromCodeItem` (source `admin_grant`);
   - service → `RelationshipService::createServiceFromCodeItem` (same lock chain; the relationship must be live; stacked; source `admin_grant`, `granted_by` = the issuer);
   - then a per-item UPDATE (affected rows = 1);
   - then one header UPDATE.
6. Any item failure rolls back the whole redemption and returns the generic 422.
7. In the same transaction: set `users.activated_at` (`source='code'`) and mark the linked request fulfilled.
8. Audit rows hold ids only, never the raw code or its hash.

## Admin

- `POST /admin/activation-codes` with `{user_id, items[], expires_in_days 1..90, note, activation_request_id?}`. The plaintext code is returned once.
- `GET /admin/activation-codes`, filtered by source and status.
- `GET /admin/activation-requests` (queue) and `POST …/{id}/cancel`.
- `GET /admin/users/{user}/activation` (history).
- `POST /admin/users/{user}/activate` with a reason.
- Coach prices: `GET/POST /admin/coach-plan-prices` and deactivate.
- Web admin pages for all of the above.

## Progress API (`/trainee/performance/*`)

- `exercises/{exercise}/history`: keyset pagination over completed sets of live, completed sessions, showing the name snapshot.
- `exercises/{exercise}/progress?sessions=10`: per-session aggregates with deltas:
  - **reps at the same weight**, computed with `LAG` partitioned by `weight_kg` (40×8 then 40×9 gives +1);
  - max weight;
  - volume;
  - bodyweight and added load treated as separate configurations;
  - duration at the same distance;
  - estimated 1RM;
  - personal records.
- `summary?period=week|month|90d`: sets, reps, volume, frequency and personal records.
- Exercises are compared by `exercise_id`. A deleted-and-recreated custom exercise counts as a different exercise.

## Implementation notes (2026-11-05)

- **Gate:** `activated` middleware (`EnsureTraineeActivated`), also in the middleware priority list before route-model binding, so an unactivated trainee gets the same 403 for existing and missing ids. Applied to the whole `/trainee/*` and `/ai/*` groups and to the gated shared routes. `ACTIVATION_GATE_ENABLED` parses explicitly: only false/0/off/no disable it; an empty value (copied `.env.example`) keeps it ON.
- **Status values** in `activation.status`: `active` (activated, exempt role, or gate off), `pending` (open request), `none`.
- **Registration:** `POST /api/v1/auth/register` (limiter `register`: 5/hour/IP, 3/day/email HMAC, 60/minute global). The verify link `GET /auth/email/verify/{id}/{hash}` (name `verification.verify`) is now PUBLIC: signed URL plus `hash_equals(sha1(email))`; bad id/hash/signature all answer 403.
- **Redemption:** failed-attempt limiter 10/hour/user (429) in `ActivationCodeService::redeem`; requires a verified email; admin codes deliver all items in one transaction (items locked in id order, one guarded UPDATE each, header stamped last); any failure is the generic 422 and rolls everything back.
- **Admin codes cannot be reissued** (issue a new one; a pending request allows one live code).
- **Pricing:** `PlanPriceResolver` is used by `GET /trainee/coaches/{coach}/service-plans` (`effective_price_minor`, `is_available`, `price_source`), `PaymentService::submit` and code-item issuance. Prices live in `coach_plan_prices` (append-only; the model refuses edits other than the deactivation stamp).
- **Sets:** `WorkoutSessionService::update` diffs by `(exercise_id, set_number)`, updates in place, writes `workout_set_revisions` (one `edit_batch_id` per edit), keeps the name snapshot of kept rows. A `creating` hook on `WorkoutSet`/`WorkoutSession` fills missing snapshots for every creation path.
- **Grandfathering:** M1 backfills trainee accounts; `php artisan activation:grandfather {--apply} {--before=DATE}` is a dry run by default, requires `--before` with `--apply`, and never touches self-registered accounts (audit `user.registered`) or accounts created after the cutoff.
- **Test factories:** `UserFactory` creates activated users (`grandfathered`); use `->unactivated()` for the gate.
