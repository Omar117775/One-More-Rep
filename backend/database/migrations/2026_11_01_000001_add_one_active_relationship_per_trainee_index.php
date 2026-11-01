<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    private const INDEX = 'coach_trainee_relationships_one_active_per_trainee';

    public function up(): void
    {
        if (! in_array(DB::getDriverName(), ['pgsql', 'sqlite'], true)) {
            throw new RuntimeException('Unsupported database driver for the partial unique index: '.DB::getDriverName().'. Only pgsql and sqlite are supported.');
        }

        $duplicates = DB::table('coach_trainee_relationships')
            ->where('status', 'active')
            ->groupBy('trainee_id')
            ->havingRaw('COUNT(*) > 1')
            ->pluck('trainee_id');

        if ($duplicates->isNotEmpty()) {
            throw new RuntimeException(
                'Cannot add the one-active-coach-per-trainee index: '.$duplicates->count().' trainee(s) have multiple active relationships. '
                .'Run `php artisan relationships:resolve-active-duplicates --apply` first, then re-run this migration.'
            );
        }

        DB::statement('CREATE UNIQUE INDEX IF NOT EXISTS '.self::INDEX.' ON coach_trainee_relationships (trainee_id) WHERE status = \'active\'');
    }

    public function down(): void
    {
        DB::statement('DROP INDEX IF EXISTS '.self::INDEX);
    }
};
