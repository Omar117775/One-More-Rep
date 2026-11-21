<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const COLUMNS = [
        'description', 'primary_muscles', 'secondary_muscles', 'difficulty', 'common_mistakes',
        'safety_notes', 'image_path', 'image_credit', 'video_url',
        'content_reviewed_by', 'content_reviewed_at',
    ];

    /**
     * Additive exercise detail metadata. Everything is nullable except content_status, which
     * defaults to draft so bulk- or AI-authored text is never shown as expert-reviewed.
     */
    public function up(): void
    {
        Schema::table('exercises', function (Blueprint $table) {
            $table->text('description')->nullable();
            $table->json('primary_muscles')->nullable();
            $table->json('secondary_muscles')->nullable();
            $table->string('difficulty', 16)->nullable();
            $table->json('common_mistakes')->nullable();
            $table->json('safety_notes')->nullable();
            $table->string('image_path', 255)->nullable();
            $table->string('image_credit', 255)->nullable();
            $table->string('video_url', 255)->nullable();
            $table->string('content_status', 16)->default('draft');
            $table->foreignId('content_reviewed_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestamp('content_reviewed_at')->nullable();

            $table->index('difficulty');
            $table->index('content_status');
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement("ALTER TABLE exercises ADD CONSTRAINT exercises_difficulty_check CHECK (difficulty IS NULL OR difficulty IN ('beginner', 'intermediate', 'advanced'))");
            DB::statement("ALTER TABLE exercises ADD CONSTRAINT exercises_content_status_check CHECK (content_status IN ('draft', 'reviewed'))");
            DB::statement("ALTER TABLE exercises ADD CONSTRAINT exercises_video_url_https_check CHECK (video_url IS NULL OR video_url LIKE 'https://%')");
            DB::statement("ALTER TABLE exercises ADD CONSTRAINT exercises_primary_muscles_array_check CHECK (primary_muscles IS NULL OR json_typeof(primary_muscles) = 'array')");
            DB::statement("ALTER TABLE exercises ADD CONSTRAINT exercises_secondary_muscles_array_check CHECK (secondary_muscles IS NULL OR json_typeof(secondary_muscles) = 'array')");
            DB::statement("ALTER TABLE exercises ADD CONSTRAINT exercises_common_mistakes_array_check CHECK (common_mistakes IS NULL OR json_typeof(common_mistakes) = 'array')");
            DB::statement("ALTER TABLE exercises ADD CONSTRAINT exercises_safety_notes_array_check CHECK (safety_notes IS NULL OR json_typeof(safety_notes) = 'array')");
            DB::statement("ALTER TABLE exercises ADD CONSTRAINT exercises_reviewed_has_reviewer_check CHECK (content_status = 'draft' OR (content_reviewed_by IS NOT NULL AND content_reviewed_at IS NOT NULL))");
        }
    }

    public function down(): void
    {
        $query = DB::table('exercises')->where('content_status', '<>', 'draft');
        foreach (self::COLUMNS as $column) {
            $query->orWhereNotNull($column);
        }

        if (Schema::hasColumn('exercises', 'content_status') && $query->exists()) {
            throw new RuntimeException('Refusing to drop exercise detail columns: they contain data.');
        }

        if (DB::getDriverName() === 'pgsql') {
            foreach ([
                'exercises_difficulty_check', 'exercises_content_status_check', 'exercises_video_url_https_check',
                'exercises_primary_muscles_array_check', 'exercises_secondary_muscles_array_check',
                'exercises_common_mistakes_array_check', 'exercises_safety_notes_array_check',
                'exercises_reviewed_has_reviewer_check',
            ] as $constraint) {
                DB::statement("ALTER TABLE exercises DROP CONSTRAINT IF EXISTS {$constraint}");
            }
        }

        Schema::table('exercises', function (Blueprint $table) {
            $table->dropForeign(['content_reviewed_by']);
            $table->dropIndex(['difficulty']);
            $table->dropIndex(['content_status']);
            $table->dropColumn([...self::COLUMNS, 'content_status']);
        });
    }
};
