<?php

namespace Tests\Feature;

use App\Models\Exercise;
use App\Models\PersonalRecord;
use App\Models\User;
use App\Models\WorkoutAssignment;
use App\Models\WorkoutProgram;
use App\Models\WorkoutSession;
use App\Models\WorkoutSet;
use App\Models\WorkoutSetRevision;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\CreatesTrainingData;
use Tests\Concerns\CreatesUsers;

/** Owner decision J: performance snapshots and the diff-based, journaled session edit. */
class WorkoutSetRevisionTest extends FeatureTestCase
{
    use CreatesTrainingData;
    use CreatesUsers;

    /** @return array{trainee: User, program: WorkoutProgram, assignment: WorkoutAssignment, exercise: Exercise} */
    private function context(): array
    {
        $coach = $this->createCoach();
        $trainee = $this->createTrainee();
        $this->linkCoach($coach, $trainee);
        $program = $this->makeProgram($coach);
        $assignment = $this->makeAssignment($coach, $trainee, $program);

        return ['trainee' => $trainee, 'program' => $program, 'assignment' => $assignment, 'exercise' => $program->days->first()->exercises->first()->exercise];
    }

    private function set(int $exerciseId, int $number, float $weight, int $reps, array $extra = []): array
    {
        return array_merge(['exercise_id' => $exerciseId, 'set_number' => $number, 'weight_kg' => $weight, 'reps' => $reps, 'is_completed' => true], $extra);
    }

    /** Logs a completed session through the API and returns its id. */
    private function logSession(array $c, array $sets): int
    {
        Sanctum::actingAs($c['trainee']);

        return $this->postJson('/api/v1/trainee/sessions', [
            'assignment_id' => $c['assignment']->id,
            'started_at' => now()->subHours(2)->toIso8601String(),
            'completed_at' => now()->subHour()->toIso8601String(),
            'sets' => $sets,
        ])->assertCreated()->json('data.id');
    }

    public function test_create_writes_the_snapshots(): void
    {
        $c = $this->context();
        $id = $this->logSession($c, [$this->set($c['exercise']->id, 1, 60, 10, ['notes' => 'felt heavy'])]);

        $set = WorkoutSet::query()->where('workout_session_id', $id)->firstOrFail();
        $session = WorkoutSession::query()->findOrFail($id);
        $this->assertSame($c['trainee']->id, $set->trainee_id);
        $this->assertSame($c['exercise']->name, $set->exercise_name_snapshot);
        $this->assertEquals($session->started_at, $set->performed_at);
        $this->assertSame('felt heavy', $set->notes);
        $this->assertSame(0, $set->revision_count);
        $this->assertSame($c['program']->name, $session->program_name_snapshot);
    }

    public function test_hook_fills_snapshots_for_directly_created_sets(): void
    {
        $c = $this->context();
        $session = $this->makeSession($c['trainee'], $c['assignment']);

        $set = $session->sets->first();
        $this->assertSame($c['trainee']->id, $set->trainee_id);
        $this->assertSame($c['exercise']->name, $set->exercise_name_snapshot);
        $this->assertNotNull($set->performed_at);
    }

    public function test_history_keeps_the_logged_name_after_the_exercise_is_renamed(): void
    {
        $c = $this->context();
        $this->logSession($c, [$this->set($c['exercise']->id, 1, 60, 10)]);
        $original = $c['exercise']->name;

        $c['exercise']->forceFill(['name' => 'Renamed Press'])->save();
        // A later session after the rename carries the new name; the old set keeps the old one.
        $this->logSession($c, [$this->set($c['exercise']->id, 1, 62.5, 8)]);

        Sanctum::actingAs($c['trainee']);
        $names = collect($this->getJson("/api/v1/trainee/performance/exercises/{$c['exercise']->id}/history")->assertOk()->json('data'))->pluck('exercise_name')->sort()->values()->all();
        $this->assertCount(2, $names);
        $this->assertContains($original, $names);
        $this->assertContains('Renamed Press', $names);
    }

