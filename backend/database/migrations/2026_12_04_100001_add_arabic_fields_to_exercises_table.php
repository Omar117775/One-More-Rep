<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const EXERCISE_COLUMNS = [
        'name_ar', 'name_ar_normalized', 'description_ar', 'instructions_ar', 'common_mistakes_ar', 'safety_notes_ar',
        'content_ar_status', 'content_ar_reviewed_at', 'content_ar_reviewed_by',
    ];

    /**
     * Bilingual exercise library (docs/database/EXERCISE_LIBRARY_PLAN.md). Additive and nullable only, no backfill.
     * Arabic text has its OWN review state: an English review never marks unreviewed Arabic as reviewed, and an Arabic
     * import never pushes reviewed English back to draft. No unique index on the Arabic name (translations may collide;
     * the English unique index identifies the exercise). PostgreSQL: trigram search index and CHECK constraints.
     */
    public function up(): void
    {
        Schema::table('exercises', function (Blueprint $table) {
            $table->string('name_ar', 200)->nullable();
            $table->string('name_ar_normalized', 200)->nullable();
            $table->text('description_ar')->nullable();
            $table->text('instructions_ar')->nullable();
            $table->json('common_mistakes_ar')->nullable();
            $table->json('safety_notes_ar')->nullable();
            // null = no Arabic content yet; draft | reviewed
            $table->string('content_ar_status', 16)->nullable();
            $table->timestamp('content_ar_reviewed_at')->nullable();
            $table->foreignId('content_ar_reviewed_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->index('name_ar_normalized', 'exercises_name_ar_normalized_index');
            $table->index('content_ar_status', 'exercises_content_ar_status_index');
        });

        Schema::table('exercise_categories', function (Blueprint $table) {
            $table->string('name_ar', 120)->nullable();
        });

        if (DB::getDriverName() !== 'pgsql') {
            return;
        }

        DB::statement('CREATE EXTENSION IF NOT EXISTS pg_trgm');
        DB::statement('CREATE INDEX IF NOT EXISTS exercises_name_ar_trgm ON exercises USING gin (name_ar_normalized gin_trgm_ops)');
        DB::statement("ALTER TABLE exercises ADD CONSTRAINT exercises_content_ar_status_check CHECK (content_ar_status IS NULL OR content_ar_status IN ('draft', 'reviewed'))");
        DB::statement("ALTER TABLE exercises ADD CONSTRAINT exercises_ar_reviewed_has_reviewer_check CHECK (content_ar_status IS DISTINCT FROM 'reviewed' OR (content_ar_reviewed_by IS NOT NULL AND content_ar_reviewed_at IS NOT NULL))");
        DB::statement("ALTER TABLE exercises ADD CONSTRAINT exercises_common_mistakes_ar_array_check CHECK (common_mistakes_ar IS NULL OR json_typeof(common_mistakes_ar) = 'array')");
        DB::statement("ALTER TABLE exercises ADD CONSTRAINT exercises_safety_notes_ar_array_check CHECK (safety_notes_ar IS NULL OR json_typeof(safety_notes_ar) = 'array')");
    }

    public function down(): void
    {
        // Never lose Arabic content by rolling back.
        $hasArabic = Schema::hasColumn('exercises', 'name_ar') && DB::table('exercises')
            ->whereNotNull('name_ar')->orWhereNotNull('description_ar')->orWhereNotNull('instructions_ar')
            ->orWhereNotNull('content_ar_status')->exists();
        $hasCategoryArabic = Schema::hasColumn('exercise_categories', 'name_ar') && DB::table('exercise_categories')->whereNotNull('name_ar')->exists();
        if ($hasArabic || $hasCategoryArabic) {
            throw new RuntimeException('Refusing to drop Arabic exercise columns: they contain data.');
        }

        if (DB::getDriverName() === 'pgsql') {
            foreach (['exercises_content_ar_status_check', 'exercises_ar_reviewed_has_reviewer_check', 'exercises_common_mistakes_ar_array_check', 'exercises_safety_notes_ar_array_check'] as $constraint) {
                DB::statement("ALTER TABLE exercises DROP CONSTRAINT IF EXISTS {$constraint}");
            }
            DB::statement('DROP INDEX IF EXISTS exercises_name_ar_trgm');
        }

        Schema::table('exercise_categories', function (Blueprint $table) {
            $table->dropColumn('name_ar');
        });

        Schema::table('exercises', function (Blueprint $table) {
            $table->dropForeign(['content_ar_reviewed_by']);
            $table->dropIndex('exercises_name_ar_normalized_index');
            $table->dropIndex('exercises_content_ar_status_index');
            $table->dropColumn(self::EXERCISE_COLUMNS);
        });
    }
};
