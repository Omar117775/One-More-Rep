# Proposal: `client_entry_id` for cardio and body measurements

Status: Written 2026-12-08, not yet run on any database. The migrations, backend code and tests exist; no migration has been executed against any database (only the in-memory SQLite test suite).
Reviewed read-only by `database-specialist` on 2026-12-08, verdict `ESCALATE: none`. The change is additive and owner-scoped, and it copies the pattern already used by `workout_sessions` and `water_entries`.

## Why
The offline outbox may only queue writes the server can dedupe. Water, food log, meal status and workout sessions already carry a client UUID. Cardio and body measurements do not, so they stay online-only. Without dedupe, a retried POST could create a duplicate row.

## Schema (2 additive migrations, dated 2026_12_09_*)
- `2026_12_09_100001_add_client_entry_id_to_cardio_sessions_table.php`
- `2026_12_09_100002_add_client_entry_id_to_body_measurements_table.php`

Each migration:
- `up()`: adds `client_entry_id uuid NULL`. On pgsql it also runs:
  ```sql
  CREATE UNIQUE INDEX <table>_trainee_client_id_unique
    ON <table> (trainee_id, client_entry_id)
    WHERE client_entry_id IS NOT NULL AND deleted_at IS NULL;
  ```
  On other drivers it adds a plain `unique(['trainee_id','client_entry_id'])`.
- `down()`: refuses if any key is already recorded. Otherwise it drops only its own index and then the column.

Postgres and Neon cost:
- `ADD COLUMN` (nullable, no default) is metadata-only; there is no table rewrite.
- The partial index starts empty (every existing row is NULL), so the build is near-instant.
- No backfill is needed.

## Backend after approval
- Models: add `client_entry_id` to `$fillable` (`CardioSession`, `BodyMeasurement`).
- Store requests: `'client_entry_id' => ['nullable','uuid']`. Prohibited on update.
- `CardioSessionController::store` and `ProgressController::store`:
  - Lowercase the key.
  - Look up the existing row by `(trainee_id, key)` **before** the feature gate and `assertLinkable`. If it exists, return it with **200**.
  - Otherwise create and return **201**.
  - Catch the unique-index violation for concurrent first attempts, then re-query and return 200.
- Recommended: a replay with the same key but a different payload returns **422** (like `WaterService::assertSameRequest`).
- Resources: return `client_entry_id` to the owner only, never to coaches.

## Tests
- Replay: 201 then 200 with the same id and a count of 1.
- Requests without a key still create rows (backward compatible).
- A different trainee using the same UUID gets a separate row.
- Uppercase and lowercase forms of the same UUID are one key.
- Reuse after a soft delete gives 201.
- An invalid UUID gives 422.
- A payload mismatch gives 422.
- The race case.
- Cardio planned-link replay does not trip `cardio_sessions_planned_unique`.
- A coach cannot POST and does not see the key.
- The pgsql index exists, and `down()` refuses once a key is recorded.

## Mobile after the backend
- Allow `POST /trainee/cardio` and `POST /trainee/progress` (the real paths) in `OutboxPolicy`, with a `client_entry_id`.
- Add a coalesce key.
- Add the queue path in the cardio and measurements screens.
- Add offline tests.

## Risks
- Order: if the lookup runs after the feature gate or `assertLinkable`, a valid replay would get 403/422 instead of 200.
- Old app builds without a key can still double-post, which is unchanged.
- After release, `down()` is effectively one-way, and rollback is not run anyway, per the project rules.
