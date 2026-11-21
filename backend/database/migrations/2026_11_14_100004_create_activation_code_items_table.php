<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * M4: the items of an admin-issued activation code. Each item is either `platform` (a platform plan, creates a
 * subscription) or `service` (a coach service plan on one live relationship, creates an entitlement). The
 * plan name, duration, effective (coach-specific) price and currency are snapshotted at issue time.
 * Redemption stamps each item with its own target. CHECKs are NULL-safe.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('activation_code_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('activation_code_id')->constrained('activation_codes')->restrictOnDelete();
            $table->string('kind', 16);
            $table->foreignId('plan_id')->constrained('subscription_plans')->restrictOnDelete();
            $table->foreignId('relationship_id')->nullable()->constrained('coach_trainee_relationships')->restrictOnDelete();
            $table->string('service', 16)->nullable();
            $table->string('plan_name', 255);
            $table->string('duration_unit', 16);
            $table->unsignedInteger('duration_value');
            $table->unsignedBigInteger('price_minor');
            $table->char('currency', 3);
            $table->timestamp('redeemed_at')->nullable();
            $table->foreignId('redeemed_subscription_id')->nullable()->constrained('subscriptions')->restrictOnDelete();
            $table->foreignId('redeemed_relationship_service_id')->nullable()->constrained('relationship_services')->restrictOnDelete();
            $table->timestamps();

            $table->index('activation_code_id', 'activation_code_items_code_index');
        });

        DB::statement("CREATE UNIQUE INDEX activation_code_items_one_platform ON activation_code_items (activation_code_id) WHERE kind = 'platform'");
        DB::statement("CREATE UNIQUE INDEX activation_code_items_one_service ON activation_code_items (activation_code_id, relationship_id, service) WHERE kind = 'service'");
        DB::statement('CREATE UNIQUE INDEX activation_code_items_subscription_unique ON activation_code_items (redeemed_subscription_id) WHERE redeemed_subscription_id IS NOT NULL');
        DB::statement('CREATE UNIQUE INDEX activation_code_items_entitlement_unique ON activation_code_items (redeemed_relationship_service_id) WHERE redeemed_relationship_service_id IS NOT NULL');

        if (DB::getDriverName() !== 'pgsql') {
            return;
        }

        $checks = [
            'kind_check' => "kind IS NOT NULL AND kind IN ('platform', 'service')",
            'shape_check' => "kind IS NOT NULL AND ((kind = 'platform' AND relationship_id IS NULL AND service IS NULL)
                OR (kind = 'service' AND relationship_id IS NOT NULL AND service IS NOT NULL AND service IN ('workout', 'nutrition')))",
            'snapshot_check' => "duration_unit IS NOT NULL AND duration_unit IN ('days', 'months', 'years') AND duration_value IS NOT NULL AND duration_value >= 1
                AND price_minor IS NOT NULL AND price_minor >= 0 AND currency IS NOT NULL AND currency ~ '^[A-Z]{3}$'",
            'redeemed_target_check' => 'kind IS NOT NULL AND ((redeemed_at IS NULL) = (redeemed_subscription_id IS NULL AND redeemed_relationship_service_id IS NULL))',
            'target_kind_check' => "kind IS NOT NULL AND ((kind = 'platform' AND redeemed_relationship_service_id IS NULL) OR (kind = 'service' AND redeemed_subscription_id IS NULL))",
        ];

        foreach ($checks as $name => $expression) {
            DB::statement("ALTER TABLE activation_code_items ADD CONSTRAINT activation_code_items_{$name} CHECK ({$expression})");
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('activation_code_items') && DB::table('activation_code_items')->exists()) {
            throw new RuntimeException('Refusing to drop activation_code_items: it holds issuance history.');
        }

        Schema::dropIfExists('activation_code_items');
    }
};
