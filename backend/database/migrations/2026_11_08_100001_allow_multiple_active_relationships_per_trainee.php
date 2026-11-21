<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Multi-coach (owner decision 2026-11-02): a trainee may have several active coaches at once.
 * Drops the two partial uniques that forced one active coach per trainee, keeps (coach, trainee)
 * unique among active rows, and adds UNIQUE (id, coach_id, trainee_id) as a composite FK target.
 * No data is touched. See docs/architecture/MULTI_COACH_ENTITLEMENTS.md.
 */
return new class extends Migration
{
    private const ONE_ACTIVE = 'coach_trainee_relationships_one_active_per_trainee';

    private const ACTIVE_PRIMARY = 'coach_trainee_relationships_active_primary_unique';

    private const ACTIVE_PAIR = 'coach_trainee_relationships_active_pair_unique';

    private const COMPOSITE = 'coach_trainee_relationships_id_coach_trainee_unique';

    public function up(): void
    {
        $this->assertSupportedDriver();

        DB::statement('DROP INDEX IF EXISTS '.self::ONE_ACTIVE);
        DB::statement('DROP INDEX IF EXISTS '.self::ACTIVE_PRIMARY);
        DB::statement('CREATE UNIQUE INDEX IF NOT EXISTS '.self::ACTIVE_PAIR.' ON coach_trainee_relationships (coach_id, trainee_id) WHERE status = \'active\'');
        DB::statement('CREATE UNIQUE INDEX IF NOT EXISTS '.self::COMPOSITE.' ON coach_trainee_relationships (id, coach_id, trainee_id)');
    }

    public function down(): void
    {
        $this->assertSupportedDriver();

        $multi = DB::table('coach_trainee_relationships')
            ->where('status', 'active')
            ->groupBy('trainee_id')
            ->havingRaw('COUNT(*) > 1')
            ->pluck('trainee_id');

        if ($multi->isNotEmpty()) {
            throw new RuntimeException(
                'Cannot restore the one-active-coach-per-trainee indexes: '.$multi->count().' trainee(s) have more than one active coach. '
                .'End the extra relationships deliberately (admin action) before rolling back.'
            );
        }

        DB::statement('DROP INDEX IF EXISTS '.self::COMPOSITE);
        DB::statement('CREATE UNIQUE INDEX IF NOT EXISTS '.self::ONE_ACTIVE.' ON coach_trainee_relationships (trainee_id) WHERE status = \'active\'');
        DB::statement('CREATE UNIQUE INDEX IF NOT EXISTS '.self::ACTIVE_PRIMARY.' ON coach_trainee_relationships (trainee_id) WHERE relationship_type = \'primary\' AND status = \'active\'');
    }

    private function assertSupportedDriver(): void
    {
        if (! in_array(DB::getDriverName(), ['pgsql', 'sqlite'], true)) {
            throw new RuntimeException('Unsupported database driver: '.DB::getDriverName().'. Only pgsql and sqlite are supported.');
        }
    }
};
