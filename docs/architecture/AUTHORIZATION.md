# One More Rep - Authorization Policy

All authorization is enforced server-side (middleware, gates, policies, scoped queries). Client-supplied roles/IDs are never trusted. There is **no public registration**: only `super_admin` creates `coach` and `trainee` accounts. Super admins are created through the CLI only.

## Endpoint / Role Matrix

| Endpoint | super_admin | coach | trainee | Notes |
|----------|-------------|-------|---------|-------|
| `GET /api/v1/health` | public | public | public | No auth |
| `POST /api/v1/auth/register` | removed | removed | removed | Public registration disabled (returns 404) |
| `POST /api/v1/auth/login` | public | public | public | Rate limited; inactive users rejected |
| `POST /api/v1/auth/forgot-password` | public | public | public | Generic response (no enumeration) |
| `POST /api/v1/auth/reset-password` | public | public | public | Revokes all tokens on success; verifies the email if not yet verified |
| `GET/POST /forgot-password`, `GET /reset-password/{token}`, `POST /reset-password` (web) | guests only | guests only | guests only | Standalone Laravel pages for first-password setup and forgotten-password reset; `throttle:password`; generic responses |
| `GET /api/v1/auth/email/verify/{id}/{hash}` | self | self | self | Signed URL + `auth:sanctum` |
| `GET /api/v1/auth/me` | self | self | self | `auth:sanctum`, `active` |
| `POST /api/v1/auth/logout` | self | self | self | Revokes current token |
| `POST /api/v1/auth/logout-all` | self | self | self | Revokes all tokens |
| `POST /api/v1/auth/email/verification-notification` | self | self | self | Rate limited |
| `GET /api/v1/profile` | self | self | self | Own profile only |
| `PATCH /api/v1/profile` | self | self | self | Own profile only; privilege fields prohibited |
| `GET /api/v1/coach/trainees` | denied | assigned only | denied | Coach routes are coach-only; paginated |
| `GET /api/v1/coach/trainees/{trainee}` | denied | assigned active trainees only | denied | Gate `access-trainee` |
| `GET /api/v1/coaches` | allowed | allowed | allowed | Any authenticated active user; non-sensitive coach summary only |
| `GET /api/v1/coaches/{coach}` | allowed | allowed | allowed | Active + verified coach accounts only |
| `GET /api/v1/trainee/relationships` | denied | denied | own only | Paginated, filterable |
| `GET /api/v1/trainee/relationships/{relationship}` | denied | denied | own only | Other trainee's row returns 404 |
| `GET /api/v1/coach/relationships` | denied | own only | denied | Active rows only; scoped to authenticated coach |
| `POST /api/v1/coach/exercise-requests` | denied | allowed | denied | Requests a missing library exercise; `throttle:exercise-requests` (20/hour/user); status/requested_by/reviewer fields prohibited; 422 on an existing public name or own pending duplicate (case-insensitive) |
| `GET /api/v1/coach/exercise-requests` | denied | own only | denied | Paginated; filter `status` |
| `GET /api/v1/coach/exercise-requests/{id}` | denied | own only | denied | Other coach's request returns 404 |
| `GET /api/v1/admin/exercise-requests` | allowed | denied | denied | Paginated; filter `status` (default `pending`); includes requester name/email |
| `GET /api/v1/admin/exercise-requests/{id}` | allowed | denied | denied | `ExerciseRequestPolicy@view` |
| `POST /api/v1/admin/exercise-requests/{id}/approve` | allowed | denied | denied | Row-locked; pending only (else 409); creates the public exercise; optional `name`, `muscle_group`, `equipment`, `instructions` edits; audited |
| `POST /api/v1/admin/exercise-requests/{id}/reject` | allowed | denied | denied | Row-locked; pending only (else 409); `reason` required (max 1000); audited |
| `GET /admin/exercise-requests`, `POST /admin/exercise-requests/{id}/approve` and `/reject` (web) | allowed | denied | denied | Admin queue; same service; CSRF protected |
| `POST /coach/exercise-requests` (web) | denied | allowed | denied | Form on the coach exercises page; same service and throttle |
| `GET /api/v1/trainee/progress` | denied | denied | own only | Dated body-measurement records |
| `POST /api/v1/trainee/progress` | denied | denied | self only | `trainee_id` prohibited |
| `GET/PATCH/DELETE /api/v1/trainee/progress/{measurement}` | denied | denied | own only | Other trainee's record returns 404; DELETE is a soft delete |
| `GET /api/v1/coach/trainees/{trainee}/progress` | denied | assigned active only | denied | Read-only; Gate `access-trainee` |
| `GET /api/v1/coach/trainees/{trainee}/progress/{measurement}` | denied | assigned active only | denied | Measurement must belong to the path trainee |
| `GET /api/v1/admin/users` | allowed | denied | denied | `role:super_admin` + `UserPolicy@viewAny` |
| `POST /api/v1/admin/users` | allowed | denied | denied | Creates a coach or trainee only (`super_admin` role rejected); `UserPolicy@create` via Gate; password/is_active/email_verified_at/roles prohibited; sends set-password email |
| `GET /api/v1/admin/relationships` | allowed | denied | denied | Paginated; filters `status`, `coach_id`, `trainee_id`; `CoachTraineeRelationshipPolicy@viewAny` |
| `POST /api/v1/admin/relationships` | allowed | denied | denied | Assigns a trainee to a coach (active, primary); status/type/timestamps prohibited; trainee with an existing active coach returns 422 |
| `POST /api/v1/admin/relationships/{relationship}/end` | allowed | denied | denied | Ends an active relationship and that coach's active workout assignments for the trainee |
| `POST /api/v1/admin/relationships/{relationship}/reject` | allowed | denied | denied | Closes a legacy `pending` row only |
| `GET /admin/users/create`, `POST /admin/users` (web) | allowed | denied | denied | Admin web form calling the same provisioning service; CSRF protected |
| `GET /api/v1/admin/audit-logs` | allowed | denied | denied | `role:super_admin` + `AuditLogPolicy@viewAny` |
| `GET /admin/users/{id}` (web) | allowed | denied | denied | `UserPolicy@view`; read-only detail (roles, profile, relationships, last 15 audit events); no credentials, no role change or delete |
| `GET /admin/relationships`, `POST /admin/relationships`, `POST /admin/relationships/{id}/end` (web) | allowed | denied | denied | Same `RelationshipService` as the API (Gate-authorized, audited); filters `status` (default `active`), `search` (escaped LIKE on names); trainee picker lists only active trainees without an active coach; CSRF protected |
| `GET /admin/exercises`, `GET /admin/exercises/create`, `POST /admin/exercises`, `GET /admin/exercises/{id}/edit`, `PUT /admin/exercises/{id}` (web) | allowed | denied | denied | `ExercisePolicy` manage/create/update; retire by unpublishing — no delete route |
| `GET /admin/audit` (web) | allowed | denied | denied | Read-only, 25/page; filters `action`, `actor_id`, `entity_type`, `from`/`to` (range ≤ 366 days); metadata escaped |

