# One More Rep - Authorization Policy

All authorization is enforced server-side (middleware, gates, policies, scoped queries). Client-supplied roles/IDs are never trusted. Public registration exists for **trainees only** (owner decision G); `coach` and `super_admin` accounts are created by a `super_admin` (or the CLI). A new trainee is blocked by the activation gate until a Super Admin issues a code or activates the account (owner decision H). Super admins are created through the CLI only.

## Endpoint / Role Matrix

| Endpoint | super_admin | coach | trainee | Notes |
|----------|-------------|-------|---------|-------|
| `GET /api/v1/health` | public | public | public | No auth |
| `POST /api/v1/auth/register` | allowed | n/a | n/a | Public trainee registration; `role`, `roles`, `is_active`, `activated_at`, `email_verified_at`, `coach_id`, `user_id` are prohibited |
| `POST /api/v1/auth/login` | public | public | public | Rate limited; inactive users rejected |
| `POST /api/v1/auth/forgot-password` | public | public | public | Generic response (no enumeration) |
| `POST /api/v1/auth/reset-password` | public | public | public | Revokes all tokens on success; verifies the email if not yet verified |
| `GET/POST /forgot-password`, `GET /reset-password/{token}`, `POST /reset-password` (web) | guests only | guests only | guests only | Standalone Laravel pages for first-password setup and forgotten-password reset; `throttle:password`; generic responses |
| `GET /api/v1/auth/email/verify/{id}/{hash}` | self | self | self | Public (opened from a mail client): signed URL (validated in the controller) + constant-time hash; HTML page for browsers, JSON for API clients |
| `GET /api/v1/auth/me` | self | self | self | `auth:sanctum`, `active` |
| `POST /api/v1/auth/logout` | self | self | self | Revokes current token |
| `POST /api/v1/auth/logout-all` | self | self | self | Revokes all tokens |
| `POST /api/v1/auth/email/verification-notification` | self | self | self | Issues a new six-digit code; 429 `code_resend_cooldown` with `retry_after` (60 s cooldown, 5/hour from `auth_codes` rows) |
| `POST /api/v1/auth/email/verify-code` | self | self | self | `auth:sanctum`, `active`, `throttle:code-verify`; own code only; max 5 attempts per code, 15 min expiry |
| `GET /api/v1/profile` | self | self | self | Own profile only |
| `PATCH /api/v1/profile` | self | self | self | Own profile only; privilege fields prohibited |
| `GET /api/v1/coach/trainees` | denied | assigned only | denied | Coach routes are coach-only; paginated |
| `GET /api/v1/coach/trainees/{trainee}` | denied | assigned active trainees only | denied | Gate `access-trainee` (roster and identity only: any active relationship; response includes the services this coach holds) |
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
| `GET /api/v1/coach/trainees/{trainee}/progress` | denied | assigned active only | denied | Read-only; middleware `coach.service:any` + gate `coach-any-service-access` (either service, D-3) |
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
| `GET /api/v1/coach/trainees/{trainee}/personal-records` | denied | assigned active only | denied | `coach.service:workout` / gate `coach-workout-access`; only records sourced from this coach's programs; derived data, read-only |
| `GET /api/v1/coach/trainees/{trainee}/analytics` | denied | assigned active only | denied | Date-ranged; same range validation as trainee |
| `GET/POST/PATCH/DELETE /api/v1/trainee/programs...` | denied | denied | own trainee-owned programs only | **M3b (#2).** `POST` is capped at **10 active** own programs per trainee (**422** beyond; deactivate to free a slot) and no longer depends on coaches (I-8 withdrawn 2026-11-02: allowed with 0, 1 or 2 coaches; `coach_managed_trainee` was removed). Another trainee's or a coach's program returns **404**. `DELETE` only deactivates (`is_active = false`); creating a program also creates a self assignment (`assigned_by` = trainee). Payload, exercise availability and M3a metric-target validation are identical to the coach endpoint; `coach_id`, `trainee_owner_id`, `owner_type` are prohibited |
| `GET /api/v1/trainee/schedule?from&to` | denied | denied | own only | Range ≤ 92 days; `from`/`to` required |
| `POST /api/v1/trainee/schedule/generate`, `POST /api/v1/trainee/schedule/{entry}/cancel` | denied | denied | own trainee-owned programs only | Coach-assigned assignments/entries return **404** (the coach manages those); no past dates, `to` at most today + 92 days (trainee timezone), span ≤ 92 days; `throttle:schedule-generate` (30/hour/user, shared by the coach route); idempotent; canceled entries are never resurrected |
| `GET /api/v1/coach/trainees/{trainee}/schedule` | denied | assigned active only | denied | `coach.service:workout` / gate `coach-workout-access`; only entries on this coach's own coach-owned assignments (never trainee-owned programs) |
| `POST /api/v1/coach/trainees/{trainee}/schedule/generate`, `.../schedule/{entry}/cancel` | denied | assigned active only, own coach-owned assignment | denied | Assignment/entry on a trainee-owned program or another coach's program returns **404**; no active relationship returns **403**; same window bounds and `throttle:schedule-generate`. Generation only reads entries of the same assignment, so the result (including `skipped`) never reveals other schedule entries of the trainee |
| `GET /api/v1/trainee/assignments...` | denied | denied | own only | Other assignment returns 404 |
| `GET/POST/PATCH/DELETE /api/v1/trainee/sessions...` | denied | denied | own only | Requires active relationship + active assignment; set fields validated per exercise metric type; DELETE is a soft delete (`deleted_by` + audit, IDs only), soft-deleted rows return 404 and are excluded from coach views, dashboards, analytics and PRs; no restore route in R1 |
| `GET/POST/PATCH/DELETE /api/v1/trainee/cardio...` | denied | denied | own only | Future dates rejected; DELETE is a soft delete. `POST` may carry `workout_day_cardio_item_id` + `schedule_entry_id` (both or neither); the server requires the entry to be the trainee's own, not canceled/rest-day, on an active own assignment, and the item to belong to the entry's day; a second live session for the same (entry, item) returns **422**. The link ids are not returned to coaches |
| `GET /api/v1/trainee/personal-records` | denied | denied | own only | `PersonalRecordPolicy`; records are system-derived, no write routes |
| `GET /api/v1/trainee/analytics` | denied | denied | own only | Defaults to last 30 days |

Only `super_admin` manages the global (public, approved) library. Coaches select approved exercises and may **request** missing ones via `exercise_requests`; the super admin approves (which creates the public exercise, `created_by` = admin) or rejects with a reason. Coaches cannot publish exercises or create private ones. Legacy private exercises remain readable so existing programs keep working. Request submit/approve/reject are audited (`exercise_request.submitted|approved|rejected`) with IDs and status only, never free text.

Super admin is deliberately excluded from P5 coach/trainee training routes by `role:` middleware. Future support/administration tooling for training data belongs to P9 and must be explicitly authorized and audited.

## Tenant Isolation Rules
- Coach listing uses `whereHas` on active `coach_trainee_relationships` scoped to the authenticated coach.
- The coach roster/identity (`GET /coach/trainees`, `GET /coach/trainees/{trainee}`) uses `Gate::authorize('access-trainee', $trainee)` (any active relationship) which requires: active target user, trainee role, and an active coaching relationship (super admin allowed by gate as defense-in-depth, but coach routes remain coach-only).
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
- A trainee may have **several active coaches** (one active link per coach+trainee pair, DB-enforced). New assignments are always `primary`; `relationship_type` no longer has meaning (D-6).
- Ending a coaching relationship transactionally ends that coach's active training assignments for the trainee and writes audit entries.

### Trainee-owned programs and schedule (M3b, PRODUCT_DECISIONS_R1 #1, #2, #4)

- `workout_programs.owner_type` is `coach` or `trainee` (DB CHECK: exactly one of `coach_id` / `trainee_owner_id`). **Every coach-facing query on programs or assignments is scoped with `WorkoutProgram::ownedByCoach()` (`owner_type = 'coach' AND coach_id = coach`)**: coach program API, coach assignment API, coach trainee workouts/PRs, coach web dashboard, coach analytics, assignment policy. A coach never sees, assigns or ends a trainee-owned program, even for a current trainee, and sessions/PRs/analytics sourced from it are hidden from the coach. Exercise visibility through assignments is restricted to coach-owned programs. The admin dashboard counts coach-owned programs only; no admin route exposes trainee-owned programs.
- Trainee-owned programs are private to the owner and are **not** shared with a future coach (sharing is out of R1).
- **Trainee gains a coach:** the trainee keeps read, update, deactivate and session-logging access to the programs they already own (history is never blocked; the self assignment is not ended by a relationship ending). Creating a **new** own program while having an active coach returns **403**. A trainee without an active coach (none, pending, or ended) may create programs.
- Day replacement: coach programs are frozen once assigned (unchanged). A trainee-owned program always has its self assignment, so its days can be replaced only until a session (including soft-deleted) or schedule entry references it.
- Session logging against a trainee-owned assignment needs no coaching relationship, only that the trainee owns the program; coach-owned assignments still require an active relationship.
- **Schedule:** `scheduled_date` is a calendar date in the trainee's profile timezone (`trainee_profiles.timezone`, IANA, default `app.default_user_timezone`). Entries are generated only by the owning actor (the coach for an active trainee's coach-owned assignment, the trainee for their own program). The hourly `schedule:mark-missed` command marks `scheduled` entries dated before today in the trainee's timezone as `missed`; `rest_day`, `canceled` and `completed` entries are never changed. Rest-day uniqueness and blocking are per trainee **and assignment**, so private and coach schedules never suppress each other. Ending an assignment cancels its still-scheduled and rest-day entries dated after its end date (today in the trainee timezone when it has none). A session can complete an entry only if its start date in the trainee timezone is within one day of the entry date. A session with `schedule_entry_id` and `completed_at` completes the entry in the same transaction; soft-deleting the session returns it to `scheduled` (or `missed` once the date has passed). Schedule changes are audited with IDs and counts only (`schedule.generated`, `schedule.entry_canceled`).

