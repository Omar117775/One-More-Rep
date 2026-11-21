# Pre-checks for the P2-A schema migrations (`2026_11_11_100001`-`100007`)

READ-ONLY. Every statement is a `SELECT`; nothing here modifies data. Run them (psql, as a read-only role) before
`php artisan migrate` on the dev or any other database, after the verified backup. Each query should return **zero
rows** except P0, which is an inventory. A non-empty result means the matching migration's `VALIDATE` (or the
unique index build) would fail; the migration then stops and leaves the data untouched, but fix the rows first
through a deliberate, audited admin action. Do not bulk-update to make a check pass.

Migration -> pre-check: 100001/100002 -> P0; 100004 -> P1, P2, P3, P7; 100005 -> P4; 100006 -> P5; 100007 `down()` -> P6.
100003 (indexes) needs no pre-check.

## P0 - user foreign keys: actual names and delete rules (inventory)

`confdeltype`: `a` NO ACTION, `r` RESTRICT, `c` CASCADE, `n` SET NULL, `d` SET DEFAULT.
Before the migrations, the 11 history columns should show `c` and the 10 attribution columns `n`; afterwards all `r`
(except `exercises.created_by` = `n`, and account data such as `user_roles.user_id` = `c`).

```sql
SELECT c.conrelid::regclass AS table_name,
       a.attname            AS column_name,
       c.conname            AS constraint_name,
       c.confdeltype        AS delete_rule,
       c.convalidated       AS validated
FROM pg_constraint c
JOIN pg_attribute a ON a.attrelid = c.conrelid AND a.attnum = c.conkey[1]
WHERE c.contype = 'f'
  AND c.confrelid = 'users'::regclass
  AND array_length(c.conkey, 1) = 1
ORDER BY 1, 2;
```

Expected rows exist for (table.column): coach_trainee_relationships.coach_id, .trainee_id; workout_programs.coach_id,
.trainee_owner_id; workout_assignments.trainee_id, .assigned_by; workout_sessions.trainee_id, .deleted_by;
cardio_sessions.trainee_id, .deleted_by; body_measurements.trainee_id, .deleted_by; personal_records.trainee_id;
schedule_entries.trainee_id; user_achievements.user_id; audit_logs.actor_user_id; exercise_requests.reviewed_by;
nutrition_plans / nutrition_plan_days / nutrition_meals / nutrition_items.deleted_by. A missing row makes the
migration throw before changing anything.

Orphan guard (a FK re-add validates this; must return zero rows):

```sql
SELECT 'workout_sessions.trainee_id' AS ref, count(*) FROM workout_sessions s LEFT JOIN users u ON u.id = s.trainee_id WHERE u.id IS NULL
UNION ALL SELECT 'cardio_sessions.trainee_id', count(*) FROM cardio_sessions s LEFT JOIN users u ON u.id = s.trainee_id WHERE u.id IS NULL
UNION ALL SELECT 'body_measurements.trainee_id', count(*) FROM body_measurements s LEFT JOIN users u ON u.id = s.trainee_id WHERE u.id IS NULL;
```

## P1 - activation codes: duplicate targets and redemption consistency

Targets used by more than one code (blocks the two partial unique indexes):

```sql
SELECT 'redeemed_subscription_id' AS target, redeemed_subscription_id AS target_id, count(*) AS codes
FROM activation_codes WHERE redeemed_subscription_id IS NOT NULL
GROUP BY redeemed_subscription_id HAVING count(*) > 1
UNION ALL
SELECT 'redeemed_relationship_service_id', redeemed_relationship_service_id, count(*)
FROM activation_codes WHERE redeemed_relationship_service_id IS NOT NULL
GROUP BY redeemed_relationship_service_id HAVING count(*) > 1;
```

Rows violating `activation_codes_redeemed_target_check` (`redeemed_at` set iff a target is set):

```sql
SELECT id, payment_id, redeemed_at, redeemed_subscription_id, redeemed_relationship_service_id
FROM activation_codes
WHERE (redeemed_at IS NULL) <> (redeemed_subscription_id IS NULL AND redeemed_relationship_service_id IS NULL);
```

## P2 - payment values (`payments_discount_value_check`, `payments_amount_sign_check`)

```sql
SELECT id, discount_type, discount_amount_minor, discount_percent_bp
FROM payments
WHERE NOT (
      discount_type IS NULL
   OR (discount_type = 'fixed'   AND discount_amount_minor IS NOT NULL AND discount_amount_minor > 0
         AND discount_percent_bp IS NULL)
   OR (discount_type = 'percent' AND discount_percent_bp IS NOT NULL AND discount_percent_bp BETWEEN 1 AND 10000
         AND discount_amount_minor IS NULL)
);
```

