<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Paid per-coach service plans (owner default D-5). `service` NULL means a platform plan; `workout` or
 * `nutrition` marks a service plan, which only trainees can buy. Additive: existing rows stay NULL.
 * See docs/architecture/MULTI_COACH_ENTITLEMENTS.md section 4.
 */
return new class extends Migration
{
    private const CHECK = 'subscription_plans_service_check';

    public function up(): void
    {
        Schema::table('subscription_plans', function (Blueprint $table) {
            $table->string('service', 16)->nullable()->after('account_type');
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE subscription_plans ADD CONSTRAINT '.self::CHECK." CHECK (service IS NULL OR (service IN ('workout', 'nutrition') AND account_type = 'trainee'))");
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('subscription_plans', 'service') && DB::table('subscription_plans')->whereNotNull('service')->exists()) {
            throw new RuntimeException('Refusing to drop subscription_plans.service: service plans exist. Deactivate and migrate them deliberately (owner action) first.');
        }

        if (DB::getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE subscription_plans DROP CONSTRAINT IF EXISTS '.self::CHECK);
        }

        if (Schema::hasColumn('subscription_plans', 'service')) {
            Schema::table('subscription_plans', function (Blueprint $table) {
                $table->dropColumn('service');
            });
        }
    }
};
