# One More Rep - Subscriptions (M4 Subscription Core)

Implements PRODUCT_DECISIONS_R1 #6 (trainee read-only after expiry), #7 (coach expiry), #8 (flexible plans) and interpretations I-5 (stacking) and I-7 (money). Payments, discounts, receipts and activation codes are M5; M4 only provides the plan, subscription and enforcement core plus super-admin grants.

## Plans (`subscription_plans`)

- Managed only by `super_admin` (API `/api/v1/admin/subscription-plans`, web `/admin/subscription-plans`). Create, edit, activate and deactivate; **no delete** (history keeps a snapshot).
- Each plan targets exactly one `account_type` (`coach` or `trainee`), which is immutable after creation. Name is unique per account type, case-insensitive (`name_normalized`).
- Duration: `duration_unit` (`days|months|years`) plus `duration_value` (days <= 3650, months <= 120, years <= 10, always >= 1). Price: `price_minor` (integer piastres, >= 0) with `currency` (`EGP`).
- Coaches and trainees see only **active plans of their own account type** (`GET /api/v1/subscription-plans`, and inside `GET /api/v1/subscription`). A plan of the other account type can neither be listed nor granted (422).

## Subscriptions (`subscriptions`)

Each row copies the plan (`plan_name`, `plan_account_type`, `duration_*`, `price_minor`, `currency`) when created. **Editing or deactivating a plan never changes an existing subscription.**

Status lifecycle: `scheduled -> active -> expired`, and `scheduled|active -> canceled`. The status column is a maintained label; **access is computed from timestamps**:

> A user has access of account type T if a non-canceled subscription of type T exists with `starts_at <= now < ends_at` (UTC; `ends_at` is exclusive).

The hourly command `subscriptions:sync-status` (scheduled in `routes/console.php`) expires active rows whose `ends_at` passed and activates scheduled rows whose `starts_at` passed. It is idempotent, locks one user at a time, works in chunks of user ids and audits each transition once. A late run never extends or removes access. Grant and cancel run the same per-user sync under the user row lock first, so the one-active-subscription unique index cannot trip on a stale label.

### Stacking (I-5)

A grant for a user who already has active or scheduled subscriptions starts when the latest of them ends (no overlap, no gap); otherwise it starts now. It is `active` if it starts now, else `scheduled`. Cancelling one subscription does not shift later stacked ones (a gap is possible until the next one starts). Grants, cancels and syncs for a user are serialised by a row lock on that user.

### Duration rule (`App\Support\Subscriptions\DurationCalculator`)

1. Convert the start instant to the account holder's timezone: `trainee_profiles.timezone` for trainees, `users.timezone` for everyone else, falling back to `config('app.default_user_timezone')` (`Africa/Cairo`) when empty or invalid.
2. Add calendar units in that timezone: days = `addDays`; months = `addMonthsNoOverflow`; years = `addYearsNoOverflow`. The local wall-clock time is preserved.
3. Convert the result to UTC and store it.

Examples: Jan 31 + 1 month = Feb 28 (Feb 29 in a leap year); Feb 29 + 1 year = Feb 28; Aug 31 + 1 month = Sep 30. Values <= 0 (or above the unit maximum) are rejected.

### Money (`App\Support\Money`)

Integer minor units (100 per major unit) and basis points (10000 = 100%). `percentOf` rounds half-up and is the only place rounding happens. Web forms take a decimal major-unit string (`650.50`, at most 2 decimals) which is parsed to minor units without floats. Reused by M5.

## Granting and cancelling (M4)

Super admin only. `POST /api/v1/admin/users/{user}/subscriptions` (`plan_id`, `reason` required) creates a `source = admin_grant` subscription. The user's role must match the plan's account type and the plan must be active (else 422). `POST /api/v1/admin/subscriptions/{subscription}/cancel` (`reason` required) cancels an active or scheduled subscription; expired or already canceled ones return 422. The same actions exist on the web user page `/admin/users/{id}` (history with snapshot fields, grant form, cancel form). Reasons are stored on the row and shown to admins only; they are never written to audit metadata.

Audit actions (IDs and enums only): `subscription_plan.created|updated|activated|deactivated`, `subscription.granted|canceled|expired|activated`.

## Enforcement (`subscription.active:{trainee|coach}` middleware)

Blocked API calls return `403 {"message": "...", "code": "subscription_expired"}`; blocked web calls redirect with an `error` flash. The code is the same whether the subscription expired, was canceled or never existed. `config('subscriptions.enforce')` (`SUBSCRIPTIONS_ENFORCE`, default true) disables enforcement for local/demo use only. Super admins are never subject to it. Login, logout, profile, `GET /subscription` and `GET /subscription-plans` are always allowed.

