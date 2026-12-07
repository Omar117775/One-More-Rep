<?php

namespace Tests\Feature;

use App\Models\Food;
use App\Models\NutritionItem;
use App\Models\NutritionPlan;
use App\Models\User;
use App\Services\Nutrition\Food\FoodPickerSearch;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Schema;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\CreatesFoods;
use Tests\Concerns\CreatesTrainingData;
use Tests\Concerns\CreatesUsers;

/** "Available meals": plan items that reference a food (server-computed macros), the picker search and the dashboard builder. */
class NutritionFoodItemsTest extends FeatureTestCase
{
    use CreatesFoods;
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

    /** @param  list<array<string, mixed>>  $items */
    private function payload(array $items): array
    {
        return ['title' => 'Food plan', 'days' => [['day_of_week' => null, 'meals' => [['name' => 'Lunch', 'sort_order' => 0, 'items' => $items]]]]];
    }

    private function coachUrl(?User $trainee = null): string
    {
        return '/api/v1/coach/trainees/'.($trainee ?? $this->trainee)->id.'/nutrition-plans';
    }

    /** 200 kcal / 10 P / 20 C / 5 F per 100 g, portion "Cup" of 50 g. */
    private function rice(array $overrides = []): Food
    {
        return $this->makeFood($overrides + ['name_en' => 'Rice cooked', 'name_ar' => 'أرز مطبوخ', 'kcal' => 200, 'protein_g' => 10, 'carbs_g' => 20, 'fat_g' => 5]);
    }

    public function test_the_migration_adds_the_food_reference_columns(): void
    {
        $this->assertTrue(Schema::hasColumns('nutrition_items', ['food_id', 'food_portion_id', 'grams']));
    }

    public function test_macros_are_computed_by_the_server_and_client_values_are_ignored(): void
    {
        $food = $this->rice();
        $cup = $this->makePortion($food, 'Cup', 50);
        Sanctum::actingAs($this->coach);

        $response = $this->postJson($this->coachUrl(), $this->payload([
            ['food_id' => $food->id, 'food_portion_id' => $cup->id, 'quantity' => 3, 'food_name' => 'Hacked', 'unit' => 'kg', 'kcal' => 9999, 'protein_g' => 999, 'carbs_g' => 999, 'fat_g' => 999],
            ['food_id' => $food->id, 'grams' => 250.5, 'kcal' => 1],
        ]))->assertCreated();

        $items = $response->json('data.days.0.meals.0.items');
        $this->assertSame('Rice cooked', $items[0]['food_name']);
        $this->assertSame($food->id, $items[0]['food_id']);
        $this->assertSame($cup->id, $items[0]['food_portion_id']);
        $this->assertEquals(150, $items[0]['grams']);
        $this->assertEquals(300, $items[0]['kcal']);
        $this->assertEquals(15, $items[0]['protein_g']);
        $this->assertEquals(30, $items[0]['carbs_g']);
        $this->assertEquals(7.5, $items[0]['fat_g']);
        $this->assertSame('serving', $items[0]['unit']);
        $this->assertEquals(3, $items[0]['quantity']);

        $this->assertEquals(250.5, $items[1]['grams']);
        $this->assertEquals(501, $items[1]['kcal']);
        $this->assertSame('g', $items[1]['unit']);
        $this->assertNull($items[1]['food_portion_id']);
    }

    public function test_the_trainee_can_add_foods_to_their_own_plan(): void
    {
        $food = $this->rice();
        Sanctum::actingAs($this->trainee);

        $this->postJson('/api/v1/trainee/nutrition-plans', $this->payload([['food_id' => $food->id, 'grams' => 100, 'kcal' => 1]]))
            ->assertCreated()->assertJsonPath('data.days.0.meals.0.items.0.kcal', 200);
    }

    public function test_a_portion_of_another_food_is_rejected(): void
    {
        $food = $this->rice();
        $other = $this->makeFood(['name_en' => 'Bread']);
        $foreign = $this->makePortion($other, 'Slice', 30);
        Sanctum::actingAs($this->coach);

        $this->postJson($this->coachUrl(), $this->payload([['food_id' => $food->id, 'food_portion_id' => $foreign->id, 'quantity' => 1]]))
            ->assertUnprocessable()->assertJsonValidationErrors(['days.0.meals.0.items.0.food_portion_id']);
        $this->assertSame(0, NutritionPlan::query()->count());
    }

