# Plan-based activation codes (owner requirement 2026-11-06)

Status: **implemented in the backend (2026-11-06, uncommitted)**. Migrations `2026_11_15_100001`-`100004` are written and NOT run on the dev DB. Implementation notes: the DB defaults of the new feature columns are TRUE (they perform the backfill; the application writes both flags explicitly), `activation_codes.expires_at` also became nullable (codes without expiry), platform plans still accept month and year units but cap a days-based duration at 730, and the redeemed subscription uses source `admin_grant`. Endpoints: see PAYMENTS.md, SUBSCRIPTIONS.md and API_CONVENTIONS.md.

**Flow:** Subscription plans → payment instructions → activation code → account activation.

This design supersedes "codes bound to a user" (owner decision H) for newly generated codes. The data, behaviour and tests of existing payment codes and admin-issued codes stay supported. Design by the main agent (Opus) from the actual schema. All changes are additive.

## Decisions

1. **Plan features.** Platform trainee plans (`account_type='trainee'`, `service IS NULL`) gain `includes_workout` and `includes_nutrition` (booleans, NOT NULL, default false), with a CHECK that at least one is true.
   - Subscriptions snapshot them in `features_workout` and `features_nutrition`.
   - Backfill both to true on existing plans and subscriptions, so existing subscribers keep full access (grandfathering; nothing is revoked).
   - Coach service plans (`service` set) are unchanged.
2. **Payment instructions.** Add `subscription_plans.payment_instructions` (text, ≤ 4000 chars, nullable). It is admin-authored, displayed verbatim, and escaped. Nothing is invented.
3. **Durations.** Admins create plans in **days**, using `duration_unit='days'` with any `duration_value` from 1 to 730. Existing month and year plans keep working.
4. **Batch codes.**
   - **New source `batch`:**
     - A code belongs to exactly one plan (`plan_id` NOT NULL for batch, enforced by a shape CHECK).
     - `user_id` is **NULL until redemption**. Requires `ALTER COLUMN user_id DROP NOT NULL`, a metadata-only change; the existing payment and admin_issue branches still require it.
     - `payment_id` is NULL.
     - A new `batch_id` FK points to `activation_code_batches`.
   - **`activation_code_batches` table:** id, plan_id, quantity (1–5000 per batch), expires_at (nullable means no expiry; otherwise 1–730 days ahead), note, created_by, timestamps.
   - **Generation:**
     - Uses CSPRNG codes (the existing `ActivationCodeFormat`: 128-bit, Crockford-like alphabet), with the HMAC hash plus pepper as the lookup key.
     - Inserts in chunks of 500 inside one transaction, retrying on the rare hash collision.
     - Audited (batch id, plan, quantity; never the codes).
   - **Viewing and export:**
     - Unused codes keep a Laravel-encrypted copy of the plaintext (`code_encrypted`, nullable) so the admin can view, copy and export them.
     - The copy is **wiped** (set to NULL) on redemption, revocation or expiry sweep.
     - Viewing and exporting are admin-only, rate-limited and audited; the plaintext is never logged.
5. **Code states:** `unused` (unredeemed, unrevoked, unexpired), `redeemed`, `expired` and `revoked`. State is computed from the columns, plus a status filter in admin listings.
6. **Redemption** (`POST /activation-codes/redeem {code, plan_id?}`, for the authenticated trainee):
   1. Normalize the code, hash it, and run one conditional UPDATE:
      `UPDATE … SET user_id=:me, redeemed_at=now, code_encrypted=NULL WHERE code_hash=:h AND source='batch' AND user_id IS NULL AND redeemed_at IS NULL AND revoked_at IS NULL AND (expires_at IS NULL OR expires_at>now)`
      Exactly one row must change; otherwise the request fails generically. This makes the first redemption win globally and makes concurrent attempts safe.
   2. If the client sends `plan_id` and the code's plan differs, reject with 422 `code_plan_mismatch`. This is evaluated only for a code that is otherwise redeemable: a used, expired or revoked code answers with the generic 422 whatever `plan_id` is sent. **Residual oracle (accepted for UX):** a caller who already holds a valid code can learn that it belongs to another plan. It needs a valid 128-bit code, every mismatch counts as a failed attempt in the 10-per-hour lockout, and the route is throttled, so it cannot be used to probe codes. The code stays unredeemed: the check runs before the UPDATE, under a `FOR UPDATE` read. The backend uses the code's own plan regardless of what the client sent.
   3. Create the subscription from the **batch snapshot** (duration, features, price and currency are frozen on `activation_code_batches` when the batch is generated, so a later plan edit never changes what a code grants; the plan name is read live). If the user already has an active subscription, it stacks after it. Otherwise it **starts at redemption**, with the end computed by `DurationCalculator` in the **trainee's timezone** (`SubscriptionService::timezoneFor`, the trainee profile timezone, the same as every other subscription path).
   4. Link `redeemed_subscription_id`, set `users.activated_at` (`source='code'`), and audit.
   5. Existing guarantees stay: verified email required, a failed-attempt lockout of 10 per hour, and the generic 422 `invalid or expired`.
   6. Payment and admin_issue codes keep their own paths.
7. **Feature enforcement.**
   - New middleware `subscription.feature:workout|nutrition`, used together with `subscription.active:trainee` on trainee writes. It checks the current subscription's feature snapshot.
   - **Workout** applies to own programs, custom exercises, own schedule generate/cancel, and AI adopt-workout.
   - **Nutrition** applies to own nutrition-plan writes and AI adopt-nutrition.
   - **Workout** also applies to logging or editing a session on a **trainee-owned** program (checked in `WorkoutSessionService` from the program owner) and to **standalone** cardio create/edit (no planned item on a coach program; `WorkoutFeatureGate`).
   - Logging sessions or cardio on **coach-assigned** programs, measurements, and AI chat need only an active subscription.
   - The features shown by `GET /subscription` use the same rule as enforcement: the union of all non-canceled subscriptions that cover now.
   - Reads stay open (#6).
   - New 403 code `subscription_feature_required`, with `feature` in the body.
8. **Pre-activation access.** `GET /activation/plans` is open without activation (auth plus trainee role). It lists active platform trainee plans: name, description, duration, price, currency, included features, payment instructions. Flutter shows it before and after activation; `/subscription-plans` stays for activated users.
   Deactivating a plan stops new sales and new batches only. Its already generated codes **still redeem** (the customer has paid). `POST /admin/subscription-plans/{plan}/deactivate` accepts `revoke_unused_codes=true` plus a `reason` to also revoke every unused code of the plan. A plan that has activation codes can no longer change its `service`.
9. **Activation requests:** the backend is unchanged. They are no longer the primary UI path.
10. **Admin:**
    - **Plans:** create, edit (name, description, price, currency, days, instructions, features, active) and deactivate. Plans are never deleted.
    - **Batch generation:** pick a plan from a dropdown, then quantity, expiry and note.
    - **Code listing:** a paginated list filtered by plan, batch, status and prefix search, with view/copy/export of unused codes to CSV and revoke (single or bulk, with a reason).
    - **History:** per-plan redemptions and subscription history.
    - Available on the web dashboard and through the API.
