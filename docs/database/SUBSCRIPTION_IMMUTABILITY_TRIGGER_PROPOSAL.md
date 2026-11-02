# Proposal: PostgreSQL immutability triggers for subscriptions and payments

Status: **PROPOSAL ONLY. No migration file exists and nothing was applied to any database.** It needs explicit owner approval (migration gate, backup first) before a migration is written.

## Why

`App\Models\Subscription` rejects updates to its snapshot columns in PHP (`LogicException`), but any code path that bypasses Eloquent (`DB::table('subscriptions')->update(...)`, a console session, a future bug) can still rewrite what was sold, for how long and at what price. `payments` has no model-level guard at all. Receipts, receipt lines and receipt voids are already protected by the existing `omr_forbid_modification()` trigger (migrations `2026_11_04_100004`-`100006`), so they are out of scope here.

## What is mutable today (derived from the code, so the allow-list is correct)

| Table | Legitimate UPDATE | Code path | Columns written |
|---|---|---|---|
| `subscriptions` | status sync | `SubscriptionService::syncUser()` (via `subscriptions:sync-status`, `grant`, `cancel`, `createFromPayment`) | `status`, `updated_at` |
| `subscriptions` | cancel | `SubscriptionService::cancel()` | `status`, `canceled_at`, `canceled_by`, `cancel_reason`, `updated_at` |
| `subscriptions` | none other | `grant()` and `createFromPayment()` only INSERT (with `payment_id` set in the same insert) | n/a |
| `payments` | approve | `PaymentService::approve()` | `status`, `reviewed_by`, `reviewed_at`, `updated_at` |
| `payments` | reject | `PaymentService::reject()` | `status`, `reviewed_by`, `reviewed_at`, `rejection_reason`, `updated_at` |
| `payments` | none other | submission INSERTs the full row once | n/a |

No application code deletes rows from either table. User anonymization does not touch `payments` or `subscriptions` (receipts and payments keep their snapshots; the erasure policy for `payer_identifier`, `transaction_reference` and evidence files is an open product decision, see the open question below).

## Proposed SQL

```sql
-- subscriptions: snapshot and identity columns are write-once.
CREATE OR REPLACE FUNCTION omr_subscriptions_guard() RETURNS trigger AS $$
BEGIN
    IF NEW.id                IS DISTINCT FROM OLD.id
    OR NEW.user_id           IS DISTINCT FROM OLD.user_id
    OR NEW.account_type      IS DISTINCT FROM OLD.account_type
    OR NEW.plan_id           IS DISTINCT FROM OLD.plan_id
    OR NEW.plan_name         IS DISTINCT FROM OLD.plan_name
    OR NEW.plan_account_type IS DISTINCT FROM OLD.plan_account_type
    OR NEW.duration_unit     IS DISTINCT FROM OLD.duration_unit
    OR NEW.duration_value    IS DISTINCT FROM OLD.duration_value
    OR NEW.price_minor       IS DISTINCT FROM OLD.price_minor
    OR NEW.currency          IS DISTINCT FROM OLD.currency
    OR NEW.starts_at         IS DISTINCT FROM OLD.starts_at
    OR NEW.ends_at           IS DISTINCT FROM OLD.ends_at
    OR NEW.source            IS DISTINCT FROM OLD.source
    OR NEW.granted_by        IS DISTINCT FROM OLD.granted_by
    OR NEW.created_at        IS DISTINCT FROM OLD.created_at
    -- payment_id: the model allows NULL -> value once; the app never does it, but stay aligned.
    OR (OLD.payment_id IS NOT NULL AND NEW.payment_id IS DISTINCT FROM OLD.payment_id)
    THEN
        RAISE EXCEPTION 'subscriptions snapshot columns are immutable'
            USING ERRCODE = 'integrity_constraint_violation';
    END IF;

    -- A canceled subscription is final: no revival, no edits to the cancel record.
    IF OLD.status = 'canceled' AND (
           NEW.status      IS DISTINCT FROM OLD.status
        OR NEW.canceled_at IS DISTINCT FROM OLD.canceled_at
        OR NEW.canceled_by IS DISTINCT FROM OLD.canceled_by
        OR NEW.cancel_reason IS DISTINCT FROM OLD.cancel_reason
    ) THEN
        RAISE EXCEPTION 'a canceled subscription cannot be changed'
            USING ERRCODE = 'integrity_constraint_violation';
    END IF;

    RETURN NEW;
END;
$$ LANGUAGE plpgsql;

CREATE TRIGGER subscriptions_guard
    BEFORE UPDATE ON subscriptions
    FOR EACH ROW EXECUTE FUNCTION omr_subscriptions_guard();

-- Optional, separate decision: nothing deletes subscriptions today.
CREATE OR REPLACE FUNCTION omr_forbid_delete() RETURNS trigger AS $$
BEGIN
    RAISE EXCEPTION '% rows cannot be deleted', TG_TABLE_NAME USING ERRCODE = 'integrity_constraint_violation';
END;
$$ LANGUAGE plpgsql;

CREATE TRIGGER subscriptions_no_delete BEFORE DELETE ON subscriptions
    FOR EACH ROW EXECUTE FUNCTION omr_forbid_delete();
CREATE TRIGGER payments_no_delete BEFORE DELETE ON payments
    FOR EACH ROW EXECUTE FUNCTION omr_forbid_delete();

-- payments: price/plan/discount snapshot and payer evidence are write-once; only the review fields move,
-- and only once, from 'submitted'.
CREATE OR REPLACE FUNCTION omr_payments_guard() RETURNS trigger AS $$
BEGIN
    IF NEW.id                                IS DISTINCT FROM OLD.id
    OR NEW.user_id                           IS DISTINCT FROM OLD.user_id
    OR NEW.account_type                      IS DISTINCT FROM OLD.account_type
    OR NEW.plan_id                           IS DISTINCT FROM OLD.plan_id
    OR NEW.plan_name                         IS DISTINCT FROM OLD.plan_name
    OR NEW.duration_unit                     IS DISTINCT FROM OLD.duration_unit
    OR NEW.duration_value                    IS DISTINCT FROM OLD.duration_value
    OR NEW.price_minor                       IS DISTINCT FROM OLD.price_minor
    OR NEW.discount_id                       IS DISTINCT FROM OLD.discount_id
    OR NEW.discount_type                     IS DISTINCT FROM OLD.discount_type
    OR NEW.discount_amount_minor             IS DISTINCT FROM OLD.discount_amount_minor
    OR NEW.discount_percent_bp               IS DISTINCT FROM OLD.discount_percent_bp
    OR NEW.discount_minor                    IS DISTINCT FROM OLD.discount_minor
    OR NEW.final_minor                       IS DISTINCT FROM OLD.final_minor
    OR NEW.currency                          IS DISTINCT FROM OLD.currency
    OR NEW.method                            IS DISTINCT FROM OLD.method
    OR NEW.payer_identifier                  IS DISTINCT FROM OLD.payer_identifier
    OR NEW.transaction_reference             IS DISTINCT FROM OLD.transaction_reference
    OR NEW.transaction_reference_normalized  IS DISTINCT FROM OLD.transaction_reference_normalized
    OR NEW.reported_amount_minor             IS DISTINCT FROM OLD.reported_amount_minor
    OR NEW.transaction_date                  IS DISTINCT FROM OLD.transaction_date
    OR NEW.evidence_path                     IS DISTINCT FROM OLD.evidence_path
    OR NEW.evidence_mime                     IS DISTINCT FROM OLD.evidence_mime
    OR NEW.evidence_size                     IS DISTINCT FROM OLD.evidence_size
    OR NEW.submitted_at                      IS DISTINCT FROM OLD.submitted_at
    OR NEW.created_at                        IS DISTINCT FROM OLD.created_at
    THEN
        RAISE EXCEPTION 'payments snapshot columns are immutable'
            USING ERRCODE = 'integrity_constraint_violation';
    END IF;

    -- A reviewed payment (approved or rejected) is final.
    IF OLD.status <> 'submitted' AND (
           NEW.status           IS DISTINCT FROM OLD.status
        OR NEW.reviewed_by      IS DISTINCT FROM OLD.reviewed_by
        OR NEW.reviewed_at      IS DISTINCT FROM OLD.reviewed_at
        OR NEW.rejection_reason IS DISTINCT FROM OLD.rejection_reason
    ) THEN
        RAISE EXCEPTION 'a reviewed payment cannot be changed'
            USING ERRCODE = 'integrity_constraint_violation';
    END IF;

    RETURN NEW;
END;
$$ LANGUAGE plpgsql;

CREATE TRIGGER payments_guard
    BEFORE UPDATE ON payments
    FOR EACH ROW EXECUTE FUNCTION omr_payments_guard();
```

