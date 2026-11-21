<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * M5: coach-specific price override of a global service plan (owner decision I). Append-only: changing a price
 * inserts a new row and stamps the previous one as deactivated; at most one active row per (plan, coach). The
 * currency is always the plan's. `is_available = false` means the plan cannot be bought for that coach.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('coach_plan_prices', function (Blueprint $table) {
            $table->id();
            $table->foreignId('plan_id')->constrained('subscription_plans')->restrictOnDelete();
            $table->foreignId('coach_id')->constrained('users')->restrictOnDelete();
            $table->unsignedBigInteger('price_minor');
            $table->boolean('is_available')->default(true);
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->string('reason', 500)->nullable();
            $table->timestamp('deactivated_at')->nullable();
            $table->foreignId('deactivated_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestamps();

            $table->index(['coach_id', 'plan_id'], 'coach_plan_prices_lookup_index');
        });

        DB::statement('CREATE UNIQUE INDEX coach_plan_prices_one_active ON coach_plan_prices (plan_id, coach_id) WHERE deactivated_at IS NULL');

        if (DB::getDriverName() !== 'pgsql') {
            return;
        }

        $checks = [
            'price_check' => 'price_minor IS NOT NULL AND price_minor >= 0',
            'available_check' => 'is_available IS NOT NULL',
            'deactivated_check' => '(deactivated_at IS NULL) = (deactivated_by IS NULL)',
            'reason_check' => 'reason IS NULL OR char_length(reason) <= 500',
        ];

        foreach ($checks as $name => $expression) {
            DB::statement("ALTER TABLE coach_plan_prices ADD CONSTRAINT coach_plan_prices_{$name} CHECK ({$expression})");
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('coach_plan_prices') && DB::table('coach_plan_prices')->exists()) {
            throw new RuntimeException('Refusing to drop coach_plan_prices: it holds price history.');
        }

        Schema::dropIfExists('coach_plan_prices');
    }
};