### P5 training endpoints

| Endpoint | super_admin | coach | trainee | Notes |
|----------|-------------|-------|---------|-------|
| `GET /api/v1/exercises` | denied | own + public | public + assigned private | Role middleware; active-assignment visibility |
| `GET /api/v1/exercises/{exercise}` | denied | own + public | public + assigned private | Cross-coach private exercise returns 403 |
| `POST/PATCH/DELETE /api/v1/coach/exercises...` | denied | owner only, private exercises only | denied | `is_public` prohibited on create/update; always created private; public exercises cannot be edited or deleted by a coach (403); delete rejected when referenced by history |
| `GET /api/v1/coach/programs` | denied | own only | denied | Paginated, owner-scoped |
| `POST/PATCH/DELETE /api/v1/coach/programs...` | denied | owner only | denied | Schedule replacement blocked after assignment history |
| `POST /api/v1/coach/programs/{program}/assignments` | denied | own program + active relationship | denied | Duplicate active assignment rejected |
| `GET /api/v1/coach/assignments` | denied | own programs + active relationships | denied | Former assignments hidden |
| `POST /api/v1/coach/assignments/{assignment}/end` | denied | own program + active relationship | denied | Cross-coach/former assignment returns 404 |
| `GET /api/v1/coach/trainees/{trainee}/workouts...` | denied | assigned active only | denied | Nested private program/exercise data gated |
| `GET /api/v1/coach/trainees/{trainee}/cardio...` | denied | assigned active only | denied | Record must belong to path trainee |
| `GET /api/v1/coach/trainees/{trainee}/personal-records` | denied | assigned active only | denied | `access-trainee` gate; only records sourced from this coach's programs; derived data, read-only |
| `GET /api/v1/coach/trainees/{trainee}/analytics` | denied | assigned active only | denied | Date-ranged; same range validation as trainee |
| `GET /api/v1/trainee/assignments...` | denied | denied | own only | Other assignment returns 404 |
| `GET/POST/PATCH/DELETE /api/v1/trainee/sessions...` | denied | denied | own only | Requires active relationship + active assignment; set fields validated per exercise metric type; DELETE is a soft delete (`deleted_by` + audit, IDs only), soft-deleted rows return 404 and are excluded from coach views, dashboards, analytics and PRs; no restore route in R1 |
| `GET/POST/PATCH/DELETE /api/v1/trainee/cardio...` | denied | denied | own only | Future dates rejected; DELETE is a soft delete |
| `GET /api/v1/trainee/personal-records` | denied | denied | own only | `PersonalRecordPolicy`; records are system-derived, no write routes |
| `GET /api/v1/trainee/analytics` | denied | denied | own only | Defaults to last 30 days |

