# P4 - Coach and Trainee Management API

> **SUPERSEDED (relationship management).** This document describes the original P4 flow in which trainees requested a coach and coaches approved, rejected, or ended relationships. That flow has been **replaced by admin-only assignment**:
>
> - Only `super_admin` assigns a trainee to a coach (`POST /api/v1/admin/relationships`), ends a relationship (`POST /api/v1/admin/relationships/{id}/end`), and closes legacy `pending` rows (`POST /api/v1/admin/relationships/{id}/reject`). `GET /api/v1/admin/relationships` lists them (filters `status`, `coach_id`, `trainee_id`).
> - The trainee routes `POST /trainee/relationships`, `.../cancel`, `.../end` and the coach routes `.../requests/{id}/approve`, `.../reject`, `/coach/relationships/{id}/end` were **removed**. The read-only GET routes for both roles remain.
> - A trainee has **at most one active coach**; secondary coaches are not supported and new assignments are always `primary`. Any active relationship counts as "has a coach".
> - Assigning a trainee who has legacy `pending` rows cancels those rows in the same transaction.
> - Ending a relationship ends that coach's active workout assignments for the trainee and preserves all history; nothing is deleted.
> - The in-app request workflow (a coach asking the admin for an assignment) is **planned, not built**.
>
> Sections 1, 3, 4, and 5 below still apply (with the changes above). Section 2 and the trainee/coach endpoint tables are kept as **history** and no longer describe current behaviour. See `AUTHORIZATION.md` for the current matrix and `docs/PROJECT_STATUS.md` for status.

All routes are versioned under `/api/v1` and return JSON. Authentication uses Sanctum bearer tokens. Role/tenant rules are enforced server-side; see `AUTHORIZATION.md`.

## 1. Coach Directory

| Method | Path | Access | Notes |
|--------|------|--------|-------|
| GET | `/coaches` | Any authenticated active user | Active + verified coaches only; paginated; excludes email |
| GET | `/coaches/{coach}` | Any authenticated active user | 404 if not an active verified coach |

Response item:

```json
{
  "id": 12,
  "name": "Coach Name",
  "display_name": "Coach Rex",
  "bio": "Strength coach",
  "is_active": true
}
```

## 2. Relationship Lifecycle (historical - superseded, see note at top)

Statuses: `pending`, `active`, `rejected`, `cancelled`, `ended`.

Coach-facing trainee list/detail (`/coach/trainees`, `/coach/trainees/{trainee}`) returns only `id`, `name`, and `is_active`. Email, roles, login metadata, and trainee health profiles are intentionally excluded.

| From | To | Actor | Endpoint |
|------|----|-------|----------|
| - | `pending` | Trainee | `POST /trainee/relationships` |
| `pending` | `active` | Addressed coach | `POST /coach/requests/{id}/approve` |
| `pending` | `rejected` | Addressed coach | `POST /coach/requests/{id}/reject` |
| `pending` | `cancelled` | Requesting trainee | `POST /trainee/relationships/{id}/cancel` |
| `active` | `ended` | Coach or trainee participant | `POST /coach/relationships/{id}/end` or `POST /trainee/relationships/{id}/end` |

Rules enforced inside database transactions with row locks:

- Requests are trainee-initiated only; `trainee_id` always comes from the token.
- A coach cannot approve/reject another coach's request; the request is scoped to `coach_id`, so cross-coach access is **404**.
- A trainee cannot cancel/end another trainee's row; scoped to `trainee_id` (**404**).
- Only `pending` rows can be approved/rejected/cancelled; only `active` rows can be ended. Repeated or stale transitions return **422**.
- One `active` row per coach-trainee pair; one `active` primary coach per trainee; one `pending` row per pair; one `pending` primary request per trainee. Conflicts return **422** and are also blocked by partial unique indexes.
- Secondary coaches are allowed alongside an active primary coach.
- Ending a relationship allows a new primary request/approval.
- Self-assignment, non-coach targets, inactive coaches/trainees, and unverified coaches are rejected (**422**).
- Every transition writes an audit log entry without sensitive values.
- Lifecycle writes lock the trainee row before the relationship row so approvals, endings, and new requests for the same trainee serialize consistently. Partial unique indexes remain the final integrity guard; resulting unique violations return **422**.

Representation:

```json
{
  "id": 7,
  "coach_id": 12,
  "trainee_id": 34,
  "relationship_type": "primary",
  "status": "active",
  "started_at": "2026-10-29T10:00:00Z",
  "responded_at": "2026-10-29T10:00:00Z",
  "ended_at": null,
  "coach": { "id": 12, "name": "Coach Name", "display_name": "Coach Rex", "is_active": true },
  "trainee": { "id": 34, "name": "Trainee Name", "is_active": true }
}
```

### Trainee endpoints (historical; only the GET routes still exist)

| Method | Path | Notes |
|--------|------|-------|
| POST | `/trainee/relationships` | Body: `coach_id` (required), `relationship_type` (`primary` default, or `secondary`) |
| GET | `/trainee/relationships` | Filters: `status`, `relationship_type`, `per_page` |
| GET | `/trainee/relationships/{id}` | Own rows only |
| POST | `/trainee/relationships/{id}/cancel` | Pending only |
| POST | `/trainee/relationships/{id}/end` | Active only |

### Coach endpoints (historical; only the GET routes still exist)

