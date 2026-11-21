<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Alias review workflow. Existing (admin-created) aliases are reviewed by definition: status 'approved', source 'admin'.
 * Aliases imported from the curated list start 'pending' and never drive an automatic match until an admin approves them.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('food_aliases', function (Blueprint $table) {
            $table->string('status', 16)->default('approved')->after('locale');
            $table->string('source', 24)->default('admin')->after('status');
            $table->string('source_note', 500)->nullable()->after('source');
            $table->foreignId('reviewed_by')->nullable()->after('created_by')->constrained('users')->restrictOnDelete();
            $table->timestamp('reviewed_at')->nullable()->after('reviewed_by');

            $table->index('status', 'food_aliases_status_index');
        });

        if (DB::getDriverName() !== 'pgsql') {
            return;
        }

        foreach ([
            'status_check' => "status IS NOT NULL AND status IN ('pending', 'approved')",
            'source_check' => "source IS NOT NULL AND source IN ('admin', 'curated_list')",
            'curated_note_check' => "source IS NULL OR source <> 'curated_list' OR (source_note IS NOT NULL AND char_length(btrim(source_note)) > 0)",
            'approved_review_check' => "status IS NULL OR status <> 'approved' OR reviewed_at IS NOT NULL OR source = 'admin'",
            'review_pair_check' => '(reviewed_by IS NULL) = (reviewed_at IS NULL)',
        ] as $name => $expression) {
            DB::statement("ALTER TABLE food_aliases ADD CONSTRAINT food_aliases_{$name} CHECK ({$expression})");
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('food_aliases') && Schema::hasColumn('food_aliases', 'status')
            && DB::table('food_aliases')->where(fn ($q) => $q->where('status', 'pending')->orWhere('source', 'curated_list'))->exists()) {
            throw new RuntimeException('Refusing to drop the alias review columns: pending or curated aliases exist.');
        }

        if (DB::getDriverName() === 'pgsql') {
            foreach (['status_check', 'source_check', 'curated_note_check', 'approved_review_check', 'review_pair_check'] as $name) {
                DB::statement("ALTER TABLE food_aliases DROP CONSTRAINT IF EXISTS food_aliases_{$name}");
            }
        }

        Schema::table('food_aliases', function (Blueprint $table) {
            $table->dropForeign(['reviewed_by']);
            $table->dropIndex('food_aliases_status_index');
            $table->dropColumn(['status', 'source', 'source_note', 'reviewed_by', 'reviewed_at']);
        });
    }
};
