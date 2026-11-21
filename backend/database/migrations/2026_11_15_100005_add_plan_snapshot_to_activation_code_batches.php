<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Snapshot of what a batch sells (docs/architecture/PLAN_CODES.md): a code grants the duration, features and price
 * the plan had when the batch was generated, whatever the plan is edited to later. Additive: columns are added
 * nullable, backfilled from each batch's plan, then (PostgreSQL) made NOT NULL with NULL-safe CHECKs.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('activation_code_batches', function (Blueprint $table) {
            $table->string('duration_unit', 16)->nullable();
            $table->unsignedInteger('duration_value')->nullable();
            $table->boolean('includes_workout')->nullable();
            $table->boolean('includes_nutrition')->nullable();
            $table->unsignedBigInteger('price_minor')->nullable();
            $table->char('currency', 3)->nullable();
        });

        foreach (['duration_unit', 'duration_value', 'includes_workout', 'includes_nutrition', 'price_minor', 'currency'] as $column) {
            DB::statement("UPDATE activation_code_batches SET {$column} = (SELECT p.{$column} FROM subscription_plans p WHERE p.id = activation_code_batches.plan_id)");
        }

        if (DB::getDriverName() !== 'pgsql') {
            return;
        }

        foreach (['duration_unit', 'duration_value', 'includes_workout', 'includes_nutrition', 'price_minor', 'currency'] as $column) {
            DB::statement("ALTER TABLE activation_code_batches ALTER COLUMN {$column} SET NOT NULL");
        }

        DB::statement("ALTER TABLE activation_code_batches ADD CONSTRAINT activation_code_batches_snapshot_check CHECK (duration_unit IN ('days', 'months', 'years') AND duration_value >= 1 AND price_minor >= 0 AND currency ~ '^[A-Z]{3}$' AND (includes_workout OR includes_nutrition))");
    }

    public function down(): void
    {
        if (DB::getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE activation_code_batches DROP CONSTRAINT IF EXISTS activation_code_batches_snapshot_check');
        }

        Schema::table('activation_code_batches', function (Blueprint $table) {
            $table->dropColumn(['duration_unit', 'duration_value', 'includes_workout', 'includes_nutrition', 'price_minor', 'currency']);
        });
    }
};
