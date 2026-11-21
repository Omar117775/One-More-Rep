<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * M7: append-only correction journal for logged sets (owner decision J). Every added, updated or removed set of
 * a session edit writes one row; rows of one edit share an edit_batch_id. `original_set_id` has no foreign key so
 * a removed set stays traceable. On PostgreSQL a trigger forbids UPDATE and DELETE (omr_forbid_modification(),
 * created with the receipts table). CHECKs tie change_type to the before/after nullability.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('workout_set_revisions', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('original_set_id');
            $table->foreignId('workout_session_id')->constrained('workout_sessions')->restrictOnDelete();
            $table->foreignId('trainee_id')->constrained('users')->restrictOnDelete();
            $table->foreignId('exercise_id')->constrained('exercises')->restrictOnDelete();
            $table->uuid('edit_batch_id');
            $table->string('change_type', 16);
            $table->json('before')->nullable();
            $table->json('after')->nullable();
            $table->string('reason', 500)->nullable();
            $table->foreignId('changed_by')->constrained('users')->restrictOnDelete();
            $table->timestamp('changed_at');

            $table->index('original_set_id', 'workout_set_revisions_set_index');
            $table->index(['workout_session_id', 'edit_batch_id'], 'workout_set_revisions_batch_index');
            $table->index(['trainee_id', 'exercise_id', 'changed_at'], 'workout_set_revisions_trainee_index');
        });

        if (DB::getDriverName() !== 'pgsql') {
            return;
        }

        DB::statement('ALTER TABLE workout_set_revisions ALTER COLUMN "before" TYPE jsonb USING "before"::jsonb');
        DB::statement('ALTER TABLE workout_set_revisions ALTER COLUMN "after" TYPE jsonb USING "after"::jsonb');

        $checks = [
            'change_type_check' => "change_type IS NOT NULL AND change_type IN ('added', 'updated', 'removed')",
            'payload_check' => "change_type IS NOT NULL AND ((change_type = 'added' AND \"before\" IS NULL AND \"after\" IS NOT NULL)
                OR (change_type = 'updated' AND \"before\" IS NOT NULL AND \"after\" IS NOT NULL)
                OR (change_type = 'removed' AND \"before\" IS NOT NULL AND \"after\" IS NULL))",
            'reason_check' => 'reason IS NULL OR char_length(reason) <= 500',
        ];

        foreach ($checks as $name => $expression) {
            DB::statement("ALTER TABLE workout_set_revisions ADD CONSTRAINT workout_set_revisions_{$name} CHECK ({$expression})");
        }

        DB::statement('CREATE TRIGGER workout_set_revisions_immutable BEFORE UPDATE OR DELETE ON workout_set_revisions FOR EACH ROW EXECUTE FUNCTION omr_forbid_modification()');
    }

    public function down(): void
    {
        if (Schema::hasTable('workout_set_revisions') && DB::table('workout_set_revisions')->exists()) {
            throw new RuntimeException('Refusing to drop workout_set_revisions: it is an append-only audit journal.');
        }

        Schema::dropIfExists('workout_set_revisions');
    }
};