Only `super_admin` manages the global (public, approved) library. Coaches select approved exercises and may **request** missing ones via `exercise_requests`; the super admin approves (which creates the public exercise, `created_by` = admin) or rejects with a reason. Coaches cannot publish exercises or create private ones. Legacy private exercises remain readable so existing programs keep working. Request submit/approve/reject are audited (`exercise_request.submitted|approved|rejected`) with IDs and status only, never free text.

Super admin is deliberately excluded from P5 coach/trainee training routes by `role:` middleware. Future support/administration tooling for training data belongs to P9 and must be explicitly authorized and audited.

## Tenant Isolation Rules
- Coach listing uses `whereHas` on active `coach_trainee_relationships` scoped to the authenticated coach.
- Coach detail uses `Gate::authorize('access-trainee', $trainee)` which requires: active target user, trainee role, and an active coaching relationship (super admin allowed by gate as defense-in-depth, but coach routes remain coach-only).
- Non-trainee targets and inactive trainees are denied.
- Profile endpoints are self-scoped; no ID parameters exist, eliminating IDOR via path traversal.
- Relationship and progress resources are fetched through scoped queries (`trainee_id` or `coach_id`), so another user's row returns **404**, not 403, to avoid existence disclosure.
- Coach progress reads require an **active** relationship; ended relationships immediately lose access.
- Coach-facing trainee list/detail uses `TraineeSummaryResource` (`id`, `name`, `is_active` only), avoiding email, roles, login metadata, and health-profile leakage.
- Super admin has no P4 trainee/coach route access (role middleware) and no body-measurement access by policy. Admin assignment/progress tooling belongs to P9 and must be audited when added.
- Coach program/assignment access is scoped to the authenticated coach's own programs and an **active** coaching relationship. Former assignments are hidden (**404**), not just read-only.
- Trainee private-exercise visibility requires both an active assignment and an active relationship with that program's coach. An ended relationship revokes private program/exercise access even if a stale assignment row still says `active`.
- Coach reads of a shared trainee's workout sessions gate every nested program, assignment, and private exercise. A second coach cannot see another coach's private programming through the trainee's history.
- Workout-session creation requires an active relationship, an active assignment, a session date within the assignment window, and sets limited to that program's exercises.
- Coach-trainee relationships are created, ended, and (legacy `pending` rows) rejected **only by super_admin**. Coaches cannot approve, reject, or end relationships; trainees cannot request, cancel, or end them. Authorization is enforced in `CoachTraineeRelationshipPolicy` through Gate inside `RelationshipService`, not only by route middleware.
- A trainee has **at most one active coach**; secondary coaches are not supported. Any active relationship (primary or secondary) counts as "has a coach". New assignments are always `primary`.
- Ending a coaching relationship transactionally ends that coach's active training assignments for the trainee and writes audit entries.

