<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Super-admin managed plans (PRODUCT_DECISIONS_R1 #8). Each plan targets exactly one account type.
     * Plans are never deleted: deactivate instead. name_normalized (lowercased, trimmed) makes the
     * per-account-type name uniqueness portable to SQLite.
     */
    public function up(): void
    {
        Schema::create('subscription_plans', function (Blueprint $table) {
            $table->id();
            $table->string('name', 120);
            $table->string('name_normalized', 120);
            $table->text('description')->nullable();
            $table->string('account_type', 16);
            $table->string('duration_unit', 8);
            $table->unsignedInteger('duration_value');
            $table->bigInteger('price_minor');
            $table->char('currency', 3)->default('EGP');
            $table->boolean('is_active')->default(true);
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestamps();

            $table->index(['account_type', 'is_active'], 'subscription_plans_type_active_index');
            $table->unique(['account_type', 'name_normalized'], 'subscription_plans_type_name_unique');
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement("ALTER TABLE subscription_plans ADD CONSTRAINT subscription_plans_account_type_check CHECK (account_type IN ('coach', 'trainee'))");
            DB::statement("ALTER TABLE subscription_plans ADD CONSTRAINT subscription_plans_duration_check CHECK ((duration_unit = 'days' AND duration_value BETWEEN 1 AND 3650) OR (duration_unit = 'months' AND duration_value BETWEEN 1 AND 120) OR (duration_unit = 'years' AND duration_value BETWEEN 1 AND 10))");
            DB::statement('ALTER TABLE subscription_plans ADD CONSTRAINT subscription_plans_price_check CHECK (price_minor >= 0)');
            DB::statement("ALTER TABLE subscription_plans ADD CONSTRAINT subscription_plans_currency_check CHECK (currency ~ '^[A-Z]{3}$')");
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('subscription_plans') && DB::table('subscription_plans')->exists()) {
            throw new RuntimeException('Refusing to drop subscription_plans: it contains rows.');
        }

        Schema::dropIfExists('subscription_plans');
    }
};
