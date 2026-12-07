<?php

namespace Tests\Feature;

use App\Models\AiConversation;
use App\Models\AiMessage;
use App\Models\Exercise;
use App\Models\Food;
use App\Models\NutritionItem;
use App\Models\NutritionPlan;
use App\Models\User;
use App\Models\WorkoutAssignment;
use App\Models\WorkoutDayExercise;
use App\Models\WorkoutProgram;
use App\Services\Training\WorkoutProgramService;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\CreatesFoods;
use Tests\Concerns\CreatesTrainingData;
use Tests\Concerns\CreatesUsers;
use Tests\Concerns\FakesAi;

/** P9: saving Spartan AI plans as the trainee's own program / nutrition plan. */
class AiAdoptionTest extends FeatureTestCase
{
    use CreatesFoods;
    use CreatesTrainingData;
    use CreatesUsers;
    use FakesAi;

    private User $trainee;

    protected function setUp(): void
    {
        parent::setUp();

        $this->enableGroq();
        config(['ai.limits.per_minute' => 1000, 'ai.limits.per_day' => 10000, 'ai.limits.global_per_minute' => 10000, 'ai.limits.global_per_day' => 100000]);
        $this->trainee = $this->createTrainee();
        Sanctum::actingAs($this->trainee);
        $this->seedPlanFoods();
    }

    private function planMessage(string $intent, ?array $plan = null, ?User $as = null): int
    {
        if ($as !== null) {
            Sanctum::actingAs($as);
        }

        $conversation = (int) $this->postJson('/api/v1/ai/conversations', [])->assertCreated()->json('data.id');
        $plan ??= $intent === 'workout_plan' ? $this->workoutPlanData() : $this->nutritionPlanData();
        $this->fakeGroq($this->classification(), $this->completion(json_encode($plan)));

        return (int) $this->postJson("/api/v1/ai/conversations/{$conversation}/messages", ['content' => 'Plan my training week', 'intent' => $intent])
            ->assertCreated()->assertJsonPath('data.kind', $intent)->json('data.id');
    }

    // ------------------------------------------------------------ workout

    public function test_adopting_a_workout_plan_creates_an_own_program_with_exact_targets(): void
    {
        $bench = $this->makeExercise(['name' => 'Barbell Bench Press']);
        $message = $this->planMessage('workout_plan');

        $response = $this->postJson("/api/v1/ai/messages/{$message}/adopt-workout")
            ->assertCreated()
            ->assertJsonPath('data.owner_type', 'trainee')
            ->assertJsonPath('data.origin', 'ai')
            ->assertJsonPath('data.trainee_owner_id', $this->trainee->id)
            ->assertJsonPath('data.coach_id', null)
            ->assertJsonPath('data.name', 'Push Pull 2-Day')
            ->assertJsonPath('data.is_active', true)
            ->assertJsonCount(2, 'data.days');

        $program = WorkoutProgram::query()->findOrFail($response->json('data.id'));
        $this->assertSame('ai', $program->origin);
        $this->assertStringContainsString('Push / Pull', (string) $program->description);

        $days = $program->days()->with('exercises.exercise')->get();
        $this->assertSame([1, 3], $days->pluck('day_number')->all());
        $this->assertSame(['Push', 'Pull'], $days->pluck('name')->all());

        [$first, $second] = $days[0]->exercises->all();
        $this->assertSame($bench->id, $first->exercise_id, 'case-insensitive catalog match');
        $this->assertSame([4, 6, 8, 120, 'Control the bar.'], [$first->target_sets, $first->target_reps_min, $first->target_reps_max, $first->rest_seconds, $first->notes]);

        $custom = $second->exercise;
        $this->assertSame('Sandbag Slam', $custom->name);
        $this->assertFalse($custom->is_public);
        $this->assertSame($this->trainee->id, $custom->created_by);
        $this->assertSame([3, 12, 12, 45, 'Explosive.'], [$second->target_sets, $second->target_reps_min, $second->target_reps_max, $second->rest_seconds, $second->notes]);

        $third = $days[1]->exercises->first();
        $this->assertSame($custom->id, $third->exercise_id, 'the same custom exercise is reused');
        $this->assertSame([2, 10, 15, 60], [$third->target_sets, $third->target_reps_min, $third->target_reps_max, $third->rest_seconds]);

        $this->assertSame(2, Exercise::query()->count());
        $this->assertSame(3, WorkoutDayExercise::query()->count());

        $assignment = WorkoutAssignment::query()->where('workout_program_id', $program->id)->sole();
        $this->assertSame($this->trainee->id, $assignment->trainee_id);
        $this->assertSame($this->trainee->id, $assignment->assigned_by);

        $this->assertDatabaseHas('ai_plan_adoptions', ['ai_message_id' => $message, 'user_id' => $this->trainee->id, 'plan_type' => 'workout', 'workout_program_id' => $program->id]);
        $audit = DB::table('audit_logs')->where('action', 'ai.plan_adopted')->sole();
        $this->assertSame($this->trainee->id, (int) $audit->actor_user_id);
        $this->assertStringNotContainsString('Push Pull', (string) $audit->metadata);
        $this->assertStringNotContainsString('Sandbag', (string) $audit->metadata);
    }

