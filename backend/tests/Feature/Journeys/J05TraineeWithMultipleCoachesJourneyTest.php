<?php

namespace Tests\Feature\Journeys;

use App\Models\User;

/** Journey 5: coach A and coach B share a trainee and must be fully isolated from each other. */
class J05TraineeWithMultipleCoachesJourneyTest extends JourneyTestCase
{
    /** Coach builds a program with a cardio item, assigns it, schedules it, and the trainee logs a session and linked cardio. */
    private function runCoachFlow(User $coach, User $trainee, int $daysAgo): array
    {
        $exerciseId = $this->makeExercise(['name' => 'Lift '.$coach->id])->id;
        $payload = $this->strengthProgramPayload($exerciseId, ['name' => 'Program '.$coach->id]);
        $payload['days'][0]['cardio_items'] = [['sort_order' => 0, 'activity_type' => 'running', 'target_duration_seconds' => 900]];

        $this->as($coach);
        $program = $this->postJson('/api/v1/coach/programs', $payload)->assertCreated();
        $itemId = $program->json('data.days.0.cardio_items.0.id');
        $assignmentId = $this->postJson("/api/v1/coach/programs/{$program->json('data.id')}/assignments", [
            'trainee_id' => $trainee->id, 'starts_on' => now()->subDays(7)->toDateString(), 'ends_on' => now()->addMonth()->toDateString(),
        ])->assertCreated()->json('data.id');
        $this->postJson("/api/v1/coach/trainees/{$trainee->id}/schedule/generate", [
            'assignment_id' => $assignmentId, 'from' => now()->toDateString(), 'to' => now()->addDays(6)->toDateString(),
        ])->assertCreated();

        $sessionId = $this->logSession($trainee, $assignmentId, $exerciseId, [
            'started_at' => now()->subDays($daysAgo)->subHour()->toIso8601String(),
            'completed_at' => now()->subDays($daysAgo)->toIso8601String(),
        ])->assertCreated()->json('data.id');

        $this->as($trainee);
        $entry = collect($this->getJson('/api/v1/trainee/schedule?from='.now()->toDateString().'&to='.now()->addDays(6)->toDateString())->assertOk()->json('data'))
            ->first(fn ($e) => ($e['status'] ?? null) === 'scheduled' && ($e['workout_assignment_id'] ?? $e['assignment_id'] ?? $assignmentId) === $assignmentId);
        $cardioId = $this->postJson('/api/v1/trainee/cardio', [
            'activity_type' => 'running', 'duration_seconds' => 900, 'distance_km' => 2.5,
            'performed_at' => now()->subHour()->toIso8601String(),
            'workout_day_cardio_item_id' => $itemId, 'schedule_entry_id' => $entry['id'],
        ])->assertCreated()->json('data.id');

        return compact('assignmentId', 'sessionId', 'cardioId', 'exerciseId');
    }

