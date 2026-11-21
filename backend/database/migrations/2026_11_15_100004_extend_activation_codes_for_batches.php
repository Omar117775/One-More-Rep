<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Plan-based batch codes (docs/architecture/PLAN_CODES.md, decision 4). Additive, plus two relaxations:
 * `user_id` (NULL until redemption; approved) and `expires_at` (NULL = never expires) drop their NOT NULL. The shape
 * CHECK keeps `payment` and `admin_issue` codes requiring both, so the old flows are exactly as strict as before.
 *
 * New: source `batch`, `batch_id` (FK on PostgreSQL), `code_encrypted` (Laravel-encrypted plaintext of an UNUSED
 * code so an admin can view/copy/export it; the CHECK makes a stored copy impossible once a code is redeemed or
 * revoked, the expiry sweep wipes it for expired codes). All CHECKs are NULL-safe.
 * SQLite: a column change rebuilds the table, so the raw partial indexes are recreated afterwards.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('activation_codes', function (Blueprint $table) {
            // Plain column: a constrained column would rebuild the table on SQLite (FK added with raw SQL on PostgreSQL).
            $table->unsignedBigInteger('batch_id')->nullable();
            $table->text('code_encrypted')->nullable();
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE activation_codes ALTER COLUMN user_id DROP NOT NULL');
            DB::statement('ALTER TABLE activation_codes ALTER COLUMN expires_at DROP NOT NULL');
            DB::statement('ALTER TABLE activation_codes ADD CONSTRAINT activation_codes_batch_id_foreign FOREIGN KEY (batch_id) REFERENCES activation_code_batches (id) ON DELETE RESTRICT');

            foreach (['source_check', 'shape_check', 'redeemed_target_check'] as $name) {
                DB::statement("ALTER TABLE activation_codes DROP CONSTRAINT IF EXISTS activation_codes_{$name}");
            }

            foreach ($this->checks() as $name => $expression) {
                DB::statement("ALTER TABLE activation_codes ADD CONSTRAINT activation_codes_{$name} CHECK ({$expression})");
            }
        } else {
            Schema::table('activation_codes', function (Blueprint $table) {
                $table->unsignedBigInteger('user_id')->nullable()->change();
                $table->timestamp('expires_at')->nullable()->change();
            });

            $this->recreatePartialIndexes();
        }

        DB::statement('CREATE INDEX activation_codes_batch_state_index ON activation_codes (batch_id, redeemed_at, revoked_at)');
        DB::statement('CREATE INDEX activation_codes_encrypted_expiry_index ON activation_codes (expires_at) WHERE code_encrypted IS NOT NULL');
    }

    /** @return array<string, string> */
    private function checks(): array
    {
        return [
            'source_check' => "source IS NOT NULL AND source IN ('payment', 'admin_issue', 'batch')",
            'shape_check' => "source IS NOT NULL AND (
                (source = 'payment' AND payment_id IS NOT NULL AND plan_id IS NOT NULL AND activation_request_id IS NULL AND user_id IS NOT NULL AND expires_at IS NOT NULL AND batch_id IS NULL)
                OR (source = 'admin_issue' AND payment_id IS NULL AND plan_id IS NULL AND note IS NOT NULL AND user_id IS NOT NULL AND expires_at IS NOT NULL AND batch_id IS NULL)
                OR (source = 'batch' AND payment_id IS NULL AND plan_id IS NOT NULL AND batch_id IS NOT NULL AND activation_request_id IS NULL AND ((redeemed_at IS NULL) = (user_id IS NULL))))",
            'redeemed_target_check' => "source IS NOT NULL AND (
                (source = 'payment' AND ((redeemed_at IS NULL) = (redeemed_subscription_id IS NULL AND redeemed_relationship_service_id IS NULL)))
                OR (source = 'admin_issue' AND redeemed_subscription_id IS NULL AND redeemed_relationship_service_id IS NULL)
                OR (source = 'batch' AND redeemed_relationship_service_id IS NULL AND (redeemed_subscription_id IS NULL OR redeemed_at IS NOT NULL)))",
            'encrypted_check' => "code_encrypted IS NULL OR (source = 'batch' AND redeemed_at IS NULL AND revoked_at IS NULL)",
        ];
    }

    private function recreatePartialIndexes(): void
    {
        DB::statement('DROP INDEX IF EXISTS activation_codes_one_live_per_payment');
        DB::statement('CREATE UNIQUE INDEX activation_codes_one_live_per_payment ON activation_codes (payment_id) WHERE revoked_at IS NULL');
        DB::statement('DROP INDEX IF EXISTS activation_codes_request_unique');
        DB::statement('CREATE UNIQUE INDEX activation_codes_request_unique ON activation_codes (activation_request_id) WHERE activation_request_id IS NOT NULL AND revoked_at IS NULL');
    }

    public function down(): void
    {
        if (DB::table('activation_codes')->where('source', 'batch')->exists()) {
            throw new RuntimeException('Refusing to revert activation_codes: batch codes exist.');
        }

        DB::statement('DROP INDEX IF EXISTS activation_codes_encrypted_expiry_index');
        DB::statement('DROP INDEX IF EXISTS activation_codes_batch_state_index');

        if (DB::getDriverName() === 'pgsql') {
            foreach (['encrypted_check', 'redeemed_target_check', 'shape_check', 'source_check'] as $name) {
                DB::statement("ALTER TABLE activation_codes DROP CONSTRAINT IF EXISTS activation_codes_{$name}");
            }

            DB::statement('ALTER TABLE activation_codes DROP CONSTRAINT IF EXISTS activation_codes_batch_id_foreign');
            DB::statement('ALTER TABLE activation_codes ALTER COLUMN user_id SET NOT NULL');
            DB::statement('ALTER TABLE activation_codes ALTER COLUMN expires_at SET NOT NULL');
            DB::statement("ALTER TABLE activation_codes ADD CONSTRAINT activation_codes_source_check CHECK (source IS NOT NULL AND source IN ('payment', 'admin_issue'))");
            DB::statement("ALTER TABLE activation_codes ADD CONSTRAINT activation_codes_shape_check CHECK (source IS NOT NULL AND ((source = 'payment' AND payment_id IS NOT NULL AND plan_id IS NOT NULL AND activation_request_id IS NULL)
                OR (source = 'admin_issue' AND payment_id IS NULL AND plan_id IS NULL AND note IS NOT NULL)))");
            DB::statement("ALTER TABLE activation_codes ADD CONSTRAINT activation_codes_redeemed_target_check CHECK (source IS NOT NULL AND ((source = 'payment' AND ((redeemed_at IS NULL) = (redeemed_subscription_id IS NULL AND redeemed_relationship_service_id IS NULL)))
                OR (source = 'admin_issue' AND redeemed_subscription_id IS NULL AND redeemed_relationship_service_id IS NULL)))");
        } else {
            Schema::table('activation_codes', function (Blueprint $table) {
                $table->unsignedBigInteger('user_id')->nullable(false)->change();
                $table->timestamp('expires_at')->nullable(false)->change();
            });

            $this->recreatePartialIndexes();
        }

        Schema::table('activation_codes', function (Blueprint $table) {
            $table->dropColumn(['batch_id', 'code_encrypted']);
        });
    }
};
