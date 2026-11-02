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
- Apply rate limits to auth, password, and verification endpoints (public registration no longer exists, so there is no `register` limiter)

## Security
- No secrets in responses/logs
- Server-side enforcement of all business rules
- Nested resources are omitted when the caller cannot view them; do not leak private program/exercise data through shared trainee history
- Cross-tenant scoped path resources return **404** where they exist, not **403**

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
- `POST /api/v1/auth/register` (public registration disabled)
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
| 403 | `account_type_ambiguous` | Multi-role account that cannot be resolved to one subscription type (fails closed). |
| 403 | `coach_managed_trainee` | I-8: `POST /api/v1/trainee/programs` by a trainee who has an active coach. Their coach assigns the training; who may create own programs is unchanged. |

Responses without a `code` (for example the generic 403 `This action is unauthorized` or 422 validation errors) must not be parsed for behaviour.