    public function test_a_duration_catalog_exercise_is_not_used_for_rep_targets(): void
    {
        $plank = $this->makeExercise(['name' => 'Sandbag Slam', 'metric_type' => 'duration']);
        $message = $this->planMessage('workout_plan');

        $this->postJson("/api/v1/ai/messages/{$message}/adopt-workout")->assertCreated();

        $used = WorkoutDayExercise::query()->pluck('exercise_id')->unique()->all();
        $this->assertNotContains($plank->id, $used);
        $this->assertSame(2, Exercise::query()->where('is_public', false)->count());
    }

    public function test_workout_adoption_is_idempotent(): void
    {
        $message = $this->planMessage('workout_plan');

        $id = $this->postJson("/api/v1/ai/messages/{$message}/adopt-workout")->assertCreated()->json('data.id');
        $again = $this->postJson("/api/v1/ai/messages/{$message}/adopt-workout")->assertOk()->assertJsonPath('data.id', $id)->assertJsonPath('data.origin', 'ai');

        $this->assertCount(2, $again->json('data.days'));
        $this->assertSame(1, WorkoutProgram::query()->count());
        $this->assertSame(1, WorkoutAssignment::query()->count());
        $this->assertDatabaseCount('ai_plan_adoptions', 1);
        $this->assertSame(1, DB::table('audit_logs')->where('action', 'ai.plan_adopted')->count());
    }

    public function test_the_active_program_cap_applies_and_nothing_is_saved(): void
    {
        $message = $this->planMessage('workout_plan');

        foreach (range(1, WorkoutProgramService::MAX_ACTIVE_OWN_PROGRAMS) as $i) {
            WorkoutProgram::query()->create([
                'owner_type' => 'trainee', 'trainee_owner_id' => $this->trainee->id, 'name' => "P{$i}", 'is_active' => true,
            ]);
        }

        $this->postJson("/api/v1/ai/messages/{$message}/adopt-workout")->assertStatus(422)->assertJsonValidationErrors('name');
        $this->assertDatabaseCount('ai_plan_adoptions', 0);
        $this->assertSame(WorkoutProgramService::MAX_ACTIVE_OWN_PROGRAMS, WorkoutProgram::query()->count());
        $this->assertSame(0, Exercise::query()->count(), 'no custom exercise is left behind');
    }

    public function test_adoption_needs_a_current_trainee_subscription(): void
    {
        $message = $this->planMessage('workout_plan');
        $this->expireSubscriptions($this->trainee);

        $this->postJson("/api/v1/ai/messages/{$message}/adopt-workout")->assertForbidden()->assertJsonPath('code', 'subscription_expired');
        $this->assertSame(0, WorkoutProgram::query()->count());
    }

    public function test_stored_plans_are_revalidated_at_adopt_time(): void
    {
        $message = $this->planMessage('workout_plan');

        $tampered = $this->workoutPlanData();
        $tampered['days'][0]['exercises'][0]['sets'] = 99;
        DB::table('ai_messages')->where('id', $message)->update(['structured' => json_encode($tampered)]);
        $this->postJson("/api/v1/ai/messages/{$message}/adopt-workout")->assertStatus(422)->assertJsonPath('code', 'ai_invalid_output');

        $unsafe = $this->workoutPlanData();
        $unsafe['days'][0]['exercises'][0]['notes'] = 'Run an anavar cycle.';
        DB::table('ai_messages')->where('id', $message)->update(['structured' => json_encode($unsafe)]);
        $this->postJson("/api/v1/ai/messages/{$message}/adopt-workout")->assertStatus(422)->assertJsonPath('code', 'ai_invalid_output');

        $this->assertSame(0, WorkoutProgram::query()->count());
        $this->assertDatabaseCount('ai_plan_adoptions', 0);
    }