### Subscriptions (M4, PRODUCT_DECISIONS_R1 #6, #7, #8)

- Plan management (`/api/v1/admin/subscription-plans`, `/admin/subscription-plans`), subscription grant/cancel and a user's subscription history are **super_admin only** (`SubscriptionPlanPolicy`, `SubscriptionPolicy`, FormRequest `authorize()`); coaches and trainees get 403. Grants prohibit client-supplied `user_id`, `starts_at`, `ends_at`, `status`; the plan's account type must match the target user's role (422 otherwise) and the plan must be active.
- `GET /api/v1/subscription` and `GET /api/v1/subscription-plans` (coach and trainee only) return the caller's own subscriptions and the **active plans of the caller's own account type** only. Admin-internal fields (grant/cancel reasons, acting admins) are only in admin resources.
- Protected writes use the `subscription.active:trainee|coach` middleware (403 `subscription_expired`); see `docs/architecture/SUBSCRIPTIONS.md` for the full enforcement matrix. Coach expiry blocks management writes but keeps read-only views and never blocks trainee logging. Trainee expiry keeps login and own-history reads.
- Audited with IDs and enums only: `subscription_plan.*`, `subscription.granted|canceled|expired|activated`.

### Payments, discounts, receipts and activation codes (M5, PRODUCT_DECISIONS_R1 #9-#14)

