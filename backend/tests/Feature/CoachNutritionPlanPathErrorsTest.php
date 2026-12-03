<?php

namespace Tests\Feature;

use App\Models\NutritionPlan;
use App\Models\User;
use Tests\Concerns\CreatesTrainingData;
use Tests\Concerns\CreatesUsers;

/** E2E 2026-12-03: a day without meals was reported as "الحقل days.0.meals مطلوب." in the banner only. */
class CoachNutritionPlanPathErrorsTest extends FeatureTestCase
{
    use CreatesTrainingData;
    use CreatesUsers;

    private function builder(string $html): array
    {
        $this->assertSame(1, preg_match('#<script type="application/json" id="builder-data"[^>]*>(.*?)</script>#s', $html, $m));

        return json_decode($m[1], true);
    }

    /** @return array{0: User, 1: User} */
    private function linked(): array
    {
        $coach = $this->createCoach();
        $trainee = $this->createTrainee();
        $this->linkCoach($coach, $trainee);

        return [$coach, $trainee];
    }

    public function test_a_day_without_meals_and_a_meal_without_foods_are_explained_in_arabic_inside_the_builder(): void
    {
        [$coach, $trainee] = $this->linked();

        $html = $this->actingAs($coach)->withUnencryptedCookie('omr_locale', 'ar')
            ->from("/coach/trainees/{$trainee->id}/nutrition/create")->followingRedirects()
            ->post("/coach/trainees/{$trainee->id}/nutrition", ['title' => 'QA plan', 'is_active' => '1', 'days' => [
                ['day_of_week' => '1'],
                ['day_of_week' => '2', 'meals' => [['name' => 'Breakfast']]],
            ]])
            ->assertOk()->getContent();

        $day = 'أضف وجبة واحدة على الأقل لهذا اليوم.';
        $meal = 'أضف طعاماً واحداً على الأقل لهذه الوجبة.';
        $this->assertStringContainsString('<div>'.$day.'</div>', $html);
        $this->assertStringContainsString('<div>'.$meal.'</div>', $html);
        $this->assertSame(['days.0.meals' => $day, 'days.1.meals.0.items' => $meal], $this->builder($html)['pathErrors']);
        $this->assertDoesNotMatchRegularExpression('/days\.\d+\.meals/', strip_tags(preg_replace('#<script.*?</script>#s', '', $html)));
        $this->assertSame(0, NutritionPlan::query()->count());
    }

    public function test_the_api_names_the_problem_instead_of_the_field_path(): void
    {
        [$coach, $trainee] = $this->linked();

        $this->actingAs($coach, 'sanctum')
            ->postJson("/api/v1/coach/trainees/{$trainee->id}/nutrition-plans", ['title' => 'QA plan', 'days' => [['day_of_week' => 1]]])
            ->assertUnprocessable()
            ->assertJsonPath('errors', fn ($errors) => ($errors['days.0.meals'][0] ?? null) === 'Add at least one meal to this day.');
    }

    /** E2E 2026-12-03: the food unit dropdown listed English codes ("piece", "cup") in the Arabic form. */
    public function test_the_unit_options_are_labelled_in_arabic_and_keep_their_codes(): void
    {
        [$coach, $trainee] = $this->linked();

        $html = $this->actingAs($coach)->withUnencryptedCookie('omr_locale', 'ar')->get("/coach/trainees/{$trainee->id}/nutrition/create")->assertOk()->getContent();
        $builder = $this->builder($html);

        $this->assertContains('piece', $builder['units']);
        $this->assertSame('قطعة', $builder['unitLabels']['piece']);
        $this->assertSame('جم', $builder['unitLabels']['g']);
        $this->assertSame('ملعقة كبيرة', $builder['unitLabels']['tbsp']);
    }
}