    public function test_unpublished_deleted_or_unknown_foods_are_rejected(): void
    {
        $inactive = $this->rice(['is_active' => false]);
        $deleted = $this->makeFood(['name_en' => 'Gone']);
        $deleted->delete();
        Sanctum::actingAs($this->coach);

        foreach ([$inactive->id, $deleted->id, 999999] as $id) {
            $this->postJson($this->coachUrl(), $this->payload([['food_id' => $id, 'grams' => 100]]))
                ->assertUnprocessable()->assertJsonValidationErrors(['days.0.meals.0.items.0.food_id']);
        }
        $this->assertSame(0, NutritionPlan::query()->count());
    }

    public function test_the_amount_is_bounded_and_required(): void
    {
        $food = $this->rice();
        $cup = $this->makePortion($food, 'Cup', 500);
        Sanctum::actingAs($this->coach);

        $this->postJson($this->coachUrl(), $this->payload([['food_id' => $food->id, 'grams' => 20001]]))->assertUnprocessable();
        $this->postJson($this->coachUrl(), $this->payload([['food_id' => $food->id, 'grams' => 0]]))->assertUnprocessable();
        $this->postJson($this->coachUrl(), $this->payload([['food_id' => $food->id]]))->assertUnprocessable()->assertJsonValidationErrors(['days.0.meals.0.items.0.grams']);
        $this->postJson($this->coachUrl(), $this->payload([['food_id' => $food->id, 'food_portion_id' => $cup->id, 'quantity' => 41]]))
            ->assertUnprocessable()->assertJsonValidationErrors(['days.0.meals.0.items.0.quantity']);
    }

    public function test_free_text_items_keep_working_and_have_no_food_reference(): void
    {
        Sanctum::actingAs($this->coach);

        $response = $this->postJson($this->coachUrl(), $this->payload([
            ['food_name' => 'Home stew', 'quantity' => 1, 'unit' => 'serving', 'kcal' => 420.5, 'protein_g' => 30],
        ]))->assertCreated();

        $this->assertNull($response->json('data.days.0.meals.0.items.0.food_id'));
        $this->assertNull($response->json('data.days.0.meals.0.items.0.grams'));
        $this->assertEquals(420.5, $response->json('data.days.0.meals.0.items.0.kcal'));
        $this->postJson($this->coachUrl(), $this->payload([['quantity' => 1, 'unit' => 'g', 'kcal' => 10]]))->assertUnprocessable()->assertJsonValidationErrors(['days.0.meals.0.items.0.food_name']);
    }

    public function test_editing_a_plan_recomputes_food_items(): void
    {
        $food = $this->rice();
        Sanctum::actingAs($this->coach);
        $id = $this->postJson($this->coachUrl(), $this->payload([['food_id' => $food->id, 'grams' => 100]]))->assertCreated()->json('data.id');

        $this->patchJson($this->coachUrl()."/{$id}", $this->payload([['food_id' => $food->id, 'grams' => 200, 'kcal' => 5]]))
            ->assertOk()->assertJsonPath('data.days.0.meals.0.items.0.kcal', 400);
        $this->assertSame(1, NutritionItem::query()->count());
    }

    public function test_the_item_name_is_a_snapshot_in_the_current_locale(): void
    {
        $food = $this->rice();
        Sanctum::actingAs($this->coach);

        $this->postJson($this->coachUrl(), $this->payload([['food_id' => $food->id, 'grams' => 100]]), ['Accept-Language' => 'ar'])
            ->assertCreated()->assertJsonPath('data.days.0.meals.0.items.0.food_name', 'أرز مطبوخ');
    }

    public function test_a_coach_cannot_edit_the_plan_of_an_unassigned_trainee(): void
    {
        $food = $this->rice();
        $stranger = $this->createTrainee(['email_verified_at' => now()]);
        Sanctum::actingAs($this->coach);

        $this->postJson($this->coachUrl($stranger), $this->payload([['food_id' => $food->id, 'grams' => 100]]))->assertForbidden();
        $this->assertSame(0, NutritionPlan::query()->count());

        $this->actingAs($this->coach)->post("/coach/trainees/{$stranger->id}/nutrition", $this->payload([['food_id' => $food->id, 'grams' => 100]]))->assertNotFound();
        $this->assertSame(0, NutritionPlan::query()->count());
    }

