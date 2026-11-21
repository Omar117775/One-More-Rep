<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Paymob migration (plan section 4, items 3 and 5). PostgreSQL only (SQLite has none of these CHECKs).
 * REVIEW THIS ONE: it replaces existing CHECK constraints with strictly WIDER ones and widens one column.
 * Every existing row satisfies the old rule and therefore the wider rule, so no data can fail and none is changed.
 *
 *  - payments.status varchar(12) -> varchar(20): 'fully_discounted' is 16 characters. Widening a varchar is a
 *    metadata-only change in PostgreSQL (no rewrite) and the only column type change in the Paymob migration.
 *  - payments_status_check / payments_method_check: new gateway values added.
 *  - payments_evidence_required_check: manual evidence is required only for non-gateway payments owing money.
 *  - payments_review_check: only approved/rejected manual payments need a reviewer.
 *  - payments_discount_snapshot_check: a voucher payment has a discount without a legacy discount_id.
 *  - subscriptions_source_check, relationship_services_source_check / _purchase_check, users_activation_source_check:
 *    new sources gateway_payment, zero_value_voucher (and activation source payment).
 *  - New: payments_gateway_state_check (status vs gateway/paid_at/transaction id; a gateway row is never a manual status), payments_fully_discounted_check.
 */
return new class extends Migration
{
    private const NEW_STATUSES = "'pending', 'paid', 'failed', 'expired', 'canceled', 'fully_discounted'";

    private const EVIDENCE = 'method IS NOT NULL AND payer_identifier IS NOT NULL AND transaction_reference IS NOT NULL AND transaction_reference_normalized IS NOT NULL AND reported_amount_minor IS NOT NULL AND transaction_date IS NOT NULL';

    /** @return list<array{0: string, 1: string, 2: string, 3: string}> table, constraint, new expression, old expression */
    private function swaps(): array
    {
        return [
            ['payments', 'payments_status_check',
                "status IN ('submitted', 'approved', 'rejected', ".self::NEW_STATUSES.')',
                "status IN ('submitted', 'approved', 'rejected')"],
            ['payments', 'payments_method_check',
                "method IS NULL OR method IN ('vodafone_cash', 'bank_transfer', 'card', 'wallet', 'fully_discounted')",
                "method IS NULL OR method IN ('vodafone_cash', 'bank_transfer')"],
            ['payments', 'payments_evidence_required_check',
                'final_minor = 0 OR gateway IS NOT NULL OR ('.self::EVIDENCE.')',
                'final_minor = 0 OR ('.self::EVIDENCE.')'],
            ['payments', 'payments_review_check',
                "status NOT IN ('approved', 'rejected') OR (reviewed_by IS NOT NULL AND reviewed_at IS NOT NULL)",
                "status = 'submitted' OR (reviewed_by IS NOT NULL AND reviewed_at IS NOT NULL)"],
            ['payments', 'payments_discount_snapshot_check',
                '(discount_id IS NULL) = (discount_type IS NULL) AND (discount_id IS NOT NULL OR voucher_id IS NOT NULL OR discount_minor = 0)',
                '(discount_id IS NULL) = (discount_type IS NULL) AND (discount_id IS NOT NULL OR discount_minor = 0)'],
            ['subscriptions', 'subscriptions_source_check',
                "source IN ('payment_approval', 'activation_code', 'admin_grant', 'gateway_payment', 'zero_value_voucher')",
                "source IN ('payment_approval', 'activation_code', 'admin_grant')"],
            ['relationship_services', 'relationship_services_source_check',
                "source IS NOT NULL AND source IN ('admin_grant', 'grandfather', 'payment_approval', 'activation_code', 'gateway_payment', 'zero_value_voucher')",
                "source IS NOT NULL AND source IN ('admin_grant', 'grandfather', 'payment_approval', 'activation_code')"],
            ['relationship_services', 'relationship_services_purchase_check',
                "source NOT IN ('payment_approval', 'activation_code', 'gateway_payment', 'zero_value_voucher') OR payment_id IS NOT NULL",
                "source NOT IN ('payment_approval', 'activation_code') OR payment_id IS NOT NULL"],
            ['users', 'users_activation_source_check',
                "activation_source IS NULL OR activation_source IN ('grandfathered', 'code', 'admin_grant', 'payment')",
                "activation_source IS NULL OR activation_source IN ('grandfathered', 'code', 'admin_grant')"],
        ];
    }

    public function up(): void
    {
        if (DB::getDriverName() !== 'pgsql') {
            return;
        }

        DB::statement('ALTER TABLE payments ALTER COLUMN status TYPE varchar(20)');

        foreach ($this->swaps() as [$table, $name, $new]) {
            DB::statement("ALTER TABLE {$table} DROP CONSTRAINT IF EXISTS {$name}");
            DB::statement("ALTER TABLE {$table} ADD CONSTRAINT {$name} CHECK ({$new})");
        }

        DB::statement("ALTER TABLE payments ADD CONSTRAINT payments_gateway_state_check CHECK ((status NOT IN ('pending', 'paid', 'failed', 'expired', 'canceled') OR gateway IS NOT NULL) AND (status <> 'paid' OR (paid_at IS NOT NULL AND gateway_transaction_id IS NOT NULL)) AND (gateway IS NULL OR status NOT IN ('submitted', 'approved', 'rejected')))");
        DB::statement("ALTER TABLE payments ADD CONSTRAINT payments_fully_discounted_check CHECK (status <> 'fully_discounted' OR (final_minor = 0 AND gateway IS NULL AND method = 'fully_discounted'))");
    }

    public function down(): void
    {
        if (DB::getDriverName() !== 'pgsql') {
            return;
        }

        if (DB::table('payments')->whereIn('status', ['pending', 'paid', 'failed', 'expired', 'canceled', 'fully_discounted'])->exists()) {
            throw new RuntimeException('Refusing to narrow the payment checks: gateway payments exist. This is financial history.');
        }

        DB::statement('ALTER TABLE payments DROP CONSTRAINT IF EXISTS payments_fully_discounted_check');
        DB::statement('ALTER TABLE payments DROP CONSTRAINT IF EXISTS payments_gateway_state_check');

        foreach ($this->swaps() as [$table, $name, , $old]) {
            DB::statement("ALTER TABLE {$table} DROP CONSTRAINT IF EXISTS {$name}");
            DB::statement("ALTER TABLE {$table} ADD CONSTRAINT {$name} CHECK ({$old})");
        }

        // The varchar(20) status column is left wide on purpose: narrowing is not needed to restore the old rules.
    }
};