```sql
SELECT id, reported_amount_minor, evidence_size
FROM payments
WHERE NOT ((reported_amount_minor IS NULL OR reported_amount_minor >= 0)
       AND (evidence_size IS NULL OR evidence_size >= 0));
```

## P3 - currency and enum values (`*_currency_check`, `*_duration_unit_check`, `receipts_method_check`)

`currency` is `char(3)`; lowercase, wrong length and digits all fail `^[A-Z]{3}$`.

```sql
SELECT 'payments' AS tbl, id, currency FROM payments WHERE NOT (currency IS NOT NULL AND currency ~ '^[A-Z]{3}$')
UNION ALL SELECT 'subscriptions', id, currency FROM subscriptions WHERE NOT (currency IS NOT NULL AND currency ~ '^[A-Z]{3}$')
UNION ALL SELECT 'receipts', id, currency FROM receipts WHERE NOT (currency IS NOT NULL AND currency ~ '^[A-Z]{3}$');
```

```sql
SELECT 'payments' AS tbl, id, duration_unit FROM payments WHERE duration_unit IS NULL OR duration_unit NOT IN ('days', 'months', 'years')
UNION ALL SELECT 'receipts', id, duration_unit FROM receipts WHERE duration_unit IS NULL OR duration_unit NOT IN ('days', 'months', 'years');
```

```sql
SELECT id, method FROM receipts WHERE method IS NOT NULL AND method NOT IN ('vodafone_cash', 'bank_transfer');
```

(Receipts are append-only; a violating receipt cannot be corrected in place. Raise it with the owner; it would
need an audited, documented exception rather than an UPDATE.)

## P4 - exercise request state (`exercise_requests_state_check`)

```sql
SELECT id, status, reviewed_by, reviewed_at, approved_exercise_id, left(rejection_reason, 20) AS rejection_reason_prefix
FROM exercise_requests
WHERE NOT (
      (status = 'pending'  AND reviewed_by IS NULL AND reviewed_at IS NULL AND approved_exercise_id IS NULL AND rejection_reason IS NULL)
   OR (status = 'approved' AND reviewed_by IS NOT NULL AND reviewed_at IS NOT NULL AND approved_exercise_id IS NOT NULL)
   OR (status = 'rejected' AND reviewed_by IS NOT NULL AND reviewed_at IS NOT NULL AND approved_exercise_id IS NULL)
);
```

Rows whose `reviewed_by` was already nulled by an old SET NULL (a user deleted earlier) show up here; fix them before
the migration, since `100002` makes that column RESTRICT.

## P5 - duplicate public exercise names (`exercises_public_name_unique`)

```sql
SELECT lower(btrim(name)) AS normalized_name, count(*) AS public_exercises, array_agg(id ORDER BY id) AS ids
FROM exercises
WHERE is_public
GROUP BY lower(btrim(name))
HAVING count(*) > 1
ORDER BY 2 DESC;
```

Keep one and rename or make private the others through the admin exercise tooling. Exercises referenced by workout
history cannot be deleted (RESTRICT), so renaming or un-publishing is the safe fix.

## P6 - pending primary requests (guard for `100007` `down()`)

Not needed to run `up()`. `down()` recreates the one-pending-primary unique index and refuses if this returns rows.

```sql
SELECT trainee_id, count(*) AS pending_primary_requests, array_agg(coach_id ORDER BY id) AS coach_ids
FROM coach_trainee_relationships
WHERE relationship_type = 'primary' AND status = 'pending'
GROUP BY trainee_id
HAVING count(*) > 1;
```

## P7 - `weight_reps` sets carrying `added_load_kg` (`workout_sets_weight_reps_no_load_check`)

`SetMetricValidator` allows `added_load_kg` only for `bodyweight_reps`, so this should be empty.

```sql
SELECT id, workout_session_id, exercise_id, set_number, added_load_kg
FROM workout_sets
WHERE metric_type = 'weight_reps' AND added_load_kg IS NOT NULL;
```

## Post-migration verification (read-only)

```sql
-- All CHECKs validated (convalidated = true); a false row means VALIDATE did not complete.
SELECT conrelid::regclass AS table_name, conname, convalidated
FROM pg_constraint
WHERE conname IN ('payments_discount_value_check', 'payments_amount_sign_check', 'payments_currency_check',
                  'subscriptions_currency_check', 'receipts_currency_check', 'payments_duration_unit_check',
                  'receipts_duration_unit_check', 'receipts_method_check', 'activation_codes_redeemed_target_check',
                  'workout_sets_weight_reps_no_load_check', 'exercise_requests_state_check')
ORDER BY 1, 2;

-- Re-run P0: every history and attribution row should now show delete_rule = 'r' and validated = true.
```
