<?php

namespace Tests\Feature\Journeys;

use App\Models\WorkoutSession;

/** Journey 12: history is never rewritten, soft-deleted sessions disappear everywhere, ended links keep history. */
class J12HistoricalRecordsJourneyTest extends JourneyTestCase
{
    public function test_soft_deleted_sessions_are_excluded_everywhere(): void
    {
        $coach = $this->createCoach();
        $trainee = $this->createTrainee();
        $this->adminLink($coach, $trainee, ['workout']);
        [, $assignmentId, $exerciseId] = $this->coachProgramAssigned($coach, $trainee);

        $keep = $this->logSession($trainee, $assignmentId, $exerciseId, [
            'started_at' => now()->subDays(2)->subHour()->toIso8601String(), 'completed_at' => now()->subDays(2)->toIso8601String(),
        ])->assertCreated()->json('data.id');
        $gone = $this->logSession($trainee, $assignmentId, $exerciseId, [
            'sets' => [['exercise_id' => $exerciseId, 'set_number' => 1, 'weight_kg' => 100, 'reps' => 5, 'is_completed' => true]],
        ])->assertCreated()->json('data.id');

        $this->as($trainee)->deleteJson("/api/v1/trainee/sessions/{$gone}")->assertSuccessful();
        $this->assertNotNull(WorkoutSession::withTrashed()->find($gone)?->deleted_at, 'Delete is a soft delete.');

        $this->getJson("/api/v1/trainee/sessions/{$gone}")->assertNotFound();
        $this->assertSame([$keep], $this->ids($this->getJson('/api/v1/trainee/sessions')->assertOk()));
        $this->getJson('/api/v1/trainee/analytics')->assertOk()->assertJsonPath('data.workouts.sessions', 1);
        foreach ($this->getJson('/api/v1/trainee/personal-records')->assertOk()->json('data') as $pr) {
            $this->assertNotSame($gone, $pr['workout_session_id'] ?? null, 'PR must not point at a deleted session.');
            $this->assertNotEquals(100, (float) ($pr['value'] ?? 0), 'PR of the deleted session must not survive.');
        }

        $this->as($coach);
        $base = "/api/v1/coach/trainees/{$trainee->id}";
        $this->assertSame([$keep], $this->ids($this->getJson("$base/workouts")->assertOk()));
        $this->getJson("$base/workouts/{$gone}")->assertNotFound();
        $this->getJson("$base/analytics")->assertOk()->assertJsonPath('data.workouts.sessions', 1);
        foreach ($this->getJson("$base/personal-records")->assertOk()->json('data') as $pr) {
            $this->assertNotSame($gone, $pr['workout_session_id'] ?? null);
            $this->assertNotEquals(100, (float) ($pr['value'] ?? 0));
        }
    }

    public function test_program_edits_do_not_rewrite_logged_history(): void
    {
        $coach = $this->createCoach();
        $trainee = $this->createTrainee();
        $this->adminLink($coach, $trainee, ['workout']);
        [$programId, $assignmentId, $exerciseId] = $this->coachProgramAssigned($coach, $trainee);
        $sessionId = $this->logSession($trainee, $assignmentId, $exerciseId)->assertCreated()->json('data.id');
        $before = $this->as($trainee)->getJson("/api/v1/trainee/sessions/{$sessionId}")->assertOk()->json('data.sets');

        // Replacing the day/exercise tree of a program with assignment history is refused outright...
        $newExercise = $this->makeExercise(['name' => 'Replacement Lift'])->id;
        $edit = $this->strengthProgramPayload($newExercise, ['name' => 'Rewritten']);
        $edit['days'][0]['exercises'][0]['target_weight_kg'] = 200;
        $this->as($coach)->patchJson("/api/v1/coach/programs/{$programId}", $edit)->assertUnprocessable()->assertJsonValidationErrors('days');
        // ...while header-only edits are allowed and leave history untouched.
        $this->patchJson("/api/v1/coach/programs/{$programId}", ['name' => 'Renamed header'])->assertOk();
        $after = $this->as($trainee)->getJson("/api/v1/trainee/sessions/{$sessionId}")->assertOk()->json('data.sets');
        $this->assertEquals($before, $after, 'Logged sets are unchanged by later program edits.');
        $this->as($coach)->getJson("/api/v1/coach/trainees/{$trainee->id}/workouts/{$sessionId}")->assertOk()->assertJsonPath('data.sets.0.weight_kg', $before[0]['weight_kg']);
    }

    public function test_ended_relationship_keeps_history_but_revokes_coach_access(): void
    {
        $coach = $this->createCoach();
        $trainee = $this->createTrainee();
        $relationshipId = $this->adminLink($coach, $trainee);
        [, $assignmentId, $exerciseId] = $this->coachProgramAssigned($coach, $trainee);
        $sessionId = $this->logSession($trainee, $assignmentId, $exerciseId)->assertCreated()->json('data.id');

        $this->as($this->journeyAdmin())->postJson("/api/v1/admin/relationships/{$relationshipId}/end", ['reason' => 'Contract ended'])->assertOk();

        $this->as($coach);
        $this->getJson("/api/v1/coach/trainees/{$trainee->id}/workouts")->assertForbidden();
        $this->assertNotContains($trainee->id, $this->ids($this->getJson('/api/v1/coach/trainees')->assertOk()));

        $this->as($trainee);
        $this->assertSame([$sessionId], $this->ids($this->getJson('/api/v1/trainee/sessions')->assertOk()));
        $this->getJson('/api/v1/trainee/personal-records')->assertOk();
        $rel = collect($this->getJson('/api/v1/trainee/relationships')->assertOk()->json('data'))->firstWhere('id', $relationshipId);
        if ($rel !== null) {
            $this->assertSame('ended', $rel['status']);
        }
        $this->assertDatabaseHas('coach_trainee_relationships', ['id' => $relationshipId, 'status' => 'ended']);
        $this->assertDatabaseHas('audit_logs', ['action' => 'coach_relationship.ended', 'entity_id' => $relationshipId]);
    }
}