- Coach/trainee self endpoints (`/api/v1/payments`, `/receipts`, `/activation-codes/redeem`, trainee `/discounts`) query only the caller's own rows (404 for others, `PaymentPolicy` / `ReceiptPolicy`). They are deliberately not behind `subscription.active` so expired users can renew. Super admins have no self endpoints (403) and use the admin routes.
- Payment review (list, approve, reject), evidence download for admins, discount create/revoke, receipt list/void and activation-code list/revoke/reissue are **super_admin only** (policies + FormRequest `authorize()` + `role:super_admin`). Evidence is downloadable only by the owner and super admins as an authorized stream from the private disk; there is no public URL.
- The client never supplies `user_id`, role, price, discount amount, final amount or status; the server derives them. Trainees may only use their own discounts; coaches cannot use discounts.
- Redemption is generic-422 for every failure (including coaches) and rate limited; admin responses expose code prefix and status only, never the hash or plaintext.
- Audited with IDs, enums and reasons only; see `docs/architecture/PAYMENTS.md`.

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
- In-app request for a coach assignment: today a coach tells the super admin the trainee's account identifier out of band.

## Multi-coach service entitlements (2026-11-02; docs/architecture/MULTI_COACH_ENTITLEMENTS.md)

- **Access = active relationship AND a live, non-revoked entitlement** (`relationship_services`, `workout` or `nutrition`) for the service. `App\Services\Coaching\CoachServiceAccess` is the single implementation (one EXISTS query; no cached state). Ending a relationship leaves entitlement rows inert.
- **Gates:** `coach-workout-access`, `coach-nutrition-access`, `coach-any-service-access` (D-3: measurements and basic profile need either service). Same pure-super-admin shortcut as `access-trainee`.
- **Middleware** `coach.service:workout|nutrition|any` sits on every coach route with `{trainee}` (data routes); controllers and policies re-check with the same gates. A related trainee without the service returns the **identical** 403 as an unrelated trainee (web: 404).
- **`access-trainee` / `User::isCoaching()` are roster and identity only.** An architecture test (`tests/Unit/CoachDataAccessArchitectureTest.php`) fails if any other file uses them.
- **Workout data is limited to the coach's own programs:** sessions, personal records, schedule, adherence, analytics, achievements (only badges whose source session or record belongs to the coach's own program) and cardio (only cardio linked to the coach's own program cardio items). Personal-program data is never visible to a coach. Policies: `WorkoutSessionPolicy`, `CardioSessionPolicy`, `PersonalRecordPolicy`, `WorkoutAssignmentPolicy` (workout service + program ownership); `BodyMeasurementPolicy`, `TraineeProfilePolicy` (either service).
- **Program assignment** (`WorkoutProgramService::assign`) requires the workout service; the generic failure ("trainee not available") is unchanged.
- **Admin only** grants, revokes and extends (`CoachTraineeRelationshipPolicy::manageServices`), always with audit rows (`relationship_service.granted|revoked|extended`); reasons are required for grants and revokes. `POST /api/v1/admin/relationships/{id}/services`, `POST /api/v1/admin/relationship-services/{id}/revoke`; web `/admin/relationships`.
- **Trainee reads:** `GET /api/v1/trainee/relationships` (live services and periods; no reasons/actors) and `GET /api/v1/trainee/coaches/{coach}/workspace` (that coach only; 404 without an active relationship).
- **Cardio/PR/session/achievement leaks that existed before multi-coach** (all coaches of a trainee saw all cardio, analytics cardio/body, all badges) are closed.

## P2-B hardening (2026-11-04)
- **No existence oracle on `GET /api/v1/coach/trainees/{trainee}`:** the id is resolved in the controller; a missing id and an unrelated, inactive or non-trainee id return the identical 404 (previously 403 for an existing but unrelated trainee). The web page already returned 404. Other coach routes keep `coach.service:*` and run before route-model binding (priority list: auth, then `coach.service`, then `SubstituteBindings`); a test pins this order. `coach.service:any` was not added because it would also hide the profile from a related coach whose services all lapsed.
- **Numeric route ids:** `Route::pattern` limits every id parameter to digits, so `/.../abc` is a 404 before any controller runs (no PostgreSQL cast error).
- **Web program page:** assignments shown are limited to trainees with an active relationship holding a live workout service (same constraint as the API assignment list).
- **Lock order for trainee-scoped writes:** trainee `users` row first, then assignment/session/program, then children (`ScheduleService::generate`, `WorkoutSessionService::create/update`, `WorkoutProgramService::assign/applyUpdate`). The unlocked parent read only supplies the trainee id.
- **Active own-program cap** is enforced on reactivation (`PATCH is_active=true`) under the trainee lock, not only on create.
- **Request-scoped memoisation** (`RequestMemo`, active only inside one HTTP request) of `SubscriptionService::hasAccess/currentAccess` and `CoachServiceAccess::allows/allowsAny`; writers flush it. It never outlives the request.
- **Failed logins** are audited (`auth.login_failed`); approving a payment with a reference conflict needs an explicit confirmation and reason (see PAYMENTS.md).

## Activation gate and new admin endpoints (2026-11-05)

- Middleware `activated` (after `verified`, `role`): unactivated trainees get `403 activation_required` on `/trainee/*`, `/ai/*`, `/profile`, `/coaches*`, `/exercises*`, `/exercise-categories`, `/subscription*`, `/payments*`, `/receipts*`, `/discounts`. Coaches and admins are exempt. `tests/Feature/ActivationGateTest` asserts that every trainee-reachable route is gated or on the explicit open list, and hits every gated route (AI included).
- Trainee: `GET /activation`, `POST /activation/requests` (no `activated`, no `verified`); `POST /activation-codes/redeem` needs a verified email.
- Super admin only (policies `ActivationCodePolicy::create`, `ActivationRequestPolicy`, `CoachPlanPricePolicy`): `POST /admin/activation-codes`, `GET /admin/activation-requests`, `POST /admin/activation-requests/{id}/cancel`, `GET /admin/users/{user}/activation`, `POST /admin/users/{user}/activate`, `GET|POST /admin/coach-plan-prices`, `POST /admin/coach-plan-prices/{id}/deactivate`. All audited; plaintext codes are returned once and never logged.
- Performance endpoints `/trainee/performance/*` are scoped by `workout_sets.trainee_id = caller`; another user's private exercise is a 404.
