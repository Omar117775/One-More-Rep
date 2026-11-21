<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Drops coach_trainee_relationships_pending_primary_unique (audit M8), a leftover from the
 * one-coach-per-trainee model: with multi-coach (owner decision A) a trainee may have several pending
 * primary requests at once. Data is untouched. down() recreates it only if no trainee has more than one
 * pending primary request; otherwise it throws and changes nothing.
 */
return new class extends Migration
{
    private const NAME = 'coach_trainee_relationships_pending_primary_unique';

    public function up(): void
    {
        DB::statement('DROP INDEX IF EXISTS '.self::NAME);
    }

    public function down(): void
    {
        $multi = DB::table('coach_trainee_relationships')
            ->where('relationship_type', 'primary')
            ->where('status', 'pending')
            ->groupBy('trainee_id')
            ->havingRaw('COUNT(*) > 1')
            ->pluck('trainee_id');

        if ($multi->isNotEmpty()) {
            throw new RuntimeException(
                'Cannot restore the pending-primary unique index: '.$multi->count().' trainee(s) have more than one pending primary request. '
                .'Resolve the extra requests deliberately (admin action) before rolling back.'
            );
        }

        DB::statement('CREATE UNIQUE INDEX IF NOT EXISTS '.self::NAME." ON coach_trainee_relationships (trainee_id) WHERE relationship_type = 'primary' AND status = 'pending'");
    }
};
