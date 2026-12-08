<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The trainee day checklist: one row per (user, plan meal, day) saying the meal was eaten or skipped. The meal name
 * and time are SNAPSHOTS so later plan edits never rewrite history. Eaten meals also create food_log_entries (linked
 * by food_log_entries.nutrition_meal_log_id). `client_entry_id` makes retries idempotent.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('nutrition_meal_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->restrictOnDelete();
            $table->foreignId('nutrition_meal_id')->constrained('nutrition_meals')->restrictOnDelete();
            $table->foreignId('nutrition_plan_id')->nullable()->constrained('nutrition_plans')->restrictOnDelete();
            $table->date('logged_on');
            $table->string('status', 8);
            $table->string('meal_name_snapshot', 200);
            $table->time('meal_time_snapshot')->nullable();
            $table->uuid('client_entry_id')->nullable();
            $table->timestamps();
            $table->softDeletes();

            $table->index(['user_id', 'logged_on'], 'nutrition_meal_logs_user_date_index');
            $table->index('nutrition_meal_id', 'nutrition_meal_logs_meal_index');
        });

        DB::statement('CREATE UNIQUE INDEX nutrition_meal_logs_user_meal_date_unique ON nutrition_meal_logs (user_id, nutrition_meal_id, logged_on) WHERE deleted_at IS NULL');
        DB::statement('CREATE UNIQUE INDEX nutrition_meal_logs_user_client_id_unique ON nutrition_meal_logs (user_id, client_entry_id) WHERE client_entry_id IS NOT NULL AND deleted_at IS NULL');

        if (DB::getDriverName() !== 'pgsql') {
            return;
        }

        $checks = [
            'status_check' => "status IS NOT NULL AND status IN ('eaten', 'skipped')",
            'name_check' => 'meal_name_snapshot IS NOT NULL AND char_length(btrim(meal_name_snapshot)) > 0',
        ];

        foreach ($checks as $name => $expression) {
            DB::statement("ALTER TABLE nutrition_meal_logs ADD CONSTRAINT nutrition_meal_logs_{$name} CHECK ({$expression})");
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('nutrition_meal_logs') && DB::table('nutrition_meal_logs')->exists()) {
            throw new RuntimeException('Refusing to drop nutrition_meal_logs: the table holds rows.');
        }

        Schema::dropIfExists('nutrition_meal_logs');
    }
};