| Area | Expired trainee | Expired coach |
|------|-----------------|---------------|
| `POST/PATCH /trainee/sessions`, `/cardio`, `/progress` | blocked | n/a |
| `POST/PATCH /trainee/programs` (own programs), `POST /trainee/schedule/generate`, `POST /trainee/schedule/{entry}/cancel` | blocked | n/a |
| Trainee reads: history, measurements, profile, PRs, schedule, analytics, relationships, own programs | allowed | n/a |
| Trainee `DELETE` of own sessions/cardio/measurements/programs | allowed (cleanup of own data, not "new" activity) | n/a |
| Assignment-derived reads: `GET /trainee/assignments[/{id}]`, `GET /trainee/schedule`, program/day detail (`WorkoutProgramPolicy::view`), exercises reachable only through assignments (`ExercisePolicy`, `ExerciseService::visibleTo`) | only assignments **created while a trainee subscription covered that instant**, the trainee's own programs, and assignments they already logged sessions against; later coach programs are hidden (404 / omitted) until renewal | n/a |
| Coach `POST/PATCH/DELETE /coach/programs`, `POST /coach/programs/{p}/assignments`, `POST /coach/assignments/{a}/end`, schedule generate/cancel for a trainee, `POST /coach/exercise-requests` (API and web) | n/a | blocked |
| Coach read-only views (trainees, their progress/workouts/cardio/analytics/PRs/schedule, programs, assignments, relationships, exercise requests) | n/a | allowed (read-only) |
| Trainee logging against existing assigned programs | allowed while the **trainee** has access; a lapsed **coach** subscription never blocks it | |

