<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Service entitlements (workout / nutrition) attached to one coach relationship and period.
 * Access is computed from dates; rows are never deleted, revoking sets the revoke fields.
 * CHECKs are NULL-safe: `col BETWEEN/IN ...` alone passes on NULL, so NOT NULL is asserted explicitly.
 * See docs/architecture/MULTI_COACH_ENTITLEMENTS.md.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('relationship_services', function (Blueprint $table) {
            $table->id();
            $table->foreignId('relationship_id')->constrained('coach_trainee_relationships')->restrictOnDelete();
            $table->string('service', 16);
            $table->timestamp('starts_at');
            $table->timestamp('ends_at')->nullable();
            $table->string('source', 24);
            $table->foreignId('payment_id')->nullable()->constrained('payments')->restrictOnDelete();
            $table->foreignId('plan_id')->nullable()->constrained('subscription_plans')->restrictOnDelete();
            $table->foreignId('granted_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->text('grant_reason')->nullable();
            $table->timestamp('revoked_at')->nullable();
            $table->foreignId('revoked_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->text('revoke_reason')->nullable();
            $table->timestamps();

            $table->index(['relationship_id', 'service'], 'relationship_services_relationship_service_index');
        });

        DB::statement('CREATE UNIQUE INDEX relationship_services_one_open_ended ON relationship_services (relationship_id, service) WHERE revoked_at IS NULL AND ends_at IS NULL');
        DB::statement('CREATE UNIQUE INDEX relationship_services_payment_unique ON relationship_services (payment_id) WHERE payment_id IS NOT NULL');

        if (DB::getDriverName() !== 'pgsql') {
            return;
        }

        $checks = [
            'service_check' => "service IS NOT NULL AND service IN ('workout', 'nutrition')",
            'source_check' => "source IS NOT NULL AND source IN ('admin_grant', 'grandfather', 'payment_approval', 'activation_code')",
            'period_check' => 'starts_at IS NOT NULL AND (ends_at IS NULL OR ends_at > starts_at)',
            'grant_check' => "source NOT IN ('admin_grant', 'grandfather') OR (granted_by IS NOT NULL AND grant_reason IS NOT NULL AND payment_id IS NULL)",
            'purchase_check' => "source NOT IN ('payment_approval', 'activation_code') OR payment_id IS NOT NULL",
            'revoke_check' => '(revoked_at IS NULL AND revoked_by IS NULL AND revoke_reason IS NULL) OR (revoked_at IS NOT NULL AND revoked_by IS NOT NULL AND revoke_reason IS NOT NULL)',
        ];

        foreach ($checks as $name => $expression) {
            DB::statement("ALTER TABLE relationship_services ADD CONSTRAINT relationship_services_{$name} CHECK ({$expression})");
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('relationship_services') && DB::table('relationship_services')->exists()) {
            throw new RuntimeException('Refusing to drop relationship_services: it holds entitlement history. Export and remove deliberately (owner action) first.');
        }

        Schema::dropIfExists('relationship_services');
    }
};
