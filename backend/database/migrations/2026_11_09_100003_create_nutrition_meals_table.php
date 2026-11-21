<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('nutrition_meals', function (Blueprint $table) {
            $table->id();
            $table->foreignId('nutrition_plan_day_id')->constrained('nutrition_plan_days')->restrictOnDelete();
            $table->string('name', 100);
            $table->time('meal_time')->nullable();
            $table->unsignedSmallInteger('sort_order');
            $table->text('notes')->nullable();
            $table->timestamps();
            $table->softDeletes();
            $table->foreignId('deleted_by')->nullable()->constrained('users')->nullOnDelete();

            $table->index(['nutrition_plan_day_id', 'deleted_at'], 'nutrition_meals_day_deleted_index');
        });

        DB::statement('CREATE UNIQUE INDEX nutrition_meals_active_sort_unique ON nutrition_meals (nutrition_plan_day_id, sort_order) WHERE deleted_at IS NULL');

        if (DB::getDriverName() !== 'pgsql') {
            return;
        }

        $checks = [
            'name_check' => 'name IS NOT NULL AND char_length(btrim(name)) > 0',
            'sort_check' => 'sort_order IS NOT NULL AND sort_order BETWEEN 0 AND 50',
            'deleted_by_check' => 'deleted_by IS NULL OR deleted_at IS NOT NULL',
        ];

        foreach ($checks as $name => $expression) {
            DB::statement("ALTER TABLE nutrition_meals ADD CONSTRAINT nutrition_meals_{$name} CHECK ({$expression})");
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('nutrition_meals') && DB::table('nutrition_meals')->exists()) {
            throw new RuntimeException('Refusing to drop nutrition_meals: it holds nutrition history. Export and remove deliberately (owner action) first.');
        }

        Schema::dropIfExists('nutrition_meals');
    }
};
