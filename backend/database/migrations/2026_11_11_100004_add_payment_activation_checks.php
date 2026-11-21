<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Payment, receipt, subscription and activation-code integrity (audit M-D). All CHECKs are NULL-safe
 * and are added NOT VALID (enforced on new writes at once), then VALIDATEd outside the transaction. If
 * existing rows violate a rule, VALIDATE fails and the migration stops; the NOT VALID constraint stays
 * enforced for new rows and no data is modified. Find offenders with docs/database/PRECHECKS_2026_11_11.md.
 *
 * - payments_discount_value_check: the discount snapshot carries exactly the value matching its type.
 * - payments_amount_sign_check: reported amount and evidence size are never negative.
 * - *_currency_check / *_duration_unit_check / receipts_method_check: closed value sets.
 * - activation_codes_redeemed_target_check: redeemed_at is set if and only if a redemption target exists.
 * - workout_sets_weight_reps_no_load_check: weight_reps sets never carry added_load_kg (SetMetricValidator).
 * - Unique partial indexes: a subscription or entitlement can be the target of at most one code.
 *
 * Receipts are append-only via a BEFORE UPDATE OR DELETE trigger; ADD CONSTRAINT and VALIDATE do not
 * modify rows, so they pass through it. PostgreSQL only; no-op on SQLite. down() drops exactly these.
 */
return new class extends Migration
{
    public $withinTransaction = false;

    private const CURRENCY = "currency IS NOT NULL AND currency ~ '^[A-Z]{3}$'";

    private const DURATION_UNIT = "duration_unit IN ('days', 'months', 'years')";

    /** @return array<int, array{0: string, 1: string, 2: string}> table, name, expression */
    private function checks(): array
    {
        return [
            ['payments', 'payments_discount_value_check', "discount_type IS NULL
                OR (discount_type = 'fixed' AND discount_amount_minor IS NOT NULL AND discount_amount_minor > 0 AND discount_percent_bp IS NULL)
                OR (discount_type = 'percent' AND discount_percent_bp IS NOT NULL AND discount_percent_bp BETWEEN 1 AND 10000 AND discount_amount_minor IS NULL)"],
            ['payments', 'payments_amount_sign_check', '(reported_amount_minor IS NULL OR reported_amount_minor >= 0) AND (evidence_size IS NULL OR evidence_size >= 0)'],
            ['payments', 'payments_currency_check', self::CURRENCY],
            ['subscriptions', 'subscriptions_currency_check', self::CURRENCY],
            ['receipts', 'receipts_currency_check', self::CURRENCY],
            ['payments', 'payments_duration_unit_check', self::DURATION_UNIT],
            ['receipts', 'receipts_duration_unit_check', self::DURATION_UNIT],
            ['receipts', 'receipts_method_check', "method IS NULL OR method IN ('vodafone_cash', 'bank_transfer')"],
            ['activation_codes', 'activation_codes_redeemed_target_check', '(redeemed_at IS NULL) = (redeemed_subscription_id IS NULL AND redeemed_relationship_service_id IS NULL)'],
            ['workout_sets', 'workout_sets_weight_reps_no_load_check', "metric_type <> 'weight_reps' OR added_load_kg IS NULL"],
        ];
    }

    /** @return array<string, string> index name => column */
    private function uniqueIndexes(): array
    {
        return [
            'activation_codes_redeemed_subscription_unique' => 'redeemed_subscription_id',
            'activation_codes_redeemed_relationship_service_unique' => 'redeemed_relationship_service_id',
        ];
    }

    public function up(): void
    {
        if (DB::getDriverName() !== 'pgsql') {
            return;
        }

        foreach ($this->checks() as [$table, $name, $expression]) {
            DB::transaction(function () use ($table, $name, $expression): void {
                DB::statement("ALTER TABLE {$table} DROP CONSTRAINT IF EXISTS {$name}");
                DB::statement("ALTER TABLE {$table} ADD CONSTRAINT {$name} CHECK ({$expression}) NOT VALID");
            });

            DB::statement("ALTER TABLE {$table} VALIDATE CONSTRAINT {$name}");
        }

        foreach ($this->uniqueIndexes() as $name => $column) {
            DB::statement("CREATE UNIQUE INDEX IF NOT EXISTS {$name} ON activation_codes ({$column}) WHERE {$column} IS NOT NULL");
        }
    }

    public function down(): void
    {
        if (DB::getDriverName() !== 'pgsql') {
            return;
        }

        foreach (array_keys($this->uniqueIndexes()) as $name) {
            DB::statement("DROP INDEX IF EXISTS {$name}");
        }

        foreach ($this->checks() as [$table, $name]) {
            DB::statement("ALTER TABLE {$table} DROP CONSTRAINT IF EXISTS {$name}");
        }
    }
};
