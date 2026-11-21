# One More Rep — API Conventions

## Versioning
- All API routes under `/api/v1/`

## Authentication
- Use Laravel Sanctum tokens via `Authorization: Bearer {token}`
- Protected routes require `auth:sanctum`
- Active users required (`active` middleware), verified for coach/admin (`verified`)

## Authorization
- Role-based via `role:{role}` middleware
- Tenant isolation enforced server-side; never trust client IDs

## Requests/Responses
- JSON requests/responses
- Validation errors return 422 with field errors
- Auth errors: 401 Unauthenticated, 403 Forbidden
- Use API Resources for consistent shapes

## Pagination
- Use pagination for lists; enforce max page size (see PaginationConfig)
- Include pagination metadata

## Rate Limiting
- Apply rate limits to auth, password, and verification endpoints (registration has its own `register` limiter: per IP, per email digest and a global breaker)
- `auth` (API and web login) also has a per-account budget of 20 attempts per hour across all IPs, keyed by email only. Failed logins are audited (`auth.login_failed`) with the user id, or the SHA-256 of an unknown email; passwords are never recorded.
- Web coach writes share the per-user `coach-web-writes` limiter (120/min); schedule generation also uses `schedule-generate`.
- The unused `voucher` limiter was removed (discounts and codes use `payments` and `activation-redeem`).

## Security
- No secrets in responses/logs
- Server-side enforcement of all business rules
- Nested resources are omitted when the caller cannot view them; do not leak private program/exercise data through shared trainee history
- Cross-tenant scoped path resources return **404** where they exist, not **403**

## Dates
- Timestamps in resources are ISO-8601 in UTC with an explicit offset, for example `2026-11-04T09:30:00+00:00`, produced by one helper (`App\Support\Iso::at`). Calendar dates (`measured_on`, `starts_on`, `transaction_date`) stay `YYYY-MM-DD`.
- Input bounds: dates must be on or after 2000-01-01; date of birth is `YYYY-MM-DD`, after 1900-01-01 and at least 13 years ago. Email, password and token inputs on login, forgot and reset are limited to 255 characters. Id filters are `integer|min:1`; `per_page` is `1..100`.
- Analytics buckets days and weeks in the trainee's profile timezone (`ScheduleService::timezoneFor`), not UTC.
- Route ids must be numeric; a non-numeric id never reaches the controller (404).

## Date Ranges and Analytics
- Date filters use `Y-m-d`
- Analytics defaults to the last 30 days when `from`/`to` are omitted
- Reversed ranges, ranges longer than 366 days, and future `to` dates are rejected with **422**
- Analytics summaries include `has_data`; zero totals alone do not prove data exists

## Training Conventions
- Workout program days are numbered 1-7 and unique per program
- Exercise `sort_order` is unique **per program day**, not globally
- Program schedule replacement is rejected after assignment history exists; create a new program version
- Workout-session sets must reference exercises in the assigned program
- Mutations that change training access are audited without sensitive values

## Endpoint Changes (relationship and account management)
Removed:
- `POST /api/v1/auth/register` (public trainee registration, owner decision G; returns a token; the role is always `trainee`)
- `GET /api/v1/auth/email/verify/{id}/{hash}` (public, signed)
- `POST /api/v1/trainee/relationships`, `POST /api/v1/trainee/relationships/{id}/cancel`, `POST /api/v1/trainee/relationships/{id}/end`
- `POST /api/v1/coach/requests/{id}/approve`, `POST /api/v1/coach/requests/{id}/reject`, `POST /api/v1/coach/relationships/{id}/end`

Added (super_admin only):
- `POST /api/v1/admin/users` (body `name`, `email`, `role` in `coach|trainee`, optional `locale`, `timezone`; returns 201 with the user resource and `meta.reset_link_sent`, no token)
- `GET|POST /api/v1/admin/relationships`, `POST /api/v1/admin/relationships/{id}/end`, `POST /api/v1/admin/relationships/{id}/reject`

Removed (read-only): `GET /api/v1/coach/requests` and `GET /api/v1/coach/requests/{id}`. `GET /api/v1/coach/relationships` now returns active rows only.

