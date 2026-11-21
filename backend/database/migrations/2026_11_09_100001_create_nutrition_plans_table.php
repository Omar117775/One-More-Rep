<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Nutrition plans (M7). A coach plan carries coach_id and relationship_id; the composite FK
 * (relationship_id, coach_id, trainee_id) makes a mismatched coach or trainee impossible. Trainee and
 * ai plans carry neither. Soft deletes keep history. All CHECKs are NULL-safe (`col IN/BETWEEN` alone
 * passes on NULL). See docs/architecture/NUTRITION.md.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('nutrition_plans', function (Blueprint $table) {
            $table->id();
            $table->foreignId('trainee_id')->constrained('users')->restrictOnDelete();
            $table->string('source', 16);
            $table->foreignId('coach_id')->nullable()->constrained('users')->restrictOnDelete();
            $table->unsignedBigInteger('relationship_id')->nullable();
            $table->string('title', 120);
            $table->text('notes')->nullable();
            $table->boolean('is_active')->default(true);
            $table->date('starts_on')->nullable();
            $table->date('ends_on')->nullable();
            $table->timestamps();
            $table->softDeletes();
            $table->foreignId('deleted_by')->nullable()->constrained('users')->nullOnDelete();

            // MATCH SIMPLE: not evaluated while relationship_id is NULL (trainee/ai plans).
            $table->foreign(['relationship_id', 'coach_id', 'trainee_id'], 'nutrition_plans_relationship_composite_foreign')
                ->references(['id', 'coach_id', 'trainee_id'])->on('coach_trainee_relationships')->restrictOnDelete();

            $table->index(['trainee_id', 'deleted_at', 'is_active'], 'nutrition_plans_trainee_state_index');
            $table->index(['coach_id', 'trainee_id', 'deleted_at'], 'nutrition_plans_coach_trainee_index');
        });

        if (DB::getDriverName() !== 'pgsql') {
            return;
        }

        $checks = [
            'source_check' => "source IS NOT NULL AND source IN ('coach', 'trainee', 'ai')",
            'owner_check' => "source IS NOT NULL AND ((source = 'coach' AND coach_id IS NOT NULL AND relationship_id IS NOT NULL) OR (source IN ('trainee', 'ai') AND coach_id IS NULL AND relationship_id IS NULL))",
            'title_check' => 'title IS NOT NULL AND char_length(btrim(title)) > 0',
            'period_check' => 'starts_on IS NULL OR ends_on IS NULL OR ends_on >= starts_on',
            'deleted_by_check' => 'deleted_by IS NULL OR deleted_at IS NOT NULL',
        ];

        foreach ($checks as $name => $expression) {
            DB::statement("ALTER TABLE nutrition_plans ADD CONSTRAINT nutrition_plans_{$name} CHECK ({$expression})");
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('nutrition_plans') && DB::table('nutrition_plans')->exists()) {
            throw new RuntimeException('Refusing to drop nutrition_plans: it holds nutrition history. Export and remove deliberately (owner action) first.');
        }

        Schema::dropIfExists('nutrition_plans');
    }
};
