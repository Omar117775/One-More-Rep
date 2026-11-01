<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\BodyMeasurement;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use RuntimeException;
use Tests\Concerns\CreatesTrainingData;
use Tests\Concerns\CreatesUsers;

class ResolveDuplicateActiveRelationshipsTest extends FeatureTestCase
{
    use CreatesTrainingData;
    use CreatesUsers;

    private const COMMAND = 'relationships:resolve-active-duplicates';

    private const NEW_INDEX = 'coach_trainee_relationships_one_active_per_trainee';

    private function dropActiveIndexes(): void
    {
        foreach ([self::NEW_INDEX, 'coach_trainee_relationships_active_pair_unique', 'coach_trainee_relationships_active_primary_unique'] as $index) {
            DB::statement("DROP INDEX IF EXISTS {$index}");
        }
    }

    private function migration(): object
    {
        return require base_path('database/migrations/2026_11_01_000001_add_one_active_relationship_per_trainee_index.php');
    }

    private function insertRow(User $coach, User $trainee, string $type, ?string $startedAt, string $createdAt = '2026-01-01 00:00:00', string $status = 'active'): int
    {
        return DB::table('coach_trainee_relationships')->insertGetId([
            'coach_id' => $coach->id,
            'trainee_id' => $trainee->id,
            'relationship_type' => $type,
            'status' => $status,
            'started_at' => $startedAt,
            'ended_at' => $status === 'ended' ? '2026-02-01 00:00:00' : null,
            'created_at' => $createdAt,
            'updated_at' => $createdAt,
        ]);
    }

    private function rowStatus(int $id): string
    {
        return (string) DB::table('coach_trainee_relationships')->where('id', $id)->value('status');
    }

    private function audits(): int
    {
        return AuditLog::where('action', 'coach_relationship.duplicate_resolved')->count();
    }

    private function apply(): void
    {
        $this->artisan(self::COMMAND, ['--apply' => true, '--force' => true])->assertExitCode(0);
    }

    public function test_two_primaries_keep_the_oldest(): void
    {
        $this->dropActiveIndexes();
        $trainee = $this->createTrainee();
        $newer = $this->insertRow($this->createCoach(), $trainee, 'primary', '2026-03-01 00:00:00');
        $older = $this->insertRow($this->createCoach(), $trainee, 'primary', '2026-02-01 00:00:00');

        $this->apply();

        $this->assertSame('active', $this->rowStatus($older));
        $this->assertSame('ended', $this->rowStatus($newer));
    }

    public function test_primary_is_kept_even_when_a_secondary_is_older(): void
    {
        $this->dropActiveIndexes();
        $trainee = $this->createTrainee();
        $secondary = $this->insertRow($this->createCoach(), $trainee, 'secondary', '2025-01-01 00:00:00');
        $primary = $this->insertRow($this->createCoach(), $trainee, 'primary', '2026-05-01 00:00:00');

        $this->apply();

        $this->assertSame('active', $this->rowStatus($primary));
        $this->assertSame('ended', $this->rowStatus($secondary));
    }

    public function test_two_secondaries_keep_the_oldest_and_null_started_at_sorts_last(): void
    {
        $this->dropActiveIndexes();
        $trainee = $this->createTrainee();
        $newer = $this->insertRow($this->createCoach(), $trainee, 'secondary', '2026-03-01 00:00:00');
        $older = $this->insertRow($this->createCoach(), $trainee, 'secondary', '2026-02-01 00:00:00');

        $this->apply();

        $this->assertSame('active', $this->rowStatus($older));
        $this->assertSame('ended', $this->rowStatus($newer));
    }

    public function test_exact_tie_keeps_the_lowest_id(): void
    {
        $this->dropActiveIndexes();
        $trainee = $this->createTrainee();
        $first = $this->insertRow($this->createCoach(), $trainee, 'primary', '2026-02-01 00:00:00', '2026-01-01 00:00:00');
        $second = $this->insertRow($this->createCoach(), $trainee, 'primary', '2026-02-01 00:00:00', '2026-01-01 00:00:00');
        $third = $this->insertRow($this->createCoach(), $trainee, 'primary', '2026-02-01 00:00:00', '2026-01-01 00:00:00');

        $this->apply();

        $this->assertSame('active', $this->rowStatus($first));
        $this->assertSame('ended', $this->rowStatus($second));
        $this->assertSame('ended', $this->rowStatus($third));
        $this->assertSame(2, $this->audits());
    }