| Method | Path | Notes |
|--------|------|-------|
| GET | `/coach/requests` | Defaults to `pending`; filter `status`, `per_page` |
| GET | `/coach/requests/{id}` | Addressed to authenticated coach |
| POST | `/coach/requests/{id}/approve` | Pending only |
| POST | `/coach/requests/{id}/reject` | Pending only |
| GET | `/coach/relationships` | Scoped to authenticated coach; filter `status`, `per_page` |
| POST | `/coach/relationships/{id}/end` | Active only |

## 3. Trainee Progress Records

P4 implements the dated `BODY_MEASUREMENTS` model documented in the ERD.

Fields:

| Field | Type | Validation |
|-------|------|------------|
| `measured_on` | date | required; not in the future |
| `weight_kg` | decimal | nullable; 20-500 |
| `body_fat_percentage` | decimal | nullable; 0-100 |
| `waist_cm` | decimal | nullable; 20-300 |
| `chest_cm` | decimal | nullable; 20-300 |
| `arm_cm` | decimal | nullable; 5-150 |

At least one measurement value is required. Records are append-only by convention: later entries do not overwrite earlier history, and multiple entries for the same date are allowed. Owners may correct `measured_on` or individual values through PATCH; every update is audited with field names only.

### Trainee (owner) endpoints

| Method | Path | Notes |
|--------|------|-------|
| GET | `/trainee/progress` | Paginated; newest `measured_on` first |
| POST | `/trainee/progress` | 201; `trainee_id` prohibited |
| GET | `/trainee/progress/{measurement}` | Own only (404 otherwise) |
| PATCH | `/trainee/progress/{measurement}` | Own only; cannot clear all values |
| DELETE | `/trainee/progress/{measurement}` | Own only; 204 |

### Coach (read-only) endpoints

| Method | Path | Notes |
|--------|------|-------|
| GET | `/coach/trainees/{trainee}/progress` | Requires active assignment; paginated |
| GET | `/coach/trainees/{trainee}/progress/{measurement}` | Measurement must belong to the path trainee |

Coaches cannot create, update, or delete progress records (no routes exist; 405). Super admin has no P4 progress route; P9 admin tooling must add explicit, audited access.

## 4. Error semantics

| Status | Meaning |
|--------|---------|
| 401 | Missing/invalid token |
| 403 | Wrong role, inactive/unverified account, or no active assignment |
| 404 | Resource not owned/addressed to the caller, or not found |
| 405 | Method not allowed for that role's progress route |
| 422 | Validation failure, duplicate/conflicting request, or invalid/repeated transition |

## 5. Audit

- `coach_relationship.requested`, `.approved`, `.rejected`, `.cancelled`, `.ended`
- `body_measurement.created`, `.updated`, `.deleted`

Audit metadata contains IDs and changed field names only; measurement values are never stored in audit metadata.

## 6. Out of scope for P4

- Coach-initiated invitations and super-admin direct assignment (P9).
- Workout programs, sessions, performance charts, and cardio (P5).
- Coach dashboard UI (P8) and trainee app screens (P7).

## 7. Current relationship model (implemented)

| Method | Path | Actor | Notes |
|--------|------|-------|-------|
| GET | `/admin/relationships` | super_admin | Paginated; filters `status`, `coach_id`, `trainee_id`, `per_page` |
| POST | `/admin/relationships` | super_admin | Body `coach_id`, `trainee_id`; creates an active `primary` row with `started_at = now`; coach must be active, verified, and a coach; trainee must be active and a trainee; not the same user; trainee must have no active relationship of any type (422 otherwise) |
| POST | `/admin/relationships/{id}/end` | super_admin | Active only; ends the coach's active workout assignments for the trainee; audited |
| POST | `/admin/relationships/{id}/reject` | super_admin | Legacy `pending` rows only |
| GET | `/trainee/relationships`, `/trainee/relationships/{id}` | trainee | Own rows only (read-only) |
| GET | `/coach/requests`, `/coach/requests/{id}`, `/coach/relationships` | coach | Own rows only (read-only) |

- Lock order is trainee row, then relationship row, in transactions with retries; unique violations map to 422.
- Audit actions: `coach_relationship.assigned`, `.rejected`, `.cancelled` (legacy pending superseded by an assignment), `.ended`, `.duplicate_resolved`.
- Integrity: partial unique index on `trainee_id WHERE status = 'active'` (migration `2026_11_01_000001_add_one_active_relationship_per_trainee_index`). **Status: migration written and tested on SQLite; it has not been run against the real PostgreSQL database.**

### Legacy duplicate cleanup (must run before the migration)
Older data may contain several active rows for one trainee. Run:

```
php artisan relationships:resolve-active-duplicates            # dry run (default), prints a table, changes nothing
php artisan relationships:resolve-active-duplicates --apply    # asks for confirmation; --force skips the prompt
```

- Selection per trainee with more than one active row: prefer `primary`; among candidates keep the oldest `started_at` (nulls last), then `created_at`, then the lowest id. With no primary row, keep the oldest active row by the same ordering.
- Apply runs one transaction per trainee, locks the trainee then the active rows, and recomputes under lock. Each non-retained row becomes `ended` (`ended_at` set, `started_at` unchanged); that coach's active workout assignments for the trainee are ended; one audit row `coach_relationship.duplicate_resolved` is written per ended row (actor null, source `console`).
- Nothing is deleted and no other table is modified. A rerun finds nothing and writes nothing. `--apply` with `--no-interaction` and no `--force` refuses.
- The migration refuses to run while duplicates exist and tells the operator to run the command first.