    public function test_edit_updates_in_place_leaves_unchanged_rows_alone_and_journals_changes(): void
    {
        $c = $this->context();
        $id = $this->logSession($c, [$this->set($c['exercise']->id, 1, 60, 10), $this->set($c['exercise']->id, 2, 60, 8), $this->set($c['exercise']->id, 3, 60, 6)]);
        $before = WorkoutSet::query()->where('workout_session_id', $id)->orderBy('set_number')->get()->keyBy('set_number');
        DB::table('workout_sets')->where('workout_session_id', $id)->update(['updated_at' => '2020-01-01 00:00:00']);

        Sanctum::actingAs($c['trainee']);
        $this->patchJson("/api/v1/trainee/sessions/{$id}", [
            'reason' => 'Typo on set 2, extra set',
            'sets' => [
                $this->set($c['exercise']->id, 1, 60, 10),          // unchanged
                $this->set($c['exercise']->id, 2, 60, 9),           // updated
                $this->set($c['exercise']->id, 4, 55, 12),          // added; set 3 removed
            ],
        ])->assertOk();

        $after = WorkoutSet::query()->where('workout_session_id', $id)->orderBy('set_number')->get()->keyBy('set_number');
        $this->assertSame([1, 2, 4], $after->keys()->all());

        // Stable ids for kept rows; the unchanged row was not even written.
        $this->assertSame($before[1]->id, $after[1]->id);
        $this->assertSame($before[2]->id, $after[2]->id);
        $this->assertSame('2020-01-01 00:00:00', $after[1]->updated_at->format('Y-m-d H:i:s'));
        $this->assertSame(0, $after[1]->revision_count);
        $this->assertSame(1, $after[2]->revision_count);
        $this->assertSame(9, $after[2]->reps);
        $this->assertNull(WorkoutSet::query()->find($before[3]->id), 'a set missing from the payload is deleted');

        $revisions = WorkoutSetRevision::query()->where('workout_session_id', $id)->orderBy('id')->get();
        $this->assertSame(['updated', 'removed', 'added'], $revisions->pluck('change_type')->all());
        $this->assertCount(1, $revisions->pluck('edit_batch_id')->unique(), 'one batch per edit');
        $this->assertSame('Typo on set 2, extra set', $revisions[0]->reason);
        $this->assertSame(8, $revisions[0]->before['reps']);
        $this->assertSame(9, $revisions[0]->after['reps']);
        $this->assertNull($revisions[1]->after);
        $this->assertSame($before[3]->id, $revisions[1]->original_set_id);
        $this->assertNull($revisions[2]->before);
        $this->assertSame($c['trainee']->id, $revisions[0]->changed_by);
        $this->assertSame($c['exercise']->name, $revisions[0]->before['exercise_name_snapshot']);

        // Re-sending the identical payload is a no-op: nothing new is journaled.
        $this->patchJson("/api/v1/trainee/sessions/{$id}", ['sets' => [
            $this->set($c['exercise']->id, 1, 60, 10), $this->set($c['exercise']->id, 2, 60, 9), $this->set($c['exercise']->id, 4, 55, 12),
        ]])->assertOk();
        $this->assertSame(3, WorkoutSetRevision::query()->where('workout_session_id', $id)->count());
    }

    public function test_personal_record_pointers_survive_an_edit_of_other_sets(): void
    {
        $c = $this->context();
        $id = $this->logSession($c, [$this->set($c['exercise']->id, 1, 100, 5), $this->set($c['exercise']->id, 2, 60, 10)]);
        $best = WorkoutSet::query()->where('workout_session_id', $id)->where('set_number', 1)->firstOrFail();
        $pr = PersonalRecord::query()->where('trainee_id', $c['trainee']->id)->where('record_type', 'max_weight')->firstOrFail();
        $this->assertSame($best->id, $pr->workout_set_id);

        Sanctum::actingAs($c['trainee']);
        $this->patchJson("/api/v1/trainee/sessions/{$id}", ['sets' => [$this->set($c['exercise']->id, 1, 100, 5), $this->set($c['exercise']->id, 2, 60, 12)]])->assertOk();

        $this->assertSame($best->id, $pr->fresh()->workout_set_id, 'the PR pointer must not be wiped by an unrelated edit');

        // Editing the record set itself keeps its id and recalculates the value.
        $this->patchJson("/api/v1/trainee/sessions/{$id}", ['sets' => [$this->set($c['exercise']->id, 1, 105, 5), $this->set($c['exercise']->id, 2, 60, 12)]])->assertOk();
        $pr->refresh();
        $this->assertSame($best->id, $pr->workout_set_id);
        $this->assertEquals(105.0, (float) $pr->value);
    }

    public function test_revisions_are_immutable(): void
    {
        $c = $this->context();
        $id = $this->logSession($c, [$this->set($c['exercise']->id, 1, 60, 10)]);
        Sanctum::actingAs($c['trainee']);
        $this->patchJson("/api/v1/trainee/sessions/{$id}", ['sets' => [$this->set($c['exercise']->id, 1, 60, 11)]])->assertOk();

        $revision = WorkoutSetRevision::query()->firstOrFail();

        try {
            $revision->forceFill(['reason' => 'tamper'])->save();
            $this->fail('update must be refused');
        } catch (\LogicException) {
            $this->assertTrue(true);
        }

        try {
            $revision->delete();
            $this->fail('delete must be refused');
        } catch (\LogicException) {
            $this->assertTrue(true);
        }

        $this->assertSame(1, WorkoutSetRevision::query()->count());
    }

    public function test_another_trainee_cannot_edit_the_session_and_no_revision_is_written(): void
    {
        $c = $this->context();
        $id = $this->logSession($c, [$this->set($c['exercise']->id, 1, 60, 10)]);

        Sanctum::actingAs($this->createTrainee());
        $this->patchJson("/api/v1/trainee/sessions/{$id}", ['sets' => [$this->set($c['exercise']->id, 1, 1, 1)]])->assertNotFound();
        $this->assertSame(0, WorkoutSetRevision::query()->count());
    }

    public function test_set_payload_validation_for_the_new_fields(): void
    {
        $c = $this->context();
        Sanctum::actingAs($c['trainee']);

        $this->postJson('/api/v1/trainee/sessions', [
            'assignment_id' => $c['assignment']->id,
            'started_at' => now()->subHours(2)->toIso8601String(),
            'sets' => [$this->set($c['exercise']->id, 1, 60, 10, ['notes' => str_repeat('x', 501)])],
        ])->assertStatus(422)->assertJsonValidationErrors('sets.0.notes');

        $this->postJson('/api/v1/trainee/sessions', [
            'assignment_id' => $c['assignment']->id,
            'started_at' => now()->subHours(2)->toIso8601String(),
            'sets' => [$this->set($c['exercise']->id, 1, 60, 10, ['performed_at' => now()->addDay()->toIso8601String()])],
        ])->assertStatus(422)->assertJsonValidationErrors('sets.0.performed_at');
    }
}
