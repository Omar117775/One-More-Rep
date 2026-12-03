<?php

namespace Tests\Feature;

use App\Models\WorkoutProgram;
use Tests\Concerns\CreatesTrainingData;
use Tests\Concerns\CreatesUsers;

/** E2E 2026-12-03: a day without exercises was reported as "الحقل days.0.exercises مطلوب." in the banner only. */
class CoachProgramDayErrorsTest extends FeatureTestCase
{
    use CreatesTrainingData;
    use CreatesUsers;

    public function test_a_day_without_exercises_is_explained_in_arabic_in_the_banner_and_inside_the_day(): void
    {
        $html = $this->actingAs($this->createCoach())->withUnencryptedCookie('omr_locale', 'ar')
            ->from('/coach/programs/create')->followingRedirects()
            ->post('/coach/programs', ['name' => 'QA program', 'is_active' => '1', 'days' => [['day_number' => 1, 'name' => 'Chest day']]])
            ->assertOk()->getContent();

        $message = 'أضف تمريناً واحداً على الأقل لهذا اليوم.';
        $this->assertStringContainsString('<div>'.$message.'</div>', $html);
        $this->assertSame(1, preg_match('#<script type="application/json" id="builder-data"[^>]*>(.*?)</script>#s', $html, $m));
        $builder = json_decode($m[1], true);
        $this->assertSame(['0' => $message], $builder['dayErrors']);
        $this->assertSame('Chest day', $builder['days'][0]['name']);
        $this->assertStringNotContainsString('days.0.exercises', $html);
    }

    public function test_the_api_names_the_problem_instead_of_the_field_path(): void
    {
        $this->actingAs($this->createCoach(), 'sanctum')
            ->postJson('/api/v1/coach/programs', ['name' => 'QA program', 'days' => [['day_number' => 1, 'name' => 'Chest day']]])
            ->assertUnprocessable()
            ->assertJsonPath('errors', fn ($errors) => ($errors['days.0.exercises'][0] ?? null) === 'Add at least one exercise to this day.');
    }

    /** E2E 2026-12-03: a planned cardio note was rendered under the "Rest (s)" column. */
    public function test_a_cardio_note_sits_under_the_activity_and_not_in_the_rest_column(): void
    {
        $coach = $this->createCoach();
        $exercise = $this->makeExercise();
        $this->actingAs($coach)->post('/coach/programs', ['name' => 'QA program', 'is_active' => '1', 'days' => [[
            'day_number' => 1, 'name' => 'Chest day',
            'exercises' => [['exercise_id' => $exercise->id, 'sort_order' => 0, 'target_sets' => 3, 'target_reps_min' => 8, 'target_reps_max' => 12]],
            'cardio_items' => [['sort_order' => 0, 'activity_type' => 'running', 'target_duration_seconds' => 600, 'notes' => 'Warm-up note']],
        ]]])->assertSessionHasNoErrors()->assertRedirect();
        $program = WorkoutProgram::query()->where('name', 'QA program')->firstOrFail();

        $html = $this->actingAs($coach)->get("/coach/programs/{$program->id}")->assertOk()->getContent();

        $this->assertMatchesRegularExpression('#<td>\s*<span class="badge badge-gold">[^<]*</span>[^<]*<div class="muted fs-secondary">Warm-up note</div>\s*</td>\s*<td>—</td><td>—</td><td>—</td>\s*<td>600</td>\s*<td>—</td>\s*<td>—</td>#u', $html);
    }
}