    public function test_wrong_kind_of_message_is_a_422_and_a_user_turn_is_a_404(): void
    {
        $workout = $this->planMessage('workout_plan');
        $nutrition = $this->planMessage('nutrition_plan');
        $userTurn = (int) AiMessage::query()->where('role', 'user')->value('id');

        $this->postJson("/api/v1/ai/messages/{$nutrition}/adopt-workout")->assertStatus(422)->assertJsonValidationErrors('message');
        $this->postJson("/api/v1/ai/messages/{$workout}/adopt-nutrition")->assertStatus(422)->assertJsonValidationErrors('message');
        $this->postJson("/api/v1/ai/messages/{$userTurn}/adopt-workout")->assertNotFound();
        $this->postJson('/api/v1/ai/messages/999999/adopt-workout')->assertNotFound();
        $this->postJson('/api/v1/ai/messages/abc/adopt-workout')->assertNotFound();
    }

    public function test_another_users_message_is_an_identical_404_and_creates_nothing(): void
    {
        $owner = $this->createTrainee();
        $workout = $this->planMessage('workout_plan', null, $owner);
        $nutrition = $this->planMessage('nutrition_plan', null, $owner);

        $other = $this->createTrainee();
        Sanctum::actingAs($other);

        $this->postJson("/api/v1/ai/messages/{$workout}/adopt-workout")->assertNotFound()->assertJsonPath('code', 'not_found');
        $this->postJson("/api/v1/ai/messages/{$nutrition}/adopt-nutrition")->assertNotFound();
        $this->postJson("/api/v1/ai/messages/{$workout}/adopt-nutrition")->assertNotFound();
        $this->postJson('/api/v1/ai/messages/999999/adopt-workout')->assertNotFound();

        $this->assertSame(0, WorkoutProgram::query()->count());
        $this->assertSame(0, NutritionPlan::query()->count());
        $this->assertDatabaseCount('ai_plan_adoptions', 0);
    }

    public function test_a_message_of_a_deleted_conversation_cannot_be_adopted(): void
    {
        $message = $this->planMessage('workout_plan');
        AiConversation::query()->delete();

        $this->postJson("/api/v1/ai/messages/{$message}/adopt-workout")->assertNotFound();
    }

    public function test_coach_programs_and_plans_are_untouched_by_adoption(): void
    {
        $coach = $this->createCoach();
        $this->linkCoach($coach, $this->trainee);
        $message = $this->planMessage('workout_plan');

        $this->postJson("/api/v1/ai/messages/{$message}/adopt-workout")->assertCreated();

        $program = WorkoutProgram::query()->sole();
        $this->assertNull($program->coach_id);
        $this->assertSame('trainee', $program->owner_type);
        $this->assertSame(0, WorkoutProgram::query()->ownedByCoach($coach->id)->count());

        Sanctum::actingAs($coach);
        $this->getJson('/api/v1/coach/programs')->assertOk()->assertJsonCount(0, 'data');
    }

    // ------------------------------------------------------------ nutrition

    public function test_adopting_a_nutrition_plan_creates_an_ai_source_plan_with_exact_totals(): void
    {
        $message = $this->planMessage('nutrition_plan');

        $response = $this->postJson("/api/v1/ai/messages/{$message}/adopt-nutrition")
            ->assertCreated()
            ->assertJsonPath('data.source', 'ai')
            ->assertJsonPath('data.trainee_id', $this->trainee->id)
            ->assertJsonPath('data.coach_id', null)
            ->assertJsonPath('data.title', 'Lean Gain 2000')
            ->assertJsonPath('data.is_active', true)
            ->assertJsonPath('data.every_day', true);

        // Totals are the catalog-computed values stored in the message (never model numbers).
        $structured = AiMessage::query()->findOrFail($message)->structured;
        $items = array_merge(...array_column($structured['days'][0]['meals'], 'items'));
        $this->assertSame(2006, $structured['daily_kcal']);
        $this->assertEquals(2006, $response->json('data.totals.kcal'));
        $this->assertEquals($structured['protein_g'], $response->json('data.totals.protein_g'));
        $this->assertEquals($structured['carbs_g'], $response->json('data.totals.carbs_g'));
        $this->assertEquals($structured['fat_g'], $response->json('data.totals.fat_g'));
        $this->assertEquals(round(array_sum(array_column($items, 'protein_g')), 1), $response->json('data.totals.protein_g'));
        $this->assertSame(9, $response->json('data.totals.item_count'));
        $this->assertStringContainsString(sprintf('Daily targets: 2006 kcal, protein %s g, carbs %s g, fat %s g.', $structured['protein_g'], $structured['carbs_g'], $structured['fat_g']), $response->json('data.notes'));

        $meals = $response->json('data.days.0.meals');
        $this->assertSame(['Breakfast', 'Lunch', 'Dinner', 'Snacks'], array_column($meals, 'name'));
        $this->assertSame('08:00', $meals[0]['meal_time']);
        $this->assertSame('Cooked eggs', $meals[0]['items'][1]['food_name']);
        $this->assertSame('piece', $meals[0]['items'][1]['unit']);
        $this->assertEquals(3, $meals[0]['items'][1]['quantity']);
        $this->assertEquals(215, $meals[0]['items'][1]['kcal']);

        $plan = NutritionPlan::query()->sole();
        $this->assertSame('ai', $plan->source->value);
        $this->assertNull($plan->relationship_id);
        $this->assertDatabaseHas('ai_plan_adoptions', ['ai_message_id' => $message, 'plan_type' => 'nutrition', 'nutrition_plan_id' => $plan->id]);
        $this->assertSame(1, DB::table('audit_logs')->where('action', 'ai.plan_adopted')->count());
    }