Notes:

- `updated_at` is deliberately not in either list (Eloquent touches it on every status change).
- `subscriptions.grant_reason` is not frozen because the model does not freeze it; add it to the list if the owner wants the admin reason write-once too.
- `payments.status` may only leave `submitted`; the guard does not validate which target status (`approved`/`rejected`), the service and the CHECK/enum handling already do.
- Triggers do not fire for `TRUNCATE`; dev resets go through `migrate:fresh`, which drops the tables and the triggers with them.

## Rollout

1. Owner approves writing a migration (additive, PostgreSQL only, `DB::getDriverName() === 'pgsql'` guard so the SQLite test database is untouched, same pattern as `2026_11_04_100004`).
2. Take a backup first (`pg_dump -F c`, verify with `pg_restore --list`).
3. Apply to the isolated `one_more_rep_test` database first and run the PostgreSQL integration suite (`composer test:pgsql`, gate 3). Add integration tests that assert: UPDATE of each frozen column raises SQLSTATE 23000; status/cancel updates succeed; approving then re-updating a payment raises; the full approve, reject, cancel, sync and grant flows still pass.
4. Apply to the dev database, then production with the normal deploy gate. Triggers only affect future UPDATEs; no existing row has to satisfy anything, so no data backfill or pre-check is needed. Triggers take a brief `ACCESS EXCLUSIVE` lock only while created; both tables are small.
5. Verify with `\d subscriptions` / `\d payments` (triggers listed) and by running the sync command once.

## Rollback

```sql
DROP TRIGGER IF EXISTS subscriptions_guard ON subscriptions;
DROP TRIGGER IF EXISTS payments_guard ON payments;
DROP TRIGGER IF EXISTS subscriptions_no_delete ON subscriptions;
DROP TRIGGER IF EXISTS payments_no_delete ON payments;
DROP FUNCTION IF EXISTS omr_subscriptions_guard();
DROP FUNCTION IF EXISTS omr_payments_guard();
DROP FUNCTION IF EXISTS omr_forbid_delete();
```

The migration `down()` runs the same statements. Do not drop `omr_forbid_modification()`; the receipt triggers use it.

## Open questions for the owner

- **Erasure policy:** if a user must be able to erase `payer_identifier`, `transaction_reference` or evidence, the payments guard needs a controlled bypass (for example a transaction-local setting such as `SET LOCAL omr.allow_pii_scrub = 'on'` checked inside the function, set only by an audited admin command). Today those columns are write-once under this proposal.
- Whether to include the optional `DELETE` triggers.
- Whether `grant_reason` should be frozen.
