<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Paid per-coach service plans (owner default D-5): redeeming a service code creates a service
 * entitlement (relationship_services row) instead of a subscription. A code redeems at most one of the
 * two. Additive; existing rows stay NULL.
 */
return new class extends Migration
{
    private const CHECK = 'activation_codes_one_redemption_target_check';

    public function up(): void
    {
        Schema::table('activation_codes', function (Blueprint $table) {
            // Plain column: on SQLite a constrained column would rebuild the table and drop the partial unique.
            $table->unsignedBigInteger('redeemed_relationship_service_id')->nullable()->after('redeemed_subscription_id');
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE activation_codes ADD CONSTRAINT activation_codes_redeemed_relationship_service_id_foreign FOREIGN KEY (redeemed_relationship_service_id) REFERENCES relationship_services (id) ON DELETE RESTRICT');
            DB::statement('ALTER TABLE activation_codes ADD CONSTRAINT '.self::CHECK.' CHECK (redeemed_subscription_id IS NULL OR redeemed_relationship_service_id IS NULL)');
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('activation_codes', 'redeemed_relationship_service_id') && DB::table('activation_codes')->whereNotNull('redeemed_relationship_service_id')->exists()) {
            throw new RuntimeException('Refusing to drop activation_codes.redeemed_relationship_service_id: redeemed service codes exist.');
        }

        if (DB::getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE activation_codes DROP CONSTRAINT IF EXISTS '.self::CHECK);
            DB::statement('ALTER TABLE activation_codes DROP CONSTRAINT IF EXISTS activation_codes_redeemed_relationship_service_id_foreign');
        }

        if (Schema::hasColumn('activation_codes', 'redeemed_relationship_service_id')) {
            Schema::table('activation_codes', function (Blueprint $table) {
                $table->dropColumn('redeemed_relationship_service_id');
            });
        }
    }
};
