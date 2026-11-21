# Backend audit — P1 (2026-11-04)

Three independent read-only audits over the whole Laravel backend (58 migrations, 214 routes):
- schema (database-specialist)
- security (security-reviewer, Opus)
- code quality and performance (general-purpose)

**No Critical findings.** The decisions below were taken by the main agent (Opus) under the owner's 2026-11-04 directive. That directive explicitly asks for fixes to cascades, indexes, constraints, validation, N+1 queries, races, rate limits and leaks; migrations are allowed after a verified backup.

## Decisions — schema (P2 migrations `2026_11_11_*`)

| ID | Finding | Decision |
|---|---|---|
| M-A (High) | User FKs `cascadeOnDelete` on 11 history tables. A raw `DELETE FROM users` wipes training, relationship and achievement history. | **Change to RESTRICT** (NOT VALID, then VALIDATE). `down()` restores CASCADE. Flip the 3 integration tests that asserted the cascade. Account data (`user_roles`, profiles) stays CASCADE. |
| M-B (Med) | Attribution FKs (`audit_logs.actor_user_id`, `reviewed_by`, `assigned_by`, all `deleted_by`) are SET NULL, so the "who" is lost. | **Change to RESTRICT.** The append-only trigger on `audit_logs` stays a proposal (owner). |
| M-C (High/Med) | Missing indexes: `payments.relationship_id`/`plan_id`; `personal_records` FK columns; schedule/cardio links; `nutrition_plans.relationship_id`; `audit_logs.created_at`; `workout_sessions(trainee_id, completed_at)`. | **Add** (`IF NOT EXISTS`, partial where nullable). |
| M-D (Med) | Payment discount snapshot, sign, currency and duration_unit checks are missing. The activation-code redemption target is not unique or consistent. `weight_reps` sets allow `added_load_kg`. | **Add CHECKs and partial uniques.** NOT VALID, then VALIDATE; a failure stops safely. |
| M-E (Med) | `exercise_requests` state is unconstrained. | **Add the state CHECK.** |
| M9 (Med) | Public exercise names can be duplicated. | **Unique `lower(btrim(name)) WHERE is_public`**, in its own migration so a duplicate cannot block the others. |
| M5 (Med) | Entitlement overlap is enforced in the app only. | **Keep the app-level check.** A `btree_gist` EXCLUDE needs an extension privilege; documented as an owner option. |
| M8 | `pending_primary_unique` left over from one-coach-per-trainee. | **Drop it** (multi-coach, owner decision A). |
| L8 | Multiple active nutrition plans. | **Allowed, as designed.** |

## Decisions — security

| ID | Finding | Decision |
|---|---|---|
| S-M1 | A payment reference can be claimed by the first submitter (screenshot theft); the error message is distinct, which leaks whether a reference exists. | Accept duplicate references and **flag both payments for admin review**, with a generic message. The approve UI shows the conflict and requires matching `payer_identifier` to verified contact data. Documented in PAYMENTS.md. |
| S-M2 | No per-account login limit across IPs; failed logins are not audited. | Add a per-account hourly limiter and a failed-login audit (user id or email hash only). |
| S-L1 | Web coach writes are not throttled, including schedule generate. | Add the `schedule-generate` limiter and a per-user web coach write limiter. |
| S-L2 | The web program page lists former or non-entitled trainees. | Scope it to live workout-entitled relationships. |
| S-L3 | 403/404 existence oracles (`/coach/trainees/{id}`, role-mismatch binding). | Add `coach.service:any` on `/coach/trainees/{trainee}`, and a test that pins middleware order. |
| S-L4 / Q-H4 | Non-numeric ids return 500 on PostgreSQL. | Global `Route::pattern` numeric for every id parameter. |
| S-L5 | Reissuing a code on a voided-receipt payment. | Refuse unless an explicit override reason is given (audited). |
| S-L6 / Q-M12 | PII in logs: SQL bindings and mail recipients; EXIF in payment evidence. | Report a scrubbed `QueryException` (SQLSTATE only); strip EXIF from image evidence. |
| — | `SUBSCRIPTIONS_ENFORCE=false` in production only logs a warning. | `app:production-check` already FAILs on it. Keep the warning and document it. |

## Decisions — code quality and performance

| ID | Finding | Decision |
|---|---|---|
| Q-H1 | N+1 queries from `Gate::allows` inside nested resources, plus uncached `hasAccess`. | Request-scoped memoization of subscription access and `CoachServiceAccess`. Remove the duplicate program check. Precompute visibility in controllers. Enable `preventLazyLoading` outside production. |
| Q-H2 | Trainee 10-active-program cap bypassed by reactivating via PATCH. | Enforce under a trainee lock. |
| Q-H3 / Q-H5 | Lock-order inversions (assignment/session before trainee), and no retries, so a deadlock returns 500. | "Trainee lock first" rule on every trainee-scoped write. Add `attempts: 3` to transactions. Render 40P01/40001 as 409 `conflict_retry`. |
| Q-M1..M3 | Lazy loads on payment responses; dashboard loads whole trees just to count; the view composer queries per partial. | Eager-load relations, use `withCount`, and share the composer value once per request. |
| Q-M4 | `assign` reports every `QueryException` as a duplicate. | Catch only `UniqueConstraintViolationException`. |
| Q-M5 | `ProfileController` `firstOrCreate` race; business logic in the controller. | Move to `ProfileService` with a user lock and `createOrFirst`. |
| Q-M6 | `exists:` rules on set and program exercises (up to 210 queries; private-id oracle). | Replace with `integer|min:1`; the services already validate. |
| Q-M7/M8/L4/L5 | Unbounded dates, DOB, password lengths and `per_page`. | Add bounds. |
| Q-M9/M10/L6/L7 | Error shape, envelope, status codes and dates are inconsistent; `ModelNotFound` leaks the class name. | One error shape `{message, code, errors?}`; generic 404; an `AuditLogResource` with pagination and filters; ISO-8601 dates via one helper. Document the 200/201/204 rules. |
| Q-M13..M16 | PR recalculation and achievement facts load the full history; heavy workspace payloads; analytics days bucketed in UTC. | Aggregate queries and bounded windows; summaries in lists; bucket by trainee timezone. |
| Q-L11 | Dead code: Forgot/ResetPasswordRequest, the `voucher` limiter, unused relations. | Delete the confirmed-unused ones. `extendService` is exposed as an admin route. |
| §8 | No notifications for payment approval or rejection, or code issuance. | Documented gap. A queue and notifications are needed post-AI (owner: mail provider). |
| §9 | No AI code exists. | Built in P7–P9. |
