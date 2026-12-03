<?php

namespace Tests\Feature;

use App\Models\WorkoutAssignment;
use Tests\Concerns\CreatesTrainingData;
use Tests\Concerns\CreatesUsers;

/** E2E 2026-12-03: an assignment with an end date before its start was explained only in the top banner. */
class CoachAssignmentFormErrorsTest extends FeatureTestCase
{
    use CreatesTrainingData;
    use CreatesUsers;

    public function test_an_end_date_before_the_start_is_explained_under_the_field_and_keeps_the_input(): void
    {
        $coach = $this->createCoach();
        $trainee = $this->createTrainee(['name' => 'Linked Trainee']);
        $this->linkCoach($coach, $trainee);
        $program = $this->makeProgram($coach);

        $html = $this->actingAs($coach)->withUnencryptedCookie('omr_locale', 'ar')
            ->from("/coach/programs/{$program->id}")->followingRedirects()
            ->post('/coach/assignments', ['program_id' => $program->id, 'trainee_id' => $trainee->id, 'starts_on' => '2026-12-03', 'ends_on' => '2026-12-01'])
            ->assertOk()->getContent();

        $this->assertStringContainsString('id="ends_on-error"', $html);
        $this->assertMatchesRegularExpression('/<input[^>]*name="ends_on"[^>]*value="2026-12-01"|<input[^>]*value="2026-12-01"[^>]*name="ends_on"/s', $html);
        $this->assertMatchesRegularExpression('/<option value="'.$trainee->id.'"[^>]*selected[^>]*>\s*Linked Trainee\s*<\/option>/', $html);
        $this->assertSame(0, WorkoutAssignment::query()->count());
    }

    public function test_the_trainee_profile_assignment_form_explains_the_end_date_under_the_field(): void
    {
        $coach = $this->createCoach();
        $trainee = $this->createTrainee();
        $this->linkCoach($coach, $trainee);
        $program = $this->makeProgram($coach, null, ['name' => 'Profile Program']);

        $html = $this->actingAs($coach)->from("/coach/trainees/{$trainee->id}")->followingRedirects()
            ->post('/coach/assignments', ['program_id' => $program->id, 'trainee_id' => $trainee->id, 'starts_on' => '2026-12-03', 'ends_on' => '2026-12-01'])
            ->assertOk()->getContent();

        $this->assertStringContainsString('id="ends_on-error"', $html);
        $this->assertMatchesRegularExpression('/<option value="'.$program->id.'"[^>]*selected[^>]*>\s*Profile Program\s*<\/option>/', $html);
        $this->assertSame(0, WorkoutAssignment::query()->count());
    }

    public function test_the_schedule_form_explains_a_reversed_range_under_the_to_field(): void
    {
        $coach = $this->createCoach();
        $trainee = $this->createTrainee();
        $this->linkCoach($coach, $trainee);
        $assignment = $this->makeAssignment($coach, $trainee, $this->makeProgram($coach));
        $from = now()->addDays(10)->toDateString();
        $to = now()->addDays(5)->toDateString();

        $html = $this->actingAs($coach)->from("/coach/trainees/{$trainee->id}")->followingRedirects()
            ->post("/coach/trainees/{$trainee->id}/schedule/generate", ['assignment_id' => $assignment->id, 'from' => $from, 'to' => $to])
            ->assertOk()->getContent();

        $this->assertStringContainsString('id="gen_to-error"', $html);
        $this->assertMatchesRegularExpression('/<input[^>]*name="to"[^>]*value="'.$to.'"|<input[^>]*value="'.$to.'"[^>]*name="to"/s', $html);
    }
}
