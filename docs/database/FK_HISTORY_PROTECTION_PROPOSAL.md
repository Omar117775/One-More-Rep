# FK History Protection — Proposal (M0-D)

**Status:** IMPLEMENTED (P2-A, 2026-11-04) in migrations `2026_11_11_100001_restrict_history_user_foreign_keys`
(11 history columns CASCADE -> RESTRICT) and `2026_11_11_100002_restrict_attribution_foreign_keys` (10 attribution
columns SET NULL -> RESTRICT). Written and verified on the isolated PostgreSQL test database; the dev database is
migrated by the main session after a verified backup. The tables below are the original proposal; where they
differ, this note wins:
- Also changed: `workout_programs.trainee_owner_id`, `personal_records.trainee_id`, `schedule_entries.trainee_id`,
  `user_achievements.user_id` (history added after the proposal).
- Attribution (decision M-B): `audit_logs.actor_user_id`, `exercise_requests.reviewed_by`,
  `workout_assignments.assigned_by` and `deleted_by` on `workout_sessions`, `cardio_sessions`, `body_measurements`,
  `nutrition_plans`, `nutrition_plan_days`, `nutrition_meals`, `nutrition_items` are now RESTRICT (the "who" is
  never lost). `exercises.created_by` stays SET NULL. No `audit_logs` append-only trigger was added (owner decision).
- A blocked delete reports SQLSTATE **23001** (`restrict_violation`), not 23503 (which is `NO ACTION`).
- Constraint names are looked up in `pg_constraint` at migration time and preserved; `down()` restores CASCADE or
  SET NULL exactly. Pre-flight queries: `docs/database/PRECHECKS_2026_11_11.md` (P0).
- Tests: `backend/tests/Integration/SchemaHardeningP2Test.php`, plus the three former cascade tests now asserting RESTRICT.

*Original proposal text follows.*
**Source:** FK inventory taken from `backend/database/migrations/*.php` on 2026-11-01.

## Problem

Deleting a `users` row (by query builder, raw SQL, or admin tooling that bypasses
the `User` model guard / `UserDeletionNotAllowedException`) cascades into
historical business records. That conflicts with the approved rule that
historical sessions, sets, measurements, cardio and relationship history are
never physically deleted as a routine workflow.

## Current inventory (verified from migrations)

| Table.column | References | On delete | Historical? | Proposed |
|---|---|---|---|---|
| `coach_trainee_relationships.coach_id` | users | CASCADE | yes | **RESTRICT** |
| `coach_trainee_relationships.trainee_id` | users | CASCADE | yes | **RESTRICT** |
| `workout_programs.coach_id` | users | CASCADE | yes (program refs) | **RESTRICT** |
| `workout_assignments.trainee_id` | users | CASCADE | yes | **RESTRICT** |
| `workout_sessions.trainee_id` | users | CASCADE | yes | **RESTRICT** |
| `cardio_sessions.trainee_id` | users | CASCADE | yes | **RESTRICT** |
| `body_measurements.trainee_id` | users | CASCADE | yes | **RESTRICT** |
| `workout_sets.workout_session_id` | workout_sessions | CASCADE | yes | keep* |
| `workout_program_days.workout_program_id` | workout_programs | CASCADE | structure | keep (programs already protected by `workout_assignments` RESTRICT) |
| `workout_day_exercises.workout_program_day_id` | workout_program_days | CASCADE | structure | keep |
| `user_roles.user_id`, `coach_profiles.user_id`, `trainee_profiles.user_id` | users | CASCADE | account data | keep (user delete is blocked by the RESTRICTs above whenever history exists) |
| `audit_logs.actor_user_id`, `exercises.created_by`, `workout_assignments.assigned_by` | users | SET NULL | audit/ref | keep |
| `workout_sessions.workout_assignment_id`, `workout_sets.exercise_id`, `workout_day_exercises.exercise_id`, `workout_assignments.workout_program_id` | — | RESTRICT | — | already protected |

\* `workout_sets` cascade only matters if a session is deleted. Trainee delete
endpoints for sessions/cardio/measurements still exist — **product decision
required**: archive/soft-delete vs. keep hard delete (see EXECUTION_STATE).

## Proposed migration (not written)

One additive-in-effect migration per table group that, inside a transaction,
drops each listed FK and re-adds it with `ON DELETE RESTRICT`
(`$table->dropForeign([...]); $table->foreign(...)->references('id')->on('users')->restrictOnDelete();`).

PostgreSQL notes:
- `ALTER TABLE … DROP CONSTRAINT / ADD CONSTRAINT` takes `SHARE ROW EXCLUSIVE`
  / `ACCESS EXCLUSIVE` locks briefly; tables are small, run in a quiet window.
- Re-adding validates existing rows; existing data already satisfies the FK, so
  no data change. Alternative: `ADD CONSTRAINT … NOT VALID` then
  `VALIDATE CONSTRAINT` to shorten locks.
- Laravel runs PostgreSQL migrations transactionally, so a failure rolls back.

Rollback: `down()` restores `cascadeOnDelete()` for the same columns.

Tests to add with it: PostgreSQL integration tests asserting a raw
`DELETE FROM users` for a trainee with sessions/cardio/measurements/relationships
fails with a FK violation (SQLSTATE 23503) and the app maps it to a safe error.

## Approval needed

1. Approve writing this migration (non-additive constraint change).
2. Separately approve running it against `one_more_rep` (after a verified backup).