    public function test_single_active_rows_and_ended_rows_are_untouched(): void
    {
        $this->dropActiveIndexes();
        $single = $this->createTrainee();
        $singleId = $this->insertRow($this->createCoach(), $single, 'primary', '2026-02-01 00:00:00');

        $withHistory = $this->createTrainee();
        $endedA = $this->insertRow($this->createCoach(), $withHistory, 'primary', '2026-01-01 00:00:00', status: 'ended');
        $endedB = $this->insertRow($this->createCoach(), $withHistory, 'secondary', '2026-01-02 00:00:00', status: 'ended');
        $activeId = $this->insertRow($this->createCoach(), $withHistory, 'primary', '2026-03-01 00:00:00');

        $this->artisan(self::COMMAND)->expectsOutput('No trainees with multiple active relationships.')->assertExitCode(0);
        $this->apply();

        $this->assertSame('active', $this->rowStatus($singleId));
        $this->assertSame('active', $this->rowStatus($activeId));
        $this->assertSame('ended', $this->rowStatus($endedA));
        $this->assertSame('ended', $this->rowStatus($endedB));
        $this->assertSame(0, $this->audits());
    }

    public function test_dry_run_changes_nothing_and_prints_no_personal_data(): void
    {
        $this->dropActiveIndexes();
        $trainee = $this->createTrainee(['email' => 'private.person@example.com', 'name' => 'Private Person']);
        $a = $this->insertRow($this->createCoach(), $trainee, 'primary', '2026-02-01 00:00:00');
        $b = $this->insertRow($this->createCoach(), $trainee, 'secondary', '2026-01-01 00:00:00');

        $this->artisan(self::COMMAND)
            ->doesntExpectOutputToContain('private.person@example.com')
            ->doesntExpectOutputToContain('Private Person')
            ->expectsOutputToContain('1 trainee(s) affected, 1 relationship(s) to end.')
            ->assertExitCode(0);

        $this->assertSame('active', $this->rowStatus($a));
        $this->assertSame('active', $this->rowStatus($b));
        $this->assertSame(0, $this->audits());
    }

    public function test_apply_ends_losers_audits_each_and_ends_only_the_losing_coachs_assignments(): void
    {
        $this->dropActiveIndexes();
        $trainee = $this->createTrainee();
        $winnerCoach = $this->createCoach();
        $loserCoach = $this->createCoach();
        $winner = $this->insertRow($winnerCoach, $trainee, 'primary', '2026-01-01 00:00:00');
        $loser = $this->insertRow($loserCoach, $trainee, 'secondary', '2026-01-01 00:00:00');

        $winnerAssignment = $this->makeAssignment($winnerCoach, $trainee, $this->makeProgram($winnerCoach));
        $loserAssignment = $this->makeAssignment($loserCoach, $trainee, $this->makeProgram($loserCoach));
        $session = $this->makeSession($trainee, $loserAssignment);
        $cardio = $this->makeCardio($trainee);
        BodyMeasurement::create(['trainee_id' => $trainee->id, 'weight_kg' => 80, 'measured_on' => now()->toDateString()]);

        $counts = fn () => [
            DB::table('workout_sessions')->count(),
            DB::table('workout_sets')->count(),
            DB::table('cardio_sessions')->count(),
            DB::table('body_measurements')->count(),
            DB::table('coach_trainee_relationships')->count(),
            DB::table('workout_assignments')->count(),
        ];
        $before = $counts();
        $startedAt = DB::table('coach_trainee_relationships')->where('id', $loser)->value('started_at');

        $this->apply();

        $this->assertSame($before, $counts());
        $this->assertSame('active', $this->rowStatus($winner));
        $this->assertSame('ended', $this->rowStatus($loser));
        $this->assertSame($startedAt, DB::table('coach_trainee_relationships')->where('id', $loser)->value('started_at'));
        $this->assertNotNull(DB::table('coach_trainee_relationships')->where('id', $loser)->value('ended_at'));
        $this->assertSame('active', $winnerAssignment->fresh()->status->value);
        $this->assertSame('ended', $loserAssignment->fresh()->status->value);
        $this->assertNotNull($loserAssignment->fresh()->ends_on);
        $this->assertDatabaseHas('workout_sessions', ['id' => $session->id]);
        $this->assertDatabaseHas('cardio_sessions', ['id' => $cardio->id]);

        $this->assertSame(1, $this->audits());
        $audit = AuditLog::where('action', 'coach_relationship.duplicate_resolved')->firstOrFail();
        $this->assertNull($audit->actor_user_id);
        $this->assertSame($loser, $audit->entity_id);
        $this->assertSame($trainee->id, $audit->metadata['trainee_id']);
        $this->assertSame($loserCoach->id, $audit->metadata['coach_id']);
        $this->assertSame($loser, $audit->metadata['relationship_id']);
        $this->assertSame('secondary', $audit->metadata['relationship_type']);
        $this->assertSame($winner, $audit->metadata['retained_relationship_id']);
        $this->assertSame('duplicate_active_relationship_cleanup', $audit->metadata['reason']);
        $this->assertSame('console', $audit->metadata['source']);
        $this->assertNotFalse(strtotime($audit->metadata['ended_at']));
        $this->assertDatabaseHas('audit_logs', ['action' => 'workout_assignment.ended', 'entity_id' => $loserAssignment->id, 'actor_user_id' => null]);

        // Rerun is a no-op.
        $logs = DB::table('audit_logs')->count();
        $this->artisan(self::COMMAND, ['--apply' => true, '--force' => true])
            ->expectsOutput('No trainees with multiple active relationships.')
            ->assertExitCode(0);
        $this->assertSame($logs, DB::table('audit_logs')->count());
        $this->assertSame($before, $counts());
    }