    public function test_adopted_items_are_linked_to_their_foods_with_server_computed_grams_and_macros(): void
    {
        $message = $this->planMessage('nutrition_plan');
        $structured = AiMessage::query()->findOrFail($message)->structured;
        $stored = array_merge(...array_column($structured['days'][0]['meals'], 'items'));

        $this->postJson("/api/v1/ai/messages/{$message}/adopt-nutrition")->assertCreated();

        $items = NutritionItem::query()->orderBy('id')->get();
        $this->assertCount(count($stored), $items);
        foreach ($items as $item) {
            $this->assertNotNull($item->food_id);
            $this->assertNotNull($item->grams);
            $this->assertNull($item->food_portion_id);
        }
        // Same numbers as the stored (catalog-computed) plan, now recomputed from the food rows.
        $this->assertEqualsWithDelta(array_sum(array_column($stored, 'kcal')), $items->sum('kcal'), 0.01);
        $this->assertEqualsWithDelta(array_sum(array_column($stored, 'protein_g')), $items->sum('protein_g'), 0.01);
    }

    public function test_adoption_recomputes_macros_from_the_food_and_falls_back_when_a_food_is_gone(): void
    {
        $message = $this->planMessage('nutrition_plan');
        $row = AiMessage::query()->findOrFail($message);
        $structured = $row->structured;
        // Tamper with the stored numbers of the first item and deactivate the food of the second one.
        $structured['days'][0]['meals'][0]['items'][0]['kcal'] = 1;
        $second = $structured['days'][0]['meals'][0]['items'][1];
        $row->forceFill(['structured' => $structured])->save();
        $first = $structured['days'][0]['meals'][0]['items'][0];
        Food::query()->whereKey($second['food_id'])->update(['is_active' => false]);

        $this->postJson("/api/v1/ai/messages/{$message}/adopt-nutrition")->assertCreated();

        $linked = NutritionItem::query()->where('food_id', $first['food_id'])->first();
        $this->assertGreaterThan(1, $linked->kcal);
        $fallback = NutritionItem::query()->where('food_name', $second['food'])->first();
        $this->assertNull($fallback->food_id);
        $this->assertNull($fallback->grams);
        $this->assertEquals($second['kcal'], $fallback->kcal);
    }

    public function test_legacy_nutrition_plans_with_model_numbers_are_not_adopted(): void
    {
        $message = $this->planMessage('nutrition_plan');
        $row = AiMessage::query()->findOrFail($message);
        $legacy = $row->structured;
        unset($legacy['nutrition_source'], $legacy['unmatched_items']);
        $row->forceFill(['structured' => $legacy])->save();

        $this->postJson("/api/v1/ai/messages/{$message}/adopt-nutrition")->assertStatus(409)->assertJsonPath('code', 'ai_plan_outdated');
        $this->assertSame(0, NutritionPlan::query()->count());
        $this->assertDatabaseCount('ai_plan_adoptions', 0);
    }

