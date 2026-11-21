# Independent workouts and manual exercises (P5)

A trainee can build personal plans without a coach and without the catalog: a "+" creates a manual exercise (name, sets, reps per set, rest, notes) directly inside the plan.

## Data model
- Custom exercise = `exercises` row: `created_by` = trainee, `is_public = false`, `muscle_group = 'full_body'`, `metric_type` default `weight_reps`, notes in `instructions`, `archived_at` NULL (active) or set (retired).
- Plan = `workout_programs` (`owner_type = trainee`, `trainee_owner_id`) with a self `workout_assignments` row (created with the program); days in `workout_program_days`, rows in `workout_day_exercises` (`target_sets`, `target_reps_min/max`, `rest_seconds`, `notes`, `sort_order`).
- History: `workout_sets.exercise_id` and `workout_day_exercises.exercise_id` are RESTRICT FKs. Removing an exercise from a plan deletes only the plan row; logged sets and personal records keep the exercise.

## Ownership and visibility
- Only the owning trainee sees a custom exercise: catalog search (`include_custom=1`), program building, session logging (allowed set = the plan's exercises), `GET /exercises/{id}` (404 for others), embedded `exercise` objects (ExercisePolicy::view).
- Coaches: cannot reference them (`ExerciseService::assertExercisesAvailable` requires `is_public`); coach workout, personal-record and analytics views are limited to coach-owned programs, so custom exercises never show up.
- Custom lookups are owner-scoped (`Exercise::customOf`); the `{id}` is unbound so missing, retired and foreign ids are identical 404s, and a coach gets 403 from the role gate for every id.
- Limits: 2-80 character name, 200 active (500 including retired) per trainee, 30 writes/min and 400/day, unique name per trainee (case-insensitive) under the trainee row lock. Public names are not affected.
- Audit: `custom_exercise.created|updated|deleted` (ids and outcome only, no free text).

## Endpoints
See docs/architecture/API_CONVENTIONS.md. Request and response examples are in the PR hand-off and tests (`tests/Feature/CustomExerciseTest.php`).

| Method and path | Notes |
|---|---|
| `GET /trainee/exercises/custom` | active custom exercises, paginated |
| `POST /trainee/exercises/custom` | `{name, metric_type?, equipment?, notes?}`; same name as a retired one restores it |
| `PATCH /trainee/exercises/custom/{id}` | metric type locked once used in a plan or workout |
| `DELETE /trainee/exercises/custom/{id}` | `deleted` if unreferenced, else `retired` |
| `POST|PATCH /trainee/programs` | rows take `exercise_id` or inline `custom_exercise` (created or reused in the same transaction) |

## Editing a plan after workouts
`PATCH /trainee/programs/{id}` with `days` syncs by `day_number`: day ids are kept, exercises of each day are replaced, cardio items only when `cardio_items` is sent. A day that still has schedule entries cannot be removed. A retired custom exercise can stay in a plan that already contains it but cannot be added elsewhere.

## Review follow-ups (security review of P5)
- **Admin library:** `ExerciseService::adminQuery` excludes private exercises whose creator currently has the trainee role (`Exercise::scopeNotTraineePrivate`). Admin update, delete and review answer 404 for them on API and web (`ExercisePolicy::update|delete` returns `denyAsNotFound`; `UpdateExerciseRequest::authorize` checks before validation). Trainee exercises cannot be published.
- **404 for any hidden exercise:** `GET /exercises/{id}` returns 404 whenever the caller cannot view the exercise (previously 403 for non-trainee private exercises), so the status never reveals the creator's role.
- **Quota:** restoring a retired exercise (explicit create or inline) counts against the 200 active limit. Inline creation: at most 30 distinct new names per request (422 on `days`), and `POST|PATCH /trainee/programs` carry the `trainee-program-writes` limiter (30/min, 300/day per user).
- **Role changes:** no production code path changes an existing user's role (accounts are created with one role; only the dev provisioning command re-syncs roles). Chosen rule: private exercises are only ever visible to their `created_by` user, so a role change can never expose them to anyone else; the admin exclusion uses the creator's current role, so after trainee to coach the old custom rows would appear in the admin list as private coach exercises. Any future role-change feature must refuse (or migrate) while the user owns private exercises.
- **Name lookups** use `lower(btrim(name))` on PostgreSQL (`lower(trim(name))` on SQLite) to match `exercises_private_owner_name_index`.