    // ------------------------------------------------------------------ picker search

    /** @return list<string> */
    private function picker(string $query): array
    {
        return collect($this->getJson('/api/v1/foods/picker?'.$query)->assertOk()->json('data'))->pluck('name_en')->all();
    }

    public function test_the_picker_finds_foods_in_english_and_arabic_with_aliases_and_normalization(): void
    {
        $rice = $this->makeFood(['name_en' => 'Rice', 'name_ar' => 'أرز أبيض']);
        $this->makeAlias($rice, 'رُز', 'ar-EG');
        $this->makeAlias($rice, 'roz', 'en');
        $this->makeFood(['name_en' => 'Beans', 'name_ar' => 'فول']);
        $chicken = $this->makeFood(['name_en' => 'Chicken breast', 'name_ar' => 'صدر دجاج']);
        $this->makePortion($chicken, 'Piece', 120, true);
        $this->makeFood(['name_en' => 'Hidden', 'is_active' => false]);
        Sanctum::actingAs($this->trainee);

        $this->assertSame(['Rice'], $this->picker('q=rice'));
        $this->assertSame(['Rice'], $this->picker('q=roz'));
        $this->assertSame(['Rice'], $this->picker('q='.urlencode('ارز')));
        $this->assertSame(['Rice'], $this->picker('q='.urlencode('رز')));
        $this->assertSame(['Beans'], $this->picker('q='.urlencode('فُول')));
        $this->assertSame(['Chicken breast'], $this->picker('q='.urlencode('دجاج')));
        $this->assertSame([], $this->picker('q=hidden'));

        $row = $this->getJson('/api/v1/foods/picker?q=chicken')->assertOk()->json('data.0');
        $this->assertEquals(100, $row['per_100g']['kcal']);
        $this->assertSame('Piece', $row['portions'][0]['name_en']);
        $this->assertEquals(120, $row['portions'][0]['grams']);
        $this->assertFalse($row['recently_used']);
    }

    public function test_the_picker_is_paginated_validated_and_limited_to_signed_in_roles(): void
    {
        foreach (range(1, 12) as $i) {
            $this->makeFood(['name_en' => 'Apple '.$i]);
        }

        $this->getJson('/api/v1/foods/picker')->assertUnauthorized();

        Sanctum::actingAs($this->trainee);
        $page = $this->getJson('/api/v1/foods/picker?q=apple&per_page=5')->assertOk();
        $this->assertCount(5, $page->json('data'));
        $this->assertSame(12, $page->json('meta.total'));
        $this->getJson('/api/v1/foods/picker?q=a')->assertUnprocessable();
        $this->getJson('/api/v1/foods/picker?q=apple&per_page=500')->assertUnprocessable();

        Sanctum::actingAs($this->coach);
        $this->getJson('/api/v1/foods/picker?q=apple')->assertOk();
    }

    public function test_recent_foods_come_first_and_only_for_the_user_who_used_them(): void
    {
        $p = $this->makeFood(['name_en' => 'Apple pie']);
        $q = $this->makeFood(['name_en' => 'Apple tart']);
        $this->makeFood(['name_en' => 'Apple jam']);
        $other = $this->createTrainee(['email_verified_at' => now()]);
        $third = $this->createTrainee(['email_verified_at' => now()]);

        // Trainee uses P once; the other trainee uses Q twice (two plans).
        Sanctum::actingAs($this->trainee);
        $this->postJson('/api/v1/trainee/nutrition-plans', $this->payload([['food_id' => $p->id, 'grams' => 100]]))->assertCreated();
        Sanctum::actingAs($other);
        $this->postJson('/api/v1/trainee/nutrition-plans', $this->payload([['food_id' => $q->id, 'grams' => 100]]))->assertCreated();
        $this->postJson('/api/v1/trainee/nutrition-plans', $this->payload([['food_id' => $q->id, 'grams' => 50]]))->assertCreated();

        Sanctum::actingAs($this->trainee);
        $this->assertSame('Apple pie', $this->picker('q=apple')[0]);
        $this->assertTrue($this->getJson('/api/v1/foods/picker?q=apple')->json('data.0.recently_used'));
        $this->assertFalse($this->getJson('/api/v1/foods/picker?q=apple')->json('data.1.recently_used'));

        Sanctum::actingAs($other);
        $this->assertSame('Apple tart', $this->picker('q=apple')[0]);

        // Below the k-anonymity floor (one trainee), Q's use must not move it up for anyone else.
        Sanctum::actingAs($third);
        $this->assertNotSame('Apple tart', $this->picker('q=apple')[0]);

        // Once enough distinct trainees use Q, it leads for a user with no history of their own.
        for ($i = 1; $i < FoodPickerSearch::POPULAR_MIN_TRAINEES; $i++) {
            Sanctum::actingAs($this->createTrainee(['email_verified_at' => now()]));
            $this->postJson('/api/v1/trainee/nutrition-plans', $this->payload([['food_id' => $q->id, 'grams' => 80]]))->assertCreated();
        }
        Sanctum::actingAs($third);
        $response = $this->getJson('/api/v1/foods/picker?q=apple')->assertOk();
        $this->assertSame('Apple tart', $response->json('data.0.name_en'));
        $this->assertSame([false, false, false], array_column($response->json('data'), 'recently_used'));
        $this->assertArrayNotHasKey('uses', $response->json('data.0'));

        // Without a query, the user's recent foods are listed first too.
        Sanctum::actingAs($this->trainee);
        $this->assertSame('Apple pie', $this->picker('')[0]);
    }

