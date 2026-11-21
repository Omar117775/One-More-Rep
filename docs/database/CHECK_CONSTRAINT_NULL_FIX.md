# NULL-tolerant CHECK constraints — fix (2026-11-02)

**Status:** migration written and verified on the isolated PostgreSQL test DB (`one_more_rep_test`, integration suite 58/58). **Not applied to the dev DB** (owner approval + backup required).

## Defect

In PostgreSQL, `col BETWEEN a AND b` on a NULL column yields NULL, and a CHECK that yields NULL **passes**. Four constraints (already applied on the dev DB) therefore accepted intended-invalid rows. All ~110 CHECKs were audited; only these four are affected.

| Constraint | Accepted by mistake |
|---|---|
| `workout_sets_duration_check` | a `duration` set with no `duration_seconds` |
| `workout_sets_distance_duration_check` | a `distance_duration` set with no duration or no distance |
| `workout_day_exercises_reps_check` | a rep range with only one bound (5, NULL) / (NULL, 5) |
| `discounts_value_check` | a fixed discount with no amount or currency; a percent discount with no percent |

Fix: `database/migrations/2026_11_07_000001_fix_null_tolerant_check_constraints.php` — re-creates each constraint with explicit `IS NOT NULL` (NOT VALID, then VALIDATE). Only tightens; no data is changed; `down()` restores the old definitions. Application validation (FormRequests) already rejects these inputs, so normal API/web use is unaffected.

## Owner steps (dev DB)

1. Backup: `"C:\Program Files\PostgreSQL\18\bin\pg_dump.exe" -h 127.0.0.1 -U postgres -d one_more_rep -F c -f D:\FitnessApp-backups\one_more_rep_<date>.dump`, then `pg_restore.exe --list <file>`.
2. Run these **read-only** queries (psql or pgAdmin). Each must return **0 rows**:

```sql
SELECT id FROM workout_sets
WHERE NOT COALESCE(metric_type <> 'duration' OR (duration_seconds IS NOT NULL AND duration_seconds BETWEEN 1 AND 86400 AND reps IS NULL), false);

SELECT id FROM workout_sets
WHERE NOT COALESCE(metric_type <> 'distance_duration' OR (duration_seconds IS NOT NULL AND duration_seconds BETWEEN 1 AND 86400 AND distance_km IS NOT NULL AND distance_km BETWEEN 0 AND 1000 AND reps IS NULL), false);

SELECT id FROM workout_day_exercises
WHERE NOT COALESCE((target_reps_min IS NULL AND target_reps_max IS NULL) OR (target_reps_min IS NOT NULL AND target_reps_max IS NOT NULL AND target_reps_min BETWEEN 1 AND 100 AND target_reps_max BETWEEN 1 AND 100 AND target_reps_min <= target_reps_max), false);

SELECT id FROM discounts
WHERE NOT COALESCE((type = 'fixed' AND amount_minor IS NOT NULL AND amount_minor > 0 AND currency IS NOT NULL AND currency ~ '^[A-Z]{3}$' AND percent_bp IS NULL) OR (type = 'percent' AND percent_bp IS NOT NULL AND percent_bp BETWEEN 1 AND 10000 AND amount_minor IS NULL AND currency IS NULL), false);
```

3. If all return 0 rows: `php artisan migrate` (applies this together with the other pending additive migrations).
4. If any returns rows: do not auto-fix. Report the ids; discount rows referenced by payments must be reconciled manually against `payments.discount_minor`.

## Locking

`ADD … NOT VALID` takes a brief ACCESS EXCLUSIVE lock (no scan). `VALIDATE` scans the table under SHARE UPDATE EXCLUSIVE (reads/writes continue). If validation fails, the migration stops with the new constraint still enforced for new rows; fix the data and re-run (idempotent).