    public function test_two_coaches_are_fully_isolated_and_workspace_separates_them(): void
    {
        $a = $this->createCoach();
        $b = $this->createCoach();
        $t = $this->createTrainee();
        $this->adminLink($a, $t);
        $this->adminLink($b, $t);

        $da = $this->runCoachFlow($a, $t, 3);
        $db = $this->runCoachFlow($b, $t, 0);
        // Personal training too: coaches see none of it.
        [, $ownAssignment, $ownExercise] = $this->traineeOwnProgram($t, null, 'Private');
        $ownSession = $this->logSession($t, $ownAssignment, $ownExercise, [
            'started_at' => now()->subHours(8)->toIso8601String(), 'completed_at' => now()->subHours(7)->toIso8601String(),
        ])->assertCreated()->json('data.id');

        $range = 'from='.now()->toDateString().'&to='.now()->addDays(6)->toDateString();
        foreach ([[$a, $da, $db], [$b, $db, $da]] as [$coach, $mine, $theirs]) {
            $this->loginAs($coach);
            $base = "/api/v1/coach/trainees/{$t->id}";

            $this->assertSame([$mine['sessionId']], $this->ids($this->getJson("$base/workouts")->assertOk()));
            $this->getJson("$base/workouts/{$theirs['sessionId']}")->assertNotFound();
            $this->getJson("$base/workouts/{$ownSession}")->assertNotFound();

            $sessionIds = collect($this->getJson("$base/personal-records")->assertOk()->json('data'))->pluck('workout_session_id')->unique()->all();
            $this->assertNotContains($theirs['sessionId'], $sessionIds);
            $this->assertNotContains($ownSession, $sessionIds);

            $this->assertSame([$mine['cardioId']], $this->ids($this->getJson("$base/cardio")->assertOk()));
            $this->getJson("$base/cardio/{$theirs['cardioId']}")->assertNotFound();

            $this->getJson("$base/analytics")->assertOk()
                ->assertJsonPath('data.workouts.sessions', 1)->assertJsonPath('data.cardio.sessions', 1);
            $this->assertSame([$mine['assignmentId']], $this->ids($this->getJson('/api/v1/coach/assignments')->assertOk()));

            $entries = collect($this->getJson("$base/schedule?$range")->assertOk()->json('data'));
            $this->assertTrue($entries->isNotEmpty());
            $this->assertEmpty($entries->filter(fn ($e) => ($e['workout_assignment_id'] ?? null) === $theirs['assignmentId'])->all());

            // Foreign program: cannot assign nor schedule.
            $this->postJson("$base/schedule/generate", ['assignment_id' => $theirs['assignmentId'], 'from' => now()->toDateString(), 'to' => now()->addDays(6)->toDateString()])->assertNotFound();
        }

        // Achievements: first_workout is sourced from A's older session, so only A sees it.
        $this->as($a);
        $this->assertContains('first_workout', collect($this->getJson("/api/v1/coach/trainees/{$t->id}/achievements")->assertOk()->json('data.earned'))->pluck('key')->all());
        $this->as($b);
        $this->assertNotContains('first_workout', collect($this->getJson("/api/v1/coach/trainees/{$t->id}/achievements")->assertOk()->json('data.earned'))->pluck('key')->all());

        // Trainee: one workspace per coach.
        $this->loginAs($t);
        $this->assertCount(2, $this->getJson('/api/v1/trainee/relationships')->assertOk()->json('data'));
        $this->assertSame([$da['assignmentId']], $this->ids($this->getJson("/api/v1/trainee/coaches/{$a->id}/workspace")->assertOk(), 'data.programs'));
        $this->assertSame([$db['assignmentId']], $this->ids($this->getJson("/api/v1/trainee/coaches/{$b->id}/workspace")->assertOk(), 'data.programs'));
        $this->assertCount(3, $this->getJson('/api/v1/trainee/sessions')->assertOk()->json('data'));
    }

    public function test_ending_one_relationship_leaves_the_other_coach_untouched(): void
    {
        $a = $this->createCoach();
        $b = $this->createCoach();
        $t = $this->createTrainee();
        $relA = $this->adminLink($a, $t);
        $this->adminLink($b, $t);
        $da = $this->runCoachFlow($a, $t, 1);
        $db = $this->runCoachFlow($b, $t, 0);

        $this->as($this->journeyAdmin());
        $this->postJson("/api/v1/admin/relationships/{$relA}/end", ['reason' => 'Journey'])->assertOk();

        $this->as($a)->getJson("/api/v1/coach/trainees/{$t->id}/workouts")->assertForbidden();
        $this->as($b);
        $this->assertSame([$db['sessionId']], $this->ids($this->getJson("/api/v1/coach/trainees/{$t->id}/workouts")->assertOk()));
        $this->as($t)->getJson("/api/v1/trainee/coaches/{$a->id}/workspace")->assertNotFound();
        $this->getJson("/api/v1/trainee/coaches/{$b->id}/workspace")->assertOk();
        $this->assertNotEmpty($da);
    }
}
