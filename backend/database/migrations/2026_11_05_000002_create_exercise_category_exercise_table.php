<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Exercise <-> category links. Restrictive FKs: neither side can be deleted while linked.
     */
    public function up(): void
    {
        Schema::create('exercise_category_exercise', function (Blueprint $table) {
            $table->id();
            $table->foreignId('exercise_id')->constrained('exercises')->restrictOnDelete();
            $table->foreignId('exercise_category_id')->constrained('exercise_categories')->restrictOnDelete();
            $table->timestamps();

            $table->unique(['exercise_id', 'exercise_category_id'], 'exercise_category_exercise_pair_unique');
            $table->index('exercise_category_id');
        });
    }

    public function down(): void
    {
        if (Schema::hasTable('exercise_category_exercise') && DB::table('exercise_category_exercise')->exists()) {
            throw new RuntimeException('Refusing to drop exercise_category_exercise: it contains rows.');
        }

        Schema::dropIfExists('exercise_category_exercise');
    }
};
