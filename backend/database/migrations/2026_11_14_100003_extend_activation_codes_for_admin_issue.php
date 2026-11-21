<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * M3: admin-issued, multi-item activation codes. A code is either `payment` (issued on payment approval, exactly
 * as before) or `admin_issue` (no payment/plan on the header; its redemption targets live on
 * activation_code_items, M4). payment_id and plan_id become nullable. All CHECKs are NULL-safe.
 *
 * The redeemed-target CHECK is replaced by a v2 whose payment branch is identical to the old one.
 * SQLite: a column change rebuilds the table, so the partial unique indexes are recreated afterwards.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('activation_codes', function (Blueprint $table) {
            $table->string('source', 16)->default('payment');
            $table->string('note', 500)->nullable();
            // Plain column: a constrained column would rebuild the table on SQLite (FK added with raw SQL on PostgreSQL).
            $table->unsignedBigInteger('activation_request_id')->nullable();
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE activation_codes ALTER COLUMN payment_id DROP NOT NULL');
            DB::statement('ALTER TABLE activation_codes ALTER COLUMN plan_id DROP NOT NULL');
            DB::statement('ALTER TABLE activation_codes ADD CONSTRAINT activation_codes_activation_request_id_foreign FOREIGN KEY (activation_request_id) REFERENCES activation_requests (id) ON DELETE RESTRICT');
            DB::statement('ALTER TABLE activation_codes DROP CONSTRAINT IF EXISTS activation_codes_redeemed_target_check');

            $checks = [
                'source_check' => "source IS NOT NULL AND source IN ('payment', 'admin_issue')",
                'shape_check' => "source IS NOT NULL AND ((source = 'payment' AND payment_id IS NOT NULL AND plan_id IS NOT NULL AND activation_request_id IS NULL)
                    OR (source = 'admin_issue' AND payment_id IS NULL AND plan_id IS NULL AND note IS NOT NULL))",
                'redeemed_target_check' => "source IS NOT NULL AND ((source = 'payment' AND ((redeemed_at IS NULL) = (redeemed_subscription_id IS NULL AND redeemed_relationship_service_id IS NULL)))
                    OR (source = 'admin_issue' AND redeemed_subscription_id IS NULL AND redeemed_relationship_service_id IS NULL))",
                'note_check' => 'note IS NULL OR char_length(note) <= 500',
            ];

            foreach ($checks as $name => $expression) {
                DB::statement("ALTER TABLE activation_codes ADD CONSTRAINT activation_codes_{$name} CHECK ({$expression})");
            }

            DB::statement('CREATE UNIQUE INDEX IF NOT EXISTS activation_codes_request_unique ON activation_codes (activation_request_id) WHERE activation_request_id IS NOT NULL AND revoked_at IS NULL');

            return;
        }

        Schema::table('activation_codes', function (Blueprint $table) {
            $table->unsignedBigInteger('payment_id')->nullable()->change();
            $table->unsignedBigInteger('plan_id')->nullable()->change();
        });

        // The rebuild above may drop the raw partial unique index; recreate it.
        DB::statement('DROP INDEX IF EXISTS activation_codes_one_live_per_payment');
        DB::statement('CREATE UNIQUE INDEX activation_codes_one_live_per_payment ON activation_codes (payment_id) WHERE revoked_at IS NULL');
        DB::statement('CREATE UNIQUE INDEX IF NOT EXISTS activation_codes_request_unique ON activation_codes (activation_request_id) WHERE activation_request_id IS NOT NULL AND revoked_at IS NULL');
    }

    public function down(): void
    {
        if (DB::table('activation_codes')->where('source', 'admin_issue')->exists()) {
            throw new RuntimeException('Refusing to revert activation_codes: admin-issued codes exist.');
        }

        DB::statement('DROP INDEX IF EXISTS activation_codes_request_unique');

        if (DB::getDriverName() === 'pgsql') {
            foreach (['note_check', 'redeemed_target_check', 'shape_check', 'source_check'] as $name) {
                DB::statement("ALTER TABLE activation_codes DROP CONSTRAINT IF EXISTS activation_codes_{$name}");
            }
            DB::statement('ALTER TABLE activation_codes DROP CONSTRAINT IF EXISTS activation_codes_activation_request_id_foreign');
            DB::statement('ALTER TABLE activation_codes ADD CONSTRAINT activation_codes_redeemed_target_check CHECK ((redeemed_at IS NULL) = (redeemed_subscription_id IS NULL AND redeemed_relationship_service_id IS NULL))');
            DB::statement('ALTER TABLE activation_codes ALTER COLUMN payment_id SET NOT NULL');
            DB::statement('ALTER TABLE activation_codes ALTER COLUMN plan_id SET NOT NULL');
        }

        Schema::table('activation_codes', function (Blueprint $table) {
            $table->dropColumn(['source', 'note', 'activation_request_id']);
        });
    }
};