Added (exercise request workflow):
- Coach: `POST /api/v1/coach/exercise-requests` (body `name`, `muscle_group`, optional `equipment`, `instructions`, `justification` max 1000; throttled 20/hour/user; returns 201), `GET /api/v1/coach/exercise-requests` (own, paginated, filter `status`), `GET /api/v1/coach/exercise-requests/{id}` (other coach's request returns 404)
- Super admin: `GET /api/v1/admin/exercise-requests` (paginated, `status` defaults to `pending`), `GET /api/v1/admin/exercise-requests/{id}`, `POST /api/v1/admin/exercise-requests/{id}/approve` (optional edits `name`, `muscle_group`, `equipment`, `instructions`), `POST /api/v1/admin/exercise-requests/{id}/reject` (`reason` required, max 1000)
- Errors: 422 for duplicate names, prohibited fields (`status`, `requested_by`, `reviewed_by`, `approved_exercise_id`) and validation; 409 when approving or rejecting a request that is no longer `pending`
- The requester's email is returned only to super admin responses (`requester` object)

Web (Laravel pages, not under `/api/v1`):
- Coach: `POST /coach/exercise-requests` (form on `/coach/exercises`); Super admin: `GET /admin/exercise-requests`, `POST /admin/exercise-requests/{id}/approve|reject`
- Guests: `GET|POST /forgot-password`, `GET /reset-password/{token}`, `POST /reset-password` (the target of the set-password and reset emails)
- Super admin: `GET /admin/users/create`, `POST /admin/users`

Read-only relationship GET routes for trainees and coaches are unchanged. Exercise create/update reject `is_public` with 422.

## Conventions for relationships
- A trainee has at most one active coach; assigning a second returns 422.
- Mutations that would change tenant access are admin-only and audited.

## Error codes
Error bodies are `{"message": "...", "code": "..."}`; `code` is stable and safe to branch on in clients, `message` is human readable and may change.

| HTTP | `code` | When |
|---|---|---|
| 403 | `subscription_expired` | A subscription-protected write without a current subscription of the account type (see SUBSCRIPTIONS.md). |
| 403 | `subscription_feature_required` | The current subscription does not include the feature (`feature` = `workout` or `nutrition` in the body; also returned by session and cardio writes on own programs). Checked after `subscription_expired`. |
| 422 | `code_plan_mismatch` | `POST /activation-codes/redeem` with a `plan_id` that is not the plan of the code. The code is NOT consumed. |
| 409 | `code_not_viewable` | Admin reveal of a plan code that is redeemed, revoked, expired or already wiped. |
| 403 | `account_type_ambiguous` | Multi-role account that cannot be resolved to one subscription type (fails closed). |

`coach_managed_trainee` (I-8) was removed on 2026-11-02: trainees may create own programs with 0, 1 or 2 coaches. A coach without the needed service entitlement for a trainee gets the same response as for an unrelated trainee (no code), so relationship existence is never revealed.

Since 2026-11-04 (P2-B, Q-M9) **every** API error has one shape, `{message, code, errors?}`; `errors` appears only on 422 and keeps its Laravel meaning (field => list of messages). `message` and `errors` are unchanged, `code` is additive. Generic codes:

| HTTP | `code` | When |
|---|---|---|
| 401 | `unauthenticated` | Missing or invalid token. |
| 403 | `forbidden` | Role or policy denial. The status of an `AuthorizationException` is respected (a policy that denies as 404 returns 404 `not_found`). |
| 403 | `account_disabled` | Authenticated account is deactivated (the token is revoked). |
| 404 | `not_found` | Missing record, unmatched route, non-numeric id, or a record the caller may not know exists. The message is always `Not found.` and never names a model class. |
| 409 | `conflict` | State conflict, for example a payment already reviewed. |
| 409 | `conflict_retry` | A deadlock or serialization failure (SQLSTATE 40P01/40001) that survived the built-in retries: repeat the request. |
| 422 | `validation_failed` | Validation, including failed login and failed password reset (they are `ValidationException`s on `email`, status 422 unchanged). |
| 429 | `too_many_requests` | Throttled (`Retry-After` header kept). |

Failed login stays 422 with the same generic message whether the password is wrong, the email is unknown or the account is disabled (no account oracle); `account_disabled` is returned only for an already authenticated token. For an ambiguous account (several roles) the subscription guard keeps returning 403 `account_type_ambiguous`.

Status rules: `200` read or update, `201` create (including payment submission, activation code redemption and code reissue), `204` is not used, `409` state conflict, `422` input the caller can fix, `404` for anything outside the caller's tenant scope.

Responses carrying neither a specific `code` nor one of the generic codes above must not be parsed for behaviour.

## Idempotent session creation

`POST /api/v1/trainee/sessions` accepts an optional `client_session_id` (UUID v4, generated by the client once per workout draft). If the same trainee repeats the request with the same key (for example after a timeout where the response was lost), the API returns the **existing** session with **200** instead of creating a duplicate; a first successful create returns **201**. Keys are case-insensitive and scoped per trainee. A soft-deleted session frees its key. Requests without the key behave as before. Backed by the PostgreSQL partial unique index `workout_sessions_trainee_client_id_unique` (migration `2026_11_08_100003`).

## Paid service plans (D-5)
- `POST /api/v1/payments` accepts `relationship_id` (integer) for coaching service plans only; a platform plan with it, or a service plan without it, is 422. Another trainee relationship, an unknown, an ended or an unlinked-coach relationship all return the same 422 on `relationship_id`.
- `GET /api/v1/trainee/coaches/{coach}/service-plans` (trainee): active service plans for the live relationship with that coach, `meta.relationship_id` and `meta.coach`; 404 when there is no live relationship.
- `GET /api/v1/subscription-plans` and `available_plans` list platform plans only. Plan resources gain `service` (`workout|nutrition|null`).
- Admin plan create/update accept `service` (trainee plans only; immutable once payments or subscriptions reference the plan). `GET /admin/subscription-plans?service=platform|workout|nutrition`; `GET /admin/payments?service=...`.
- Payment, receipt and activation-code resources gain `service`, `relationship_id` (payment) and `coach {id, display_name}`. Approve returns 409 when the relationship has ended or an open-ended entitlement blocks stacking.
- `POST /api/v1/activation-codes/redeem` returns a subscription resource for platform codes and a service entitlement resource (`service`, `relationship_id`, `source`, `payment_id`) for service codes; every failure remains the same generic 422.

## Audit log API (Q-M10)
`GET /api/v1/admin/audit-logs` is paginated (`data`, `links`, `meta`) with filters `action`, `entity_type`, `actor_id` and `per_page` (max 100). Each row is `{id, actor_user_id, actor: {id, name}|null, action, entity_type, entity_id, metadata, created_at}`; metadata keys containing "email" are removed. Before 2026-11-04 the endpoint returned the latest 100 rows unpaginated, with `actor.email`.

## Admin: extend a service entitlement
`POST /api/v1/admin/relationship-services/{entitlement}/extend` with `{ends_at, reason}` (`ends_at` may be `null` for open-ended; otherwise future and later than the current end; `reason` 3-1000 characters). Super admin only; audited as `relationship_service.extended`. Returns the entitlement resource.

## Review round additions (2026-11-04)
- `POST /api/v1/admin/payments/{id}/approve` also accepts `confirmed_payer_contact`; 409 `reference_already_approved` when another payment with the same reference is approved.
- Login: the per-account limit now counts **failed** attempts only (20 per hour per account, all IPs; 429 with `Retry-After`). A correct password is not blocked by attempts that succeeded. Unknown-email audit rows store an HMAC (`email_hmac`) instead of a plain hash.
- `POST /admin/relationship-services/{id}/extend`: `reason` is required by the service; an admin who is the coach or the trainee of the relationship gets 403.


## Independent workouts: custom exercises (P5, 2026-11-12)
- `GET|POST /api/v1/trainee/exercises/custom`, `PATCH|DELETE /api/v1/trainee/exercises/custom/{id}` (trainee role; writes need `subscription.active:trainee` and `throttle:custom-exercises`, 30/min and 400/day per user). The id is not route-model-bound: another trainee's, a retired and a missing id are the same 404; a coach gets 403 from the role gate for every id. `PATCH` authorizes ownership before validating, so a 422 never reveals that an id exists.
- `GET /api/v1/exercises?include_custom=1` (trainee only; ignored for coaches) adds the caller's own active custom exercises, flagged `is_custom: true`. `GET /exercises/{id}` returns 404 (not 403) for another user's trainee-created exercise.
- Own-program payloads (`POST /trainee/programs`, `PATCH /trainee/programs/{id}`): each exercise row has exactly one of `exercise_id` or `custom_exercise {name, metric_type?}`, plus `target_sets`, `target_reps` (reps per set, maps to min = max; mutually exclusive with `target_reps_min/max`), `rest_seconds`, `notes` (max 500), `sort_order`. `PATCH` with `days` replaces the exercises of each day (days matched by `day_number`, ids kept) and is allowed after sessions were logged; `cardio_items` omitted = unchanged.
- `DELETE` answers `{data: {id, outcome: deleted|retired}}`. Full contract: docs/architecture/INDEPENDENT_WORKOUTS.md.


## Spartan AI (P7-P9, 2026-11-05)
- Trainee only (`role:trainee`; coach/admin get 403). Writes need `subscription.active:trainee`. TODO: `activated` gate (owner requirement 2026-11-05), see `routes/api.php`.
- `GET|POST /api/v1/ai/conversations`, `GET|DELETE /api/v1/ai/conversations/{id}`, `POST /api/v1/ai/conversations/{id}/messages` (`content` max 2000, `intent?` chat|workout_plan|nutrition_plan, `context?` {goal, experience, days_per_week, equipment[], units}), `GET /api/v1/ai/suggestions`, `POST /api/v1/ai/messages/{id}/adopt-workout|adopt-nutrition` (201 first time, 200 afterwards). Another user's id and a missing id are the same 404 (also before validation on messages).
- Codes: 503 `ai_unavailable` (no provider), 502 `ai_provider_error`, 502 `ai_invalid_output` (422 when raised at adopt time), 429 `too_many_requests` (10/min, 100/day per user, global ceiling). Refusals are normal 201 messages with `kind: refusal`.
- `workout_programs` resources gain `origin` (`manual|ai`); nutrition plans may have `source: ai`; trainee `GET /trainee/nutrition-plans` accepts `source=ai`.
- Full contract and limits: `docs/architecture/SPARTAN_AI.md`.

## Error code `activation_required`

A trainee that has not been activated (owner decision H) receives, on every gated route, `403`:

```json
{"message": "Your account is not activated yet. Request an activation code to continue.", "code": "activation_required", "activation": {"status": "none"}}
```

`status` is `none` or `pending`. It is distinct from `subscription_expired` (activated, but no live subscription for a write). Open routes: `/health`, `/auth/*`, `GET /activation`, `POST /activation/requests`, `POST /activation-codes/redeem`. Coaches and super admins are exempt. `/auth/me`, login and register carry `data.activation = {status, pending_request}`.
