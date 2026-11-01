<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Subscriptions carry an immutable snapshot of the plan they were created from, so editing or
     * deactivating a plan never changes an existing subscription. Access is computed from
     * starts_at/ends_at (UTC); status is a maintained label. payment_id has no FK yet (M5 adds it).
     */
    public function up(): void
    {
        Schema::create('subscriptions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->restrictOnDelete();
            $table->string('account_type', 16);
            $table->foreignId('plan_id')->nullable()->constrained('subscription_plans')->restrictOnDelete();

            // Plan snapshot.
            $table->string('plan_name', 120);
            $table->string('plan_account_type', 16);
            $table->string('duration_unit', 8);
            $table->unsignedInteger('duration_value');
            $table->bigInteger('price_minor');
            $table->char('currency', 3);

            $table->string('status', 12);
            $table->timestamp('starts_at');
            $table->timestamp('ends_at');
            $table->string('source', 20);
            $table->unsignedBigInteger('payment_id')->nullable();
            $table->foreignId('granted_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->text('grant_reason')->nullable();
            $table->timestamp('canceled_at')->nullable();
            $table->foreignId('canceled_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->text('cancel_reason')->nullable();
            $table->timestamps();

            $table->index(['user_id', 'status'], 'subscriptions_user_status_index');
        });

        DB::statement("CREATE INDEX subscriptions_active_ends_index ON subscriptions (ends_at) WHERE status = 'active'");
        DB::statement("CREATE INDEX subscriptions_scheduled_starts_index ON subscriptions (starts_at) WHERE status = 'scheduled'");
        DB::statement("CREATE UNIQUE INDEX subscriptions_one_active_per_user ON subscriptions (user_id) WHERE status = 'active'");
        DB::statement("CREATE UNIQUE INDEX subscriptions_user_start_unique ON subscriptions (user_id, starts_at) WHERE status IN ('scheduled', 'active')");

        if (DB::getDriverName() === 'pgsql') {
            DB::statement("ALTER TABLE subscriptions ADD CONSTRAINT subscriptions_account_type_check CHECK (account_type IN ('coach', 'trainee'))");
            DB::statement("ALTER TABLE subscriptions ADD CONSTRAINT subscriptions_status_check CHECK (status IN ('scheduled', 'active', 'expired', 'canceled'))");
            DB::statement("ALTER TABLE subscriptions ADD CONSTRAINT subscriptions_source_check CHECK (source IN ('payment_approval', 'activation_code', 'admin_grant'))");
            DB::statement("ALTER TABLE subscriptions ADD CONSTRAINT subscriptions_duration_unit_check CHECK (duration_unit IN ('days', 'months', 'years'))");
            DB::statement('ALTER TABLE subscriptions ADD CONSTRAINT subscriptions_period_check CHECK (ends_at > starts_at)');
            DB::statement("ALTER TABLE subscriptions ADD CONSTRAINT subscriptions_admin_grant_check CHECK (source <> 'admin_grant' OR (granted_by IS NOT NULL AND grant_reason IS NOT NULL))");
            DB::statement("ALTER TABLE subscriptions ADD CONSTRAINT subscriptions_canceled_check CHECK (status <> 'canceled' OR (canceled_at IS NOT NULL AND canceled_by IS NOT NULL AND cancel_reason IS NOT NULL))");
            DB::statement('ALTER TABLE subscriptions ADD CONSTRAINT subscriptions_snapshot_type_check CHECK (plan_account_type = account_type)');
            DB::statement('ALTER TABLE subscriptions ADD CONSTRAINT subscriptions_price_check CHECK (price_minor >= 0 AND duration_value >= 1)');
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('subscriptions') && DB::table('subscriptions')->exists()) {
            throw new RuntimeException('Refusing to drop subscriptions: it contains rows.');
        }

        Schema::dropIfExists('subscriptions');
    }
};