    public function test_apply_without_force_refuses_when_not_interactive(): void
    {
        $this->dropActiveIndexes();
        $trainee = $this->createTrainee();
        $a = $this->insertRow($this->createCoach(), $trainee, 'primary', '2026-01-01 00:00:00');
        $b = $this->insertRow($this->createCoach(), $trainee, 'secondary', '2026-01-01 00:00:00');

        $this->artisan(self::COMMAND, ['--apply' => true, '--no-interaction' => true])->assertExitCode(1);

        $this->assertSame('active', $this->rowStatus($a));
        $this->assertSame('active', $this->rowStatus($b));
        $this->assertSame(0, $this->audits());
    }

    public function test_apply_asks_for_confirmation_and_can_be_declined(): void
    {
        $this->dropActiveIndexes();
        $trainee = $this->createTrainee();
        $this->insertRow($this->createCoach(), $trainee, 'primary', '2026-01-01 00:00:00');
        $loser = $this->insertRow($this->createCoach(), $trainee, 'secondary', '2026-01-01 00:00:00');

        $this->artisan(self::COMMAND, ['--apply' => true])
            ->expectsConfirmation('End 1 relationship(s) now? Nothing will be deleted.', 'no')
            ->assertExitCode(1);

        $this->assertSame('active', $this->rowStatus($loser));
    }

    public function test_migration_refuses_to_run_while_duplicates_exist(): void
    {
        $this->dropActiveIndexes();
        $trainee = $this->createTrainee();
        $this->insertRow($this->createCoach(), $trainee, 'primary', '2026-01-01 00:00:00');
        $this->insertRow($this->createCoach(), $trainee, 'secondary', '2026-01-01 00:00:00');

        try {
            $this->migration()->up();
            $this->fail('Expected the migration to refuse to run.');
        } catch (RuntimeException $exception) {
            $this->assertStringContainsString('relationships:resolve-active-duplicates --apply', $exception->getMessage());
        }

        $this->assertSame(2, DB::table('coach_trainee_relationships')->where('status', 'active')->count());
    }

    public function test_after_cleanup_the_index_can_be_created_and_blocks_a_second_active_row(): void
    {
        $this->dropActiveIndexes();
        $trainee = $this->createTrainee();
        $this->insertRow($this->createCoach(), $trainee, 'primary', '2026-01-01 00:00:00');
        $this->insertRow($this->createCoach(), $trainee, 'secondary', '2026-01-01 00:00:00');
        $this->apply();

        $this->migration()->up();
        $this->migration()->up(); // idempotent

        $this->expectException(QueryException::class);
        $this->insertRow($this->createCoach(), $trainee, 'secondary', '2026-04-01 00:00:00');
    }

    public function test_migrated_schema_rejects_a_second_active_row_and_allows_ended_history(): void
    {
        $trainee = $this->createTrainee();
        $this->insertRow($this->createCoach(), $trainee, 'primary', '2026-01-01 00:00:00');
        $this->insertRow($this->createCoach(), $trainee, 'secondary', '2026-01-01 00:00:00', status: 'ended');

        try {
            $this->insertRow($this->createCoach(), $trainee, 'secondary', '2026-02-01 00:00:00');
            $this->fail('Expected a unique violation.');
        } catch (QueryException $exception) {
            $this->assertStringContainsString('unique', strtolower($exception->getMessage()));
        }
    }

    public function test_admin_assign_still_returns_422_for_a_trainee_who_already_has_a_coach(): void
    {
        $trainee = $this->createTrainee();
        $this->insertRow($this->createCoach(), $trainee, 'secondary', '2026-01-01 00:00:00');

        Sanctum::actingAs($this->createSuperAdmin());

        $this->postJson('/api/v1/admin/relationships', [
            'coach_id' => $this->createCoach()->id,
            'trainee_id' => $trainee->id,
        ])->assertStatus(422)->assertJsonValidationErrors('trainee_id');
    }

    public function test_duplicate_rows_for_the_same_coach_are_ended_but_assignments_stay_active(): void
    {
        $this->dropActiveIndexes();
        $trainee = $this->createTrainee();
        $coach = $this->createCoach();
        $retained = $this->insertRow($coach, $trainee, 'primary', '2026-01-01 00:00:00');
        $duplicate = $this->insertRow($coach, $trainee, 'secondary', '2026-02-01 00:00:00');
        $assignment = $this->makeAssignment($coach, $trainee, $this->makeProgram($coach));

        $this->apply();

        $this->assertSame('active', $this->rowStatus($retained));
        $this->assertSame('ended', $this->rowStatus($duplicate));
        $this->assertSame('active', $assignment->fresh()->status->value);
        $this->assertSame(1, $this->audits());
        $this->assertDatabaseMissing('audit_logs', ['action' => 'workout_assignment.ended', 'entity_id' => $assignment->id]);
    }
}
