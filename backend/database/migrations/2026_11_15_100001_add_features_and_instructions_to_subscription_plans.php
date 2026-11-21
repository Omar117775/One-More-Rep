<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Plan features and payment instructions (docs/architecture/PLAN_CODES.md, decisions 1-2). Additive.
 *
 * `includes_workout` / `includes_nutrition` are NOT NULL and default TRUE: every existing plan is backfilled to
 * both features by the column default (grandfathering; nothing is revoked), and a raw insert that names no
 * feature keeps full access. The application always writes both explicitly for platform trainee plans.
 * The CHECK (PostgreSQL) requires at least one feature on a platform trainee plan (account_type = trainee,
 * service IS NULL); coach and coaching-service plans are not feature-gated. All CHECKs are NULL-safe.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('subscription_plans', function (Blueprint $table) {
            $table->boolean('includes_workout')->default(true);
            $table->boolean('includes_nutrition')->default(true);
            $table->text('payment_instructions')->nullable();
        });

        if (DB::getDriverName() !== 'pgsql') {
            return;
        }

        DB::statement("ALTER TABLE subscription_plans ADD CONSTRAINT subscription_plans_features_check CHECK (includes_workout IS NOT NULL AND includes_nutrition IS NOT NULL AND (NOT (account_type = 'trainee' AND service IS NULL) OR includes_workout OR includes_nutrition))");
        DB::statement('ALTER TABLE subscription_plans ADD CONSTRAINT subscription_plans_instructions_check CHECK (payment_instructions IS NULL OR char_length(payment_instructions) <= 4000)');
    }

    public function down(): void
    {
        if (DB::getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE subscription_plans DROP CONSTRAINT IF EXISTS subscription_plans_features_check');
            DB::statement('ALTER TABLE subscription_plans DROP CONSTRAINT IF EXISTS subscription_plans_instructions_check');
        }

        Schema::table('subscription_plans', function (Blueprint $table) {
            $table->dropColumn(['includes_workout', 'includes_nutrition', 'payment_instructions']);
        });
    }
};
