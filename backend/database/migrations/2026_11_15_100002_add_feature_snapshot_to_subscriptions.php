<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Feature snapshot on a subscription (docs/architecture/PLAN_CODES.md, decision 1). Additive.
 *
 * `features_workout` / `features_nutrition` are NOT NULL and default TRUE, so every existing subscription is
 * backfilled to both features (no access is revoked). New subscriptions copy the plan's flags explicitly.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('subscriptions', function (Blueprint $table) {
            $table->boolean('features_workout')->default(true);
            $table->boolean('features_nutrition')->default(true);
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE subscriptions ADD CONSTRAINT subscriptions_features_check CHECK (features_workout IS NOT NULL AND features_nutrition IS NOT NULL)');
        }
    }

    public function down(): void
    {
        if (DB::getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE subscriptions DROP CONSTRAINT IF EXISTS subscriptions_features_check');
        }

        Schema::table('subscriptions', function (Blueprint $table) {
            $table->dropColumn(['features_workout', 'features_nutrition']);
        });
    }
};
