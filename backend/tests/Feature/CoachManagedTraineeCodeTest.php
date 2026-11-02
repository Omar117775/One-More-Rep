<?php

namespace Tests\Feature;

use App\Exceptions\CoachManagedTraineeException;
use App\Models\WorkoutProgram;
use App\Services\Training\WorkoutProgramService;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\CreatesTrainingData;
use Tests\Concerns\CreatesUsers;

/** I-8: a trainee with an active coach gets a stable `coach_managed_trainee` code, not a generic 403. */
class CoachManagedTraineeCodeTest extends FeatureTestCase
{
    use CreatesTrainingData;
    use CreatesUsers;

    private function body(): array
    {
        $exercise = $this->makeExercise(['name' => 'Public Press']);

        return [
            'name' => 'Own',
            'days' => [[
                'day_number' => 1, 'name' => 'Push',
                'exercises' => [['exercise_id' => $exercise->id, 'sort_order' => 1, 'target_sets' => 3, 'target_reps_min' => 5, 'target_reps_max' => 8]],
            ]],
        ];
    }

    public function test_trainee_with_active_coach_gets_stable_code(): void
    {
        $trainee = $this->createTrainee(['email_verified_at' => now()]);
        $this->linkCoach($this->createCoach(), $trainee);

        Sanctum::actingAs($trainee);
        $this->postJson('/api/v1/trainee/programs', $this->body())
            ->assertForbidden()
            ->assertJsonPath('code', 'coach_managed_trainee')
            ->assertJsonPath('message', 'You are managed by a coach, so you cannot create your own programs. Your coach assigns your training.');

        $this->assertSame(0, WorkoutProgram::count());
    }

    public function test_service_level_race_guard_returns_the_same_code(): void
    {
        $trainee = $this->createTrainee(['email_verified_at' => now()]);

        $this->expectException(CoachManagedTraineeException::class);

        $this->linkCoach($this->createCoach(), $trainee);
        app(WorkoutProgramService::class)->createOwn($trainee, $this->body());
    }

    public function test_who_is_allowed_is_unchanged(): void
    {
        $free = $this->createTrainee(['email_verified_at' => now()]);
        Sanctum::actingAs($free);
        $this->postJson('/api/v1/trainee/programs', $this->body())->assertCreated();

        // A coach is still refused with the generic policy 403 (no coach_managed_trainee code).
        $coach = $this->createCoach(['email_verified_at' => now()]);
        Sanctum::actingAs($coach);
        $response = $this->postJson('/api/v1/trainee/programs', $this->body());
        $this->assertContains($response->status(), [403]);
        $this->assertNull($response->json('code'));
    }
}