    public function test_adoption_stores_only_the_resolved_items_and_recomputed_totals(): void
    {
        // Stored totals are not trusted: a tampered daily_kcal is replaced by the sum of the stored items.
        $message = $this->planMessage('nutrition_plan');
        $row = AiMessage::query()->findOrFail($message);
        $structured = $row->structured;
        $structured['daily_kcal'] = 9999;
        $structured['unmatched_items'] = [['food' => 'Unobtainium stew', 'quantity' => 1, 'unit' => 'g']];
        $row->forceFill(['structured' => $structured])->save();

        $response = $this->postJson("/api/v1/ai/messages/{$message}/adopt-nutrition")->assertCreated();

        $this->assertEquals(2006, $response->json('data.totals.kcal'));
        $this->assertStringContainsString('Daily targets: 2006 kcal', $response->json('data.notes'));
    }

    public function test_nutrition_adoption_is_idempotent_and_a_spent_adoption_is_not_recreated(): void
    {
        $message = $this->planMessage('nutrition_plan');

        $id = $this->postJson("/api/v1/ai/messages/{$message}/adopt-nutrition")->assertCreated()->json('data.id');
        $this->postJson("/api/v1/ai/messages/{$message}/adopt-nutrition")->assertOk()->assertJsonPath('data.id', $id)->assertJsonPath('data.source', 'ai');
        $this->assertSame(1, NutritionPlan::query()->count());
        $this->assertDatabaseCount('ai_plan_adoptions', 1);

        $this->deleteJson("/api/v1/trainee/nutrition-plans/{$id}")->assertNoContent();
        $this->postJson("/api/v1/ai/messages/{$message}/adopt-nutrition")->assertStatus(422)->assertJsonValidationErrors('message');
        $this->assertSame(0, NutritionPlan::query()->count());
    }

    public function test_ai_plans_are_listed_and_editable_by_their_owner_but_clients_cannot_create_source_ai(): void
    {
        $message = $this->planMessage('nutrition_plan');
        $id = $this->postJson("/api/v1/ai/messages/{$message}/adopt-nutrition")->assertCreated()->json('data.id');

        $this->getJson('/api/v1/trainee/nutrition-plans')->assertOk()->assertJsonPath('data.0.id', $id)->assertJsonPath('data.0.source', 'ai');
        $this->getJson('/api/v1/trainee/nutrition-plans?source=ai')->assertOk()->assertJsonCount(1, 'data');
        $this->getJson("/api/v1/trainee/nutrition-plans/{$id}")->assertOk();
        $this->patchJson("/api/v1/trainee/nutrition-plans/{$id}", ['title' => 'My edited plan'])->assertOk()->assertJsonPath('data.source', 'ai')->assertJsonPath('data.title', 'My edited plan');

        $payload = ['title' => 'Sneaky', 'source' => 'ai', 'days' => $this->nutritionDays()];
        $this->postJson('/api/v1/trainee/nutrition-plans', $payload)->assertStatus(422)->assertJsonValidationErrors('source');
        $this->patchJson("/api/v1/trainee/nutrition-plans/{$id}", ['source' => 'trainee'])->assertStatus(422);
        $this->assertSame(1, NutritionPlan::query()->count());

        $other = $this->createTrainee();
        Sanctum::actingAs($other);
        $this->getJson("/api/v1/trainee/nutrition-plans/{$id}")->assertNotFound();
        $this->patchJson("/api/v1/trainee/nutrition-plans/{$id}", ['title' => 'Hijack'])->assertNotFound();
    }

    public function test_nutrition_plan_cap_applies_to_adoption(): void
    {
        $message = $this->planMessage('nutrition_plan');

        foreach (range(1, 20) as $i) {
            $this->postJson('/api/v1/trainee/nutrition-plans', ['title' => "Plan {$i}", 'days' => $this->nutritionDays()])->assertCreated();
        }

        $this->postJson("/api/v1/ai/messages/{$message}/adopt-nutrition")->assertStatus(422)->assertJsonValidationErrors('plan');
        $this->assertDatabaseCount('ai_plan_adoptions', 0);
    }

    public function test_nutrition_adoption_shares_the_nutrition_write_limiter(): void
    {
        $message = $this->planMessage('nutrition_plan');

        foreach (range(1, 30) as $ignored) {
            $this->postJson("/api/v1/ai/messages/{$message}/adopt-nutrition");
        }

        $this->postJson("/api/v1/ai/messages/{$message}/adopt-nutrition")->assertStatus(429)->assertJsonPath('code', 'too_many_requests');
    }

    /** @return list<array<string, mixed>> */
    private function nutritionDays(): array
    {
        return [['day_of_week' => null, 'meals' => [['name' => 'Breakfast', 'items' => [
            ['food_name' => 'Oats', 'quantity' => 80, 'unit' => 'g', 'kcal' => 300],
        ]]]]];
    }
}