## Assignment Safety
- `role`, `roles`, `is_active`, `is_super_admin`, `email_verified_at`, `user_id`, `password`, `email` are prohibited on self-service profile updates and on registration where applicable.
- Email changes are intentionally out of scope for P3 (would require re-verification).
- Admin relationship assignment prohibits `status`, `relationship_type`, `started_at`, `responded_at`, `ended_at`, `role`, and `roles`; only `coach_id` and `trainee_id` are accepted.
- Admin account creation prohibits `password`, `password_confirmation`, `is_active`, `email_verified_at`, `roles`, and `user_id`; the role is limited to `coach` or `trainee`. The new account gets an unusable random password, is active, and is unverified until the owner completes the set-password link.
- Progress records prohibit `trainee_id`, `user_id`, and `id`; the owner always comes from the authenticated token.
- Program exercises prohibit client-supplied exercise visibility/ownership. Trainee session and cardio requests prohibit `trainee_id`/`user_id`; ownership always comes from the token.
- Assignment and relationship writes prohibit client-supplied coach/trainee identity, actor identity, and status transitions outside the service layer.
- State transitions are validated inside transactions with row locks; repeated or conflicting transitions return **422** and create no audit record.
- Relationship lifecycle transitions are audited (`coach_relationship.assigned/rejected/cancelled/ended/duplicate_resolved`; `requested` and `approved` remain only as historical action names). Account creation (`user.created`, metadata: target user id and role, no email) and password resets (`auth.password_reset`) are audited; progress mutations are audited with field names only, never measurement values.
- Training mutations are audited with entity identifiers and structural field names; credentials, payment data, and sensitive health values are never written to audit metadata.

## Training Lifecycle and Revocation

- A relationship ending ends all active assignments owned by that coach for the trainee in the same transaction.
- Trainees retain read access to their own historical sessions but lose access to nested private program/exercise data after an assignment or relationship ends.
- Coaches lose trainee workout/cardio/analytics access immediately when the relationship ends.
- Programs with assignment history cannot have their schedule replaced or be deleted; create a new program version to preserve historical meaning.
- Sort-order uniqueness is per program day. Repeated order values across different days are valid.

## Account Provisioning and Password Setup
- Implemented: `POST /api/v1/admin/users` and the admin web form create coach/trainee accounts through `AccountProvisioningService` (transactional; one role; matching profile; audit row).
- After the commit a set-password link is emailed through the password broker. A mail failure does not roll back the account; the API reports `meta.reset_link_sent`.
- The link opens the standalone web page `/reset-password/{token}`. A successful reset (API or web, one shared `PasswordResetService`) hashes the password, rotates the remember token, verifies the email if needed, revokes all Sanctum tokens, writes an audit row, and fires `PasswordReset`.
- Trainees are told to sign in through the mobile app after setting a password.

## Planned (not implemented)
- Subscriptions: coach and trainee subscriptions are independent and enforced in the backend. An expired coach subscription blocks program/trainee management, but trainees keep executing existing programs while their own subscription is active. An expired trainee subscription still allows login and viewing own data, but blocks protected features.
- Activation codes: admin-generated, unique, single-use, tracked; used by a trainee to activate a subscription.
- Special discounts: granted individually by super_admin only, shown as a separate negative receipt line; no public or reusable discount codes; separate from activation codes.
- In-app request for a coach assignment: today a coach tells the super admin the trainee's account identifier out of band.