    public function test_a_coach_recent_foods_are_their_own_authored_plans(): void
    {
        $p = $this->makeFood(['name_en' => 'Apple pie']);
        $this->makeFood(['name_en' => 'Apple jam']);
        Sanctum::actingAs($this->coach);
        $this->postJson($this->coachUrl(), $this->payload([['food_id' => $p->id, 'grams' => 100]]))->assertCreated();

        $this->assertSame('Apple pie', $this->picker('q=apple')[0]);

        // The trainee did not author it: their own history is empty (popularity may still order it).
        Sanctum::actingAs($this->trainee);
        $this->assertFalse($this->getJson('/api/v1/foods/picker?q=apple')->json('data.0.recently_used'));
    }

    // ------------------------------------------------------------------ dashboard

    public function test_the_dashboard_builder_adds_a_food_from_the_library(): void
    {
        $food = $this->rice();
        $cup = $this->makePortion($food, 'Cup', 50);

        $this->actingAs($this->coach)->post("/coach/trainees/{$this->trainee->id}/nutrition", $this->payload([
            ['food_id' => (string) $food->id, 'food_portion_id' => (string) $cup->id, 'quantity' => '2', 'grams' => '100', 'unit' => 'serving', 'food_name' => 'Tampered', 'kcal' => '1', 'protein_g' => '0', 'carbs_g' => '0', 'fat_g' => '0'],
            ['food_name' => 'Free text', 'quantity' => '1', 'unit' => 'piece', 'kcal' => '55'],
        ]))->assertRedirect();

        $items = NutritionItem::query()->orderBy('sort_order')->orderBy('id')->get();
        $this->assertCount(2, $items);
        $linked = $items->firstWhere('food_id', $food->id);
        $this->assertSame('Rice cooked', $linked->food_name);
        $this->assertSame($cup->id, $linked->food_portion_id);
        $this->assertEquals(100, $linked->grams);
        $this->assertEquals(200, $linked->kcal);
        $this->assertNull($items->firstWhere('food_name', 'Free text')->food_id);

        $plan = NutritionPlan::query()->firstOrFail();
        $this->actingAs($this->coach)->get("/coach/trainees/{$this->trainee->id}/nutrition/{$plan->id}/edit")
            ->assertOk()->assertSee('foods\/search', false)->assertSee('"food_id":'.$food->id, false);
    }

    public function test_the_dashboard_builder_page_has_the_search_control(): void
    {
        $this->actingAs($this->coach)->get("/coach/trainees/{$this->trainee->id}/nutrition/create")
            ->assertOk()->assertSee('Search the food library');
    }

    public function test_the_dashboard_food_search_is_coach_only_and_json(): void
    {
        $this->makeFood(['name_en' => 'Rice', 'name_ar' => 'أرز']);

        $this->actingAs($this->coach)->getJson('/coach/foods/search?q='.urlencode('ارز'))
            ->assertOk()->assertJsonPath('data.0.name_en', 'Rice')->assertJsonStructure(['data' => [['per_100g' => ['kcal'], 'portions']], 'meta' => ['total']]);
        $this->actingAs($this->trainee)->getJson('/coach/foods/search?q=rice')->assertForbidden();
    }
}
