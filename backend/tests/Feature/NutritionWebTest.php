<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\NutritionPlan;
use App\Models\User;
use Carbon\CarbonImmutable;
use Tests\Concerns\CreatesTrainingData;
use Tests\Concerns\CreatesUsers;

/** M7 web: coach nutrition panel and the read-only admin audit view. */
class NutritionWebTest extends FeatureTestCase
{
    use CreatesTrainingData;
    use CreatesUsers;

    private User $coach;

    private User $trainee;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo(CarbonImmutable::parse('2026-11-04 12:00:00', 'UTC'));
        $this->coach = $this->createCoach();
        $this->trainee = $this->createTrainee(['email_verified_at' => now()]);
        $this->linkCoach($this->coach, $this->trainee);
    }

    /** @return array<string, mixed> */
    private function payload(array $overrides = []): array
    {
        return array_replace([
            'title' => 'Web plan',
            'is_active' => '1',
            'days' => [['day_of_week' => '', 'meals' => [['name' => 'Breakfast', 'meal_time' => '08:00', 'sort_order' => 0, 'items' => [
                ['food_name' => 'Eggs', 'quantity' => '2', 'unit' => 'piece', 'kcal' => '156.5', 'protein_g' => '12.6', 'carbs_g' => '', 'fat_g' => '10.6', 'sort_order' => 0],
            ]]]]],
        ], $overrides);
    }

    private function storePlan(): NutritionPlan
    {
        $this->actingAs($this->coach)->post("/coach/trainees/{$this->trainee->id}/nutrition", $this->payload())->assertRedirect();

        return NutritionPlan::query()->firstOrFail();
    }

    public function test_coach_creates_edits_toggles_and_deletes_a_plan_on_the_web(): void
    {
        $plan = $this->storePlan();
        $this->assertSame($this->coach->id, $plan->coach_id);
        $this->assertSame(0.0, (float) $plan->days->first()->meals->first()->items->first()->carbs_g);

        $this->actingAs($this->coach)->get("/coach/trainees/{$this->trainee->id}")->assertOk()
            ->assertSee('Nutrition Plans')->assertSee('Web plan')->assertSee('156.5 kcal');
        $this->actingAs($this->coach)->get("/coach/trainees/{$this->trainee->id}/nutrition/{$plan->id}/edit")->assertOk()->assertSee('Web plan');

        $this->actingAs($this->coach)->put("/coach/trainees/{$this->trainee->id}/nutrition/{$plan->id}", $this->payload(['title' => 'Edited web plan']))->assertRedirect();
        $this->assertSame('Edited web plan', $plan->fresh()->title);

        $this->actingAs($this->coach)->post("/coach/trainees/{$this->trainee->id}/nutrition/{$plan->id}/deactivate")->assertRedirect();
        $this->assertFalse($plan->fresh()->is_active);
        $this->actingAs($this->coach)->post("/coach/trainees/{$this->trainee->id}/nutrition/{$plan->id}/activate")->assertRedirect();
        $this->assertTrue($plan->fresh()->is_active);

        $this->actingAs($this->coach)->delete("/coach/trainees/{$this->trainee->id}/nutrition/{$plan->id}")->assertRedirect();
        $this->assertSoftDeleted('nutrition_plans', ['id' => $plan->id]);
    }

    public function test_the_panel_needs_the_nutrition_service(): void
    {
        $workoutOnly = $this->createCoach();
        $other = $this->createTrainee(['email_verified_at' => now()]);
        $this->linkCoach($workoutOnly, $other, services: ['workout']);
        $this->storePlan();

        $this->actingAs($workoutOnly)->get("/coach/trainees/{$other->id}")->assertOk()->assertDontSee('Nutrition Plans');
        $this->actingAs($workoutOnly)->get("/coach/trainees/{$other->id}/nutrition/create")->assertNotFound();
        $this->actingAs($workoutOnly)->post("/coach/trainees/{$other->id}/nutrition", $this->payload())->assertNotFound();
        $this->assertSame(1, NutritionPlan::query()->count());
    }

    public function test_another_coach_cannot_touch_the_plan_on_the_web(): void
    {
        $plan = $this->storePlan();
        $second = $this->createCoach();
        $this->linkCoach($second, $this->trainee);

        $this->actingAs($second)->get("/coach/trainees/{$this->trainee->id}")->assertOk()->assertDontSee('Web plan');
        $this->actingAs($second)->get("/coach/trainees/{$this->trainee->id}/nutrition/{$plan->id}/edit")->assertNotFound();
        $this->actingAs($second)->put("/coach/trainees/{$this->trainee->id}/nutrition/{$plan->id}", $this->payload(['title' => 'Hijack']))->assertNotFound();
        $this->actingAs($second)->delete("/coach/trainees/{$this->trainee->id}/nutrition/{$plan->id}")->assertNotFound();
        $this->actingAs($second)->post("/coach/trainees/{$this->trainee->id}/nutrition/{$plan->id}/deactivate")->assertNotFound();
        $this->assertSame('Web plan', $plan->fresh()->title);
    }

    public function test_expired_coach_subscription_cannot_write_on_the_web(): void
    {
        $plan = $this->storePlan();
        $this->expireSubscriptions($this->coach);

        $this->actingAs($this->coach)->get("/coach/trainees/{$this->trainee->id}")->assertOk()->assertSee('Web plan');
        $this->actingAs($this->coach)->get("/coach/trainees/{$this->trainee->id}/nutrition/{$plan->id}/edit")->assertOk();
        $this->actingAs($this->coach)->post("/coach/trainees/{$this->trainee->id}/nutrition", $this->payload())->assertRedirect();
        $this->actingAs($this->coach)->put("/coach/trainees/{$this->trainee->id}/nutrition/{$plan->id}", $this->payload(['title' => 'Late']))->assertRedirect();
        $this->actingAs($this->coach)->delete("/coach/trainees/{$this->trainee->id}/nutrition/{$plan->id}")->assertRedirect();

        $this->assertSame(1, NutritionPlan::query()->count());
        $this->assertSame('Web plan', $plan->fresh()->title);
    }

    public function test_the_builder_page_has_nonce_script_and_no_inline_handlers_or_styles(): void
    {
        $html = $this->actingAs($this->coach)->get("/coach/trainees/{$this->trainee->id}/nutrition/create")->assertOk()->getContent();
        $form = (string) file_get_contents(resource_path('views/coach/nutrition/form.blade.php'));
        $panel = (string) file_get_contents(resource_path('views/coach/nutrition/panel.blade.php'));

        preg_match_all('/<script\b[^>]*>/i', $html, $scripts);
        $this->assertNotEmpty($scripts[0]);
        foreach ($scripts[0] as $tag) {
            $this->assertStringContainsString('nonce=', $tag);
        }

        foreach ([$form, $panel] as $source) {
            $this->assertDoesNotMatchRegularExpression('/\son[a-z]+\s*=/i', $source);
            $this->assertDoesNotMatchRegularExpression('/\sstyle\s*=/i', $source);
            $this->assertDoesNotMatchRegularExpression('/<style\b/i', $source);
            $this->assertStringNotContainsString('javascript:', $source);
            $this->assertDoesNotMatchRegularExpression('/[\'"]style[\'"]\s*:/', $source);
        }
    }

    public function test_admin_audit_view_is_read_only_and_audited(): void
    {
        $plan = $this->storePlan();
        $admin = $this->createSuperAdmin();

        $this->actingAs($admin)->get('/admin/nutrition-plans')->assertOk()->assertSee('Web plan');
        $this->actingAs($admin)->get("/admin/nutrition-plans/{$plan->id}")->assertOk()->assertSee('Eggs')->assertSee('Every day');

        $log = AuditLog::query()->where('action', 'admin.nutrition_viewed')->firstOrFail();
        $this->assertSame($admin->id, $log->actor_user_id);
        $this->assertStringNotContainsString('Web plan', json_encode($log->metadata));

        foreach (['post', 'put', 'patch', 'delete'] as $verb) {
            $this->actingAs($admin)->{$verb}("/admin/nutrition-plans/{$plan->id}")->assertStatus(405);
        }
        $this->actingAs($admin)->post('/admin/nutrition-plans', $this->payload())->assertStatus(405);
    }

    public function test_the_admin_view_is_forbidden_to_coaches_and_trainees(): void
    {
        $plan = $this->storePlan();

        foreach ([$this->coach, $this->trainee] as $user) {
            $this->actingAs($user)->get('/admin/nutrition-plans')->assertForbidden();
            $this->actingAs($user)->get("/admin/nutrition-plans/{$plan->id}")->assertForbidden();
        }
        auth()->logout();
        $this->get('/admin/nutrition-plans')->assertRedirect();
    }

    public function test_admin_view_shows_soft_deleted_history(): void
    {
        $plan = $this->storePlan();
        $this->actingAs($this->coach)->put("/coach/trainees/{$this->trainee->id}/nutrition/{$plan->id}", $this->payload([
            'days' => [['day_of_week' => '3', 'meals' => [['name' => 'Dinner', 'items' => [['food_name' => 'Fish', 'quantity' => '1', 'unit' => 'serving', 'kcal' => '300']]]]]],
        ]))->assertRedirect();
        $admin = $this->createSuperAdmin();

        $this->actingAs($admin)->get("/admin/nutrition-plans/{$plan->id}")->assertOk()
            ->assertSee('Eggs')->assertSee('Fish')->assertSee('removed');
    }
}