Relationships and history are never ended or deleted by expiry (#7). Renewal restores access immediately (access is timestamp based).

"New coach programs" (#6) is interpreted as coach assignments created after the trainee's access lapsed. Assignments that began while subscribed, or that already have logged sessions, stay visible so existing history stays interpretable. The rule lives in one place, `SubscriptionService::applyTraineeVisibility()` / `restrictToHistoricalAccess()`. A canceled subscription covers the period up to `canceled_at` (an assignment created during a paid period that was later canceled stays visible). A coach may still assign programs and generate schedules for a lapsed trainee; the entries stay hidden from the trainee (but visible to the coach) until renewal. Trainee-owned programs are never hidden.

## Purchases (M5)

Subscriptions are also created by `SubscriptionService::createFromPayment()` from an approved payment: a coach purchase on approval (`source = payment_approval`) or a trainee activation-code redemption (`source = activation_code`). `payment_id` is set, `granted_by` stays null, the plan snapshot comes from the payment (what was bought and priced), and the new subscription stacks after the user's latest active or scheduled one (I-5) under the same user row lock. `price_minor` on the subscription is the plan price at purchase; what was actually paid is on the payment and receipt. The purchase and renewal endpoints are not behind `subscription.active`. See `docs/architecture/PAYMENTS.md`.

## Role resolution (account type of a user)

One resolver decides it, `App\Services\Subscriptions\SubscriptionAccountTypeResolver` (exposed as `SubscriptionService::resolution()` / `accountTypeFor()`). Every call site uses it; there is no "coach wins" path.

| Roles held | Resolution | Effect |
|---|---|---|
| pure `super_admin` (no coach/trainee role) | `super_admin` | No subscription needed; passes `subscription.active`; no self subscription (403); cannot be granted or purchase one. |
| exactly one of `coach` / `trainee` | that account type | Normal behaviour. |
| both `coach` and `trainee`, **or `super_admin` combined with `coach` and/or `trainee`** | `ambiguous` | `GET /subscription` and `GET /subscription-plans` return **409** `account_type_ambiguous`; `subscription.active` returns **403** `account_type_ambiguous` (web: redirect with flash) when enforcement is on; `hasAccess()` is false for both types even if subscription rows exist; payment submission is refused (403 policy, 422 in the service); activation-code redemption fails with the generic 422; payment approval returns 409 and the payment stays `submitted`; admin grant returns 422 on `user`. The admin user page shows an "Ambiguous account" warning and no grant form. |
| neither | `none` | No access; no self subscription (403); grant refused (422). |

Admin grant, payment approval, activation-code redemption and `createFromPayment()` also refuse to create a subscription whose `account_type` differs from the user's unambiguous resolved type. Admin account creation (`AccountProvisioningService`, API and web) accepts exactly one role (`coach` or `trainee`; `roles` is prohibited), so it cannot create ambiguous accounts. The only way to become ambiguous is a role added outside that flow; fix it by removing the extra role (no tool does this automatically).

The super_admin exemption is deliberately narrow (the owner has not confirmed a wider one). Coach-route authorization never uses a super_admin shortcut for a coach: the `access-trainee` gate and `AuthorizesCoachAccess` apply the normal active-assignment check to anyone holding the coach role, so a super_admin+coach cannot read or write unassigned trainees through coach routes. Activation-code redemption re-checks the role under the user row lock; any failure (including a role change mid-transaction) rolls back, leaves the code unredeemed, writes the `activation_code.redeem_failed` audit row and returns the generic 422. Discount issuance also requires an unambiguous trainee.

With `SUBSCRIPTIONS_ENFORCE=false` the middleware does not block anything, ambiguous accounts included.

## Hardening notes

- Role resolution is centralized (see "Role resolution" below). Multi-role accounts are ambiguous and fail closed everywhere.
- `Subscription` rejects (LogicException) any update to identity/snapshot columns (`plan_name`, `plan_account_type`, `duration_*`, `price_minor`, `currency`, `user_id`, `account_type`, `starts_at`, `ends_at`, `source`, `granted_by`, `plan_id`, and `payment_id` once set); only `status` and the `canceled_*` columns change.
- Grant and cancel audit metadata include the admin-entered `grant_reason` / `cancel_reason` plus `starts_at` / `ends_at` (admin free text, not personal data).
- Boot logs a warning when `app.env=production` and `subscriptions.enforce` is false. The client `GET /subscription` response no longer exposes the enforcement flag.

- Snapshot immutability at database level is proposed in `docs/database/SUBSCRIPTION_IMMUTABILITY_TRIGGER_PROPOSAL.md` (not applied; no migration written).
- Stacking and cancellation behaviour (immutable dates, gap after cancelling the active one, exclusive `ends_at`) is locked by `SubscriptionStackingCancellationTest`. Whether the gap should be closed is open decision D-R4.

## Plan features (2026-11-06; PLAN_CODES.md)

- Platform trainee plans carry `includes_workout` and `includes_nutrition` (at least one true) and `payment_instructions` (<= 4000 characters, shown verbatim as escaped text). New platform plans are created in days (1..730); month and year plans keep working. Coach and coaching-service plans are not feature-gated (their flags are ignored).
- A subscription snapshots the flags in `features_workout` / `features_nutrition` when it is created (grant, payment approval, admin-code item, plan code). Editing a plan never changes existing subscriptions. The migration defaults both columns to TRUE, so every existing plan and subscription keeps full access (grandfathered).
- Middleware `subscription.feature:workout|nutrition` always follows `subscription.active:trainee` and answers 403 `{message, code: 'subscription_feature_required', feature}`. Workout: own programs (create/update), custom exercises (create/update), own schedule generate/cancel, AI adopt-workout. Nutrition: own nutrition plans (create/update), AI adopt-nutrition. Measurements, sessions, cardio, AI chat, reads and deletes only need an active subscription.
- Workout is also required to log or edit a session on a trainee-owned program and for standalone cardio (service-level check); coach-assigned programs and planned cardio on them only need an active subscription.
- `GET /subscription` returns `data.features` (the union of the features of all non-canceled subscriptions covering now, the same rule as enforcement; both false without access) and every subscription resource carries `features`. `/auth/me` is unchanged.
- `GET /activation/plans` (auth + trainee role, open before activation) lists the active platform trainee plans for the pre-activation screen.

## Operations

- `php artisan subscriptions:rollout-report [--json]` is a read-only counts report (see SUBSCRIPTIONS_ROLLOUT.md).
- The scheduler must run (`php artisan schedule:run` every minute) for status labels; access does not depend on it.
- Migrations `2026_11_03_100001` / `100002` are additive; their `down()` refuses when rows exist. `subscriptions.payment_id` gets its FK to `payments` (PostgreSQL only) in M5 migration `2026_11_04_100008`.

## Coach web renewal (2026-11-10)

`GET /coach/subscription` (route `coach.subscription`) shows the coach's current subscription, end date, features, subscription history, own payments and the active coach plans with price, currency, duration, features and the plan's payment instructions (escaped plain text). It is inside `auth`, `web.verified`, `active` and `role:coach` but deliberately NOT behind `subscription.active`, so an expired coach can renew; the expiry banner and a "Subscription" nav item link to it. Non-coaches get 403, guests are redirected to login. The page contains no messaging or external contact links (owner decision L).

Coaches renew by manual payment only. Activation codes are trainee-only (`ActivationCodeService::redeem` and plan-code generation accept trainee accounts only), so the page has no code form; changing that would be a business-rule change.
