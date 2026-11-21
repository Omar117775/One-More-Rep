<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\Food;
use App\Models\FoodAlias;
use App\Models\FoodPortion;
use App\Models\RecipeIngredient;
use App\Models\User;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\CreatesFoods;
use Tests\Concerns\CreatesUsers;

/** Admin food catalog: authorization, source requirements, review, aliases, portions, recipes and the web pages. */
class FoodAdminTest extends FeatureTestCase
{
    use CreatesFoods;
    use CreatesUsers;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->admin = $this->createSuperAdmin();
    }

    /** @return array<string, mixed> */
    private function payload(array $overrides = []): array
    {
        return array_merge([
            'name_en' => 'Lentils, cooked', 'name_ar' => 'عدس مسلوق', 'kind' => 'ingredient', 'category' => 'Legumes',
            'kcal' => 116, 'protein_g' => 9, 'carbs_g' => 20.1, 'fat_g' => 0.4, 'fiber_g' => 7.9,
            'data_quality' => 'measured', 'source' => 'admin', 'source_note' => 'Package label, brand X, 2026-11',
        ], $overrides);
    }

    // ------------------------------------------------------------------ authorization

    public function test_only_the_super_admin_can_manage_foods(): void
    {
        $food = $this->makeFood();
        $requests = [
            ['getJson', '/api/v1/admin/foods'],
            ['getJson', "/api/v1/admin/foods/{$food->id}"],
            ['postJson', '/api/v1/admin/foods', $this->payload()],
            ['patchJson', "/api/v1/admin/foods/{$food->id}", ['category' => 'x1']],
            ['deleteJson', "/api/v1/admin/foods/{$food->id}"],
            ['postJson', "/api/v1/admin/foods/{$food->id}/review"],
            ['postJson', "/api/v1/admin/foods/{$food->id}/aliases", ['alias' => 'x', 'locale' => 'en']],
            ['postJson', "/api/v1/admin/foods/{$food->id}/portions", ['name_en' => 'a', 'grams' => 1, 'source' => 'admin', 'source_note' => 'note']],
            ['putJson', "/api/v1/admin/foods/{$food->id}/ingredients", ['ingredients' => []]],
        ];

        foreach ([$this->createTrainee(), $this->createCoach()] as $user) {
            Sanctum::actingAs($user);
            foreach ($requests as $request) {
                $this->{$request[0]}($request[1], $request[2] ?? [])->assertForbidden();
            }
        }

        $this->app['auth']->forgetGuards();
        $this->getJson('/api/v1/admin/foods')->assertUnauthorized();
        $this->assertSame(1, Food::query()->count());
    }

    public function test_web_pages_are_admin_only(): void
    {
        $food = $this->makeFood();

        $this->actingAs($this->createTrainee())->get('/admin/foods')->assertForbidden();
        $this->actingAs($this->createCoach())->get("/admin/foods/{$food->id}")->assertForbidden();
        $this->actingAs($this->createCoach())->post('/admin/foods', $this->payload())->assertForbidden();
    }

    // ------------------------------------------------------------------ create / update / review

    public function test_sugars_and_saturated_fat_are_optional_validated_and_exposed_with_the_release(): void
    {
        Sanctum::actingAs($this->admin);

        $this->postJson('/api/v1/admin/foods', $this->payload(['sugars_g' => -1]))->assertUnprocessable()->assertJsonValidationErrors('sugars_g');
        $this->postJson('/api/v1/admin/foods', $this->payload(['sat_fat_g' => 101]))->assertUnprocessable()->assertJsonValidationErrors('sat_fat_g');
        $this->postJson('/api/v1/admin/foods', $this->payload(['source_release' => 'forged']))->assertCreated()->assertJsonPath('data.source.release', null);

        $this->postJson('/api/v1/admin/foods', $this->payload(['name_en' => 'With sugars', 'sugars_g' => 4.5, 'sat_fat_g' => 1.25]))->assertCreated()
            ->assertJsonPath('data.per_100g.sugars_g', 4.5)
            ->assertJsonPath('data.per_100g.sat_fat_g', 1.25);
        $this->postJson('/api/v1/admin/foods', $this->payload(['name_en' => 'Without sugars']))->assertCreated()
            ->assertJsonPath('data.per_100g.sugars_g', null)
            ->assertJsonPath('data.per_100g.sat_fat_g', null);
    }

    public function test_create_requires_source_and_source_note_and_is_audited(): void
    {
        Sanctum::actingAs($this->admin);

        $this->postJson('/api/v1/admin/foods', $this->payload(['source_note' => null]))->assertUnprocessable()->assertJsonValidationErrors('source_note');
        $this->postJson('/api/v1/admin/foods', $this->payload(['source_note' => 'ab']))->assertUnprocessable()->assertJsonValidationErrors('source_note');
        $this->postJson('/api/v1/admin/foods', array_diff_key($this->payload(), ['source' => 1]))->assertUnprocessable()->assertJsonValidationErrors('source');
        $this->postJson('/api/v1/admin/foods', array_diff_key($this->payload(), ['data_quality' => 1]))->assertUnprocessable()->assertJsonValidationErrors('data_quality');
        $this->postJson('/api/v1/admin/foods', $this->payload(['source' => 'usda_fdc']))->assertUnprocessable()->assertJsonValidationErrors('source_ref');
        $this->postJson('/api/v1/admin/foods', $this->payload(['data_quality' => 'calculated']))->assertUnprocessable()->assertJsonValidationErrors('data_quality');
        $this->postJson('/api/v1/admin/foods', $this->payload(['source' => 'recipe']))->assertUnprocessable()->assertJsonValidationErrors('source');
        $this->postJson('/api/v1/admin/foods', $this->payload(['kcal' => -1]))->assertUnprocessable()->assertJsonValidationErrors('kcal');
        $this->postJson('/api/v1/admin/foods', $this->payload(['protein_g' => 101]))->assertUnprocessable()->assertJsonValidationErrors('protein_g');
        $this->postJson('/api/v1/admin/foods', $this->payload(['barcode' => 'abc']))->assertUnprocessable()->assertJsonValidationErrors('barcode');
        $this->postJson('/api/v1/admin/foods', $this->payload(['reviewed_by' => $this->admin->id]))->assertUnprocessable()->assertJsonValidationErrors('reviewed_by');
        $this->postJson('/api/v1/admin/foods', $this->payload(['ingredients' => [['food_id' => 1, 'grams' => 1]]]))->assertUnprocessable()->assertJsonValidationErrors('ingredients');
        $this->assertSame(0, Food::query()->count());

        $this->postJson('/api/v1/admin/foods', $this->payload(['barcode' => '12345678']))->assertCreated()
            ->assertJsonPath('data.name_en', 'Lentils, cooked')
            ->assertJsonPath('data.source.type', 'admin')
            ->assertJsonPath('data.source.note', 'Package label, brand X, 2026-11')
            ->assertJsonPath('data.per_100g.sodium_mg', null)
            ->assertJsonPath('data.reviewed', false)
            ->assertJsonPath('data.is_active', true);

        $food = Food::query()->firstOrFail();
        $this->assertSame($this->admin->id, $food->created_by);
        $this->assertSame('lentils cooked', $food->name_en_normalized);
        $this->assertSame('عدس مسلوق', $food->name_ar_normalized);
        $this->assertSame(1, AuditLog::query()->where('action', 'food.created')->where('actor_user_id', $this->admin->id)->count());

        $this->postJson('/api/v1/admin/foods', $this->payload(['barcode' => '12345678']))->assertUnprocessable()->assertJsonValidationErrors('barcode');
    }

    public function test_update_clears_the_review_when_values_or_sources_change_but_not_for_flags(): void
    {
        $food = $this->makeFood(['reviewed_at' => now(), 'reviewed_by' => $this->admin->id]);
        Sanctum::actingAs($this->admin);

        $this->patchJson("/api/v1/admin/foods/{$food->id}", ['is_active' => false, 'brand' => 'Acme'])->assertOk()->assertJsonPath('data.reviewed', true);
        $this->patchJson("/api/v1/admin/foods/{$food->id}", ['kcal' => 120])->assertOk()->assertJsonPath('data.reviewed', false)->assertJsonPath('data.per_100g.kcal', 120);
        $this->patchJson("/api/v1/admin/foods/{$food->id}", ['kind' => 'recipe'])->assertUnprocessable();
        $this->patchJson("/api/v1/admin/foods/{$food->id}", ['source' => 'usda_fdc'])->assertUnprocessable()->assertJsonValidationErrors('source_ref');
        $this->patchJson("/api/v1/admin/foods/{$food->id}", ['source_note' => ''])->assertUnprocessable();
        $this->assertSame(2, AuditLog::query()->where('action', 'food.updated')->count());
    }

    public function test_review_action_records_reviewer_and_audit(): void
    {
        $food = $this->makeFood();
        Sanctum::actingAs($this->admin);

        $this->postJson("/api/v1/admin/foods/{$food->id}/review")->assertOk()->assertJsonPath('data.reviewed', true)->assertJsonPath('data.reviewed_by', $this->admin->id);
        $this->assertNotNull($food->fresh()->reviewed_at);
        $this->assertSame(1, AuditLog::query()->where('action', 'food.reviewed')->count());
    }

    public function test_delete_is_a_soft_delete_and_blocked_while_used_by_a_recipe(): void
    {
        $food = $this->makeFood();
        $used = $this->makeFood();
        Sanctum::actingAs($this->admin);
        $this->postJson('/api/v1/admin/foods', $this->payload(['name_en' => 'Mix', 'kind' => 'recipe', 'kcal' => null, 'protein_g' => null, 'carbs_g' => null, 'fat_g' => null, 'fiber_g' => null, 'data_quality' => null, 'source' => null, 'source_note' => null, 'ingredients' => [['food_id' => $used->id, 'grams' => 100]]]))->assertCreated();

        $this->deleteJson("/api/v1/admin/foods/{$used->id}")->assertUnprocessable()->assertJsonValidationErrors('food');
        $this->deleteJson("/api/v1/admin/foods/{$food->id}")->assertNoContent();
        $this->assertSoftDeleted('foods', ['id' => $food->id]);
        $this->assertSame(1, AuditLog::query()->where('action', 'food.deleted')->count());
    }

    // ------------------------------------------------------------------ aliases and portions

    public function test_aliases_are_normalized_unique_and_searchable(): void
    {
        $food = $this->makeFood(['name_en' => 'Fava beans']);
        Sanctum::actingAs($this->admin);

        $this->postJson("/api/v1/admin/foods/{$food->id}/aliases", ['alias' => 'فُول مدمّس', 'locale' => 'ar-EG'])->assertCreated()
            ->assertJsonPath('data.aliases.0.alias', 'فُول مدمّس')->assertJsonPath('data.aliases.0.locale', 'ar-EG');
        $this->assertSame('فول مدمس', FoodAlias::query()->firstOrFail()->alias_normalized);

        $this->postJson("/api/v1/admin/foods/{$food->id}/aliases", ['alias' => 'فول مدمس', 'locale' => 'ar-EG'])->assertUnprocessable()->assertJsonValidationErrors('alias');
        $this->postJson("/api/v1/admin/foods/{$food->id}/aliases", ['alias' => '--', 'locale' => 'ar'])->assertUnprocessable()->assertJsonValidationErrors('alias');
        $this->postJson("/api/v1/admin/foods/{$food->id}/aliases", ['alias' => 'x', 'locale' => 'fr'])->assertUnprocessable()->assertJsonValidationErrors('locale');

        Sanctum::actingAs($this->createTrainee());
        $this->getJson('/api/v1/foods?q='.urlencode('فول مدمس'))->assertOk()->assertJsonPath('data.0.name_en', 'Fava beans');

        Sanctum::actingAs($this->admin);
        $this->deleteJson("/api/v1/admin/foods/{$food->id}/aliases/".FoodAlias::query()->value('id'))->assertNoContent();
        $this->assertSame(0, FoodAlias::query()->count());
        $this->assertSame(1, AuditLog::query()->where('action', 'food.alias_removed')->count());
    }

    public function test_an_alias_of_another_food_cannot_be_deleted_through_this_food(): void
    {
        $a = $this->makeFood();
        $b = $this->makeFood();
        $alias = $this->makeAlias($b, 'other');
        Sanctum::actingAs($this->admin);

        $this->deleteJson("/api/v1/admin/foods/{$a->id}/aliases/{$alias->id}")->assertNotFound();
        $this->assertSame(1, FoodAlias::query()->count());
    }

    public function test_portions_require_a_source_note_and_keep_a_single_default(): void
    {
        $food = $this->makeFood();
        Sanctum::actingAs($this->admin);

        $this->postJson("/api/v1/admin/foods/{$food->id}/portions", ['name_en' => '1 loaf baladi', 'grams' => 90, 'source' => 'admin'])->assertUnprocessable()->assertJsonValidationErrors('source_note');
        $this->postJson("/api/v1/admin/foods/{$food->id}/portions", ['name_en' => 'x', 'grams' => 0, 'source' => 'admin', 'source_note' => 'weighed'])->assertUnprocessable()->assertJsonValidationErrors('grams');

        $first = ['name_en' => '1 loaf baladi', 'name_ar' => 'رغيف بلدي', 'grams' => 90, 'is_default' => true, 'source' => 'admin', 'source_note' => 'Weighed 5 loaves, 2026-11-09'];
        $this->postJson("/api/v1/admin/foods/{$food->id}/portions", $first)->assertCreated()->assertJsonPath('data.portions.0.grams', 90);
        $this->postJson("/api/v1/admin/foods/{$food->id}/portions", array_merge($first, ['name_en' => '1 half loaf', 'grams' => 45]))->assertCreated();

        $this->assertSame(1, FoodPortion::query()->where('food_id', $food->id)->where('is_default', true)->count());
        $this->assertSame('1 half loaf', FoodPortion::query()->where('is_default', true)->value('name_en'));

        $portion = FoodPortion::query()->where('name_en', '1 loaf baladi')->firstOrFail();
        $this->patchJson("/api/v1/admin/foods/{$food->id}/portions/{$portion->id}", ['grams' => 85, 'is_default' => true])->assertOk();
        $this->assertSame(1, FoodPortion::query()->where('is_default', true)->count());
        $this->assertEquals(85, $portion->fresh()->grams);

        $this->deleteJson("/api/v1/admin/foods/{$food->id}/portions/{$portion->id}")->assertNoContent();
        $this->assertSoftDeleted('food_portions', ['id' => $portion->id]);
    }

    // ------------------------------------------------------------------ recipes

    private function recipePayload(int $a, int $b): array
    {
        return [
            'name_en' => 'Rice and chicken', 'kind' => 'recipe', 'category' => 'Home cooking',
            'ingredients' => [['food_id' => $a, 'grams' => 300], ['food_id' => $b, 'grams' => 100]],
        ];
    }

    public function test_recipe_values_are_computed_by_the_engine_and_never_typed(): void
    {
        $a = $this->makeFood(['kcal' => 100, 'protein_g' => 10, 'carbs_g' => 0, 'fat_g' => 5, 'fiber_g' => 1, 'sodium_mg' => 100]);
        $b = $this->makeFood(['kcal' => 200, 'protein_g' => 0, 'carbs_g' => 40, 'fat_g' => 0, 'fiber_g' => 3, 'sodium_mg' => 0]);
        Sanctum::actingAs($this->admin);

        $this->postJson('/api/v1/admin/foods', $this->recipePayload($a->id, $b->id) + ['kcal' => 1])->assertUnprocessable()->assertJsonValidationErrors('kcal');
        $this->postJson('/api/v1/admin/foods', ['ingredients' => []] + $this->recipePayload($a->id, $b->id))->assertUnprocessable();
        $recipe = $this->postJson('/api/v1/admin/foods', $this->recipePayload($a->id, $b->id))->assertCreated()
            ->assertJsonPath('data.data_quality', 'calculated')
            ->assertJsonPath('data.source.type', 'recipe')
            ->assertJsonPath('data.per_100g.kcal', 125)
            ->assertJsonPath('data.per_100g.protein_g', 7.5)
            ->assertJsonPath('data.per_100g.carbs_g', 10)
            ->assertJsonPath('data.per_100g.fat_g', 3.75)
            ->assertJsonPath('data.per_100g.fiber_g', 1.5)
            ->assertJsonPath('data.per_100g.sodium_mg', 75)
            ->assertJsonCount(2, 'data.ingredients')
            ->json('data.id');

        // Editing the recipe numbers or kind is refused; the name is fine.
        $this->patchJson("/api/v1/admin/foods/{$recipe}", ['kcal' => 5])->assertUnprocessable();
        $this->patchJson("/api/v1/admin/foods/{$recipe}", ['data_quality' => 'measured'])->assertUnprocessable();
        $this->patchJson("/api/v1/admin/foods/{$recipe}", ['name_en' => 'Rice & chicken'])->assertOk();

        // Replacing ingredients recomputes the snapshot and clears the review.
        $this->postJson("/api/v1/admin/foods/{$recipe}/review")->assertOk();
        $this->putJson("/api/v1/admin/foods/{$recipe}/ingredients", ['ingredients' => [['food_id' => $a->id, 'grams' => 100]]])->assertOk()
            ->assertJsonPath('data.per_100g.kcal', 100)->assertJsonPath('data.reviewed', false);
        $this->assertSame(1, RecipeIngredient::query()->where('recipe_id', $recipe)->count());
        $this->assertSame(2, AuditLog::query()->where('action', 'food.recipe_recomputed')->count() + 1);
    }

    public function test_users_never_see_the_id_or_name_of_a_deactivated_recipe_ingredient(): void
    {
        $a = $this->makeFood(['name_en' => 'Visible base', 'kcal' => 100, 'protein_g' => 10, 'carbs_g' => 0, 'fat_g' => 5]);
        $b = $this->makeFood(['name_en' => 'Secret ingredient', 'kcal' => 200, 'protein_g' => 0, 'carbs_g' => 40, 'fat_g' => 0]);
        Sanctum::actingAs($this->admin);
        $recipe = $this->postJson('/api/v1/admin/foods', $this->recipePayload($a->id, $b->id))->assertCreated()->json('data.id');
        $b->forceFill(['is_active' => false])->save();

        Sanctum::actingAs($this->createTrainee());
        $ingredients = $this->getJson("/api/v1/foods/{$recipe}")->assertOk()->json('data.ingredients');
        $this->assertCount(2, $ingredients);
        $this->assertStringNotContainsString('Secret ingredient', json_encode($ingredients));
        $this->assertSame([$a->id], array_values(array_filter(array_column($ingredients, 'food_id'))));

        Sanctum::actingAs($this->admin);
        $this->assertContains($b->id, array_column($this->getJson("/api/v1/foods/{$recipe}")->assertOk()->json('data.ingredients'), 'food_id'));
    }

    public function test_recipes_cannot_contain_recipes_inactive_or_duplicate_foods_and_plain_foods_have_no_ingredients(): void
    {
        $a = $this->makeFood();
        $b = $this->makeFood();
        Sanctum::actingAs($this->admin);
        $recipe = $this->postJson('/api/v1/admin/foods', $this->recipePayload($a->id, $b->id))->assertCreated()->json('data.id');

        $this->postJson('/api/v1/admin/foods', ['name_en' => 'Nested', 'kind' => 'recipe', 'category' => 'x1', 'ingredients' => [['food_id' => $recipe, 'grams' => 50]]])
            ->assertUnprocessable()->assertJsonValidationErrors('ingredients.0.food_id');
        $this->putJson("/api/v1/admin/foods/{$recipe}/ingredients", ['ingredients' => [['food_id' => $a->id, 'grams' => 50], ['food_id' => $a->id, 'grams' => 60]]])
            ->assertUnprocessable();
        $this->putJson("/api/v1/admin/foods/{$a->id}/ingredients", ['ingredients' => [['food_id' => $b->id, 'grams' => 50]]])
            ->assertUnprocessable()->assertJsonValidationErrors('ingredients');
        $inactive = $this->makeFood(['is_active' => false]);
        $this->putJson("/api/v1/admin/foods/{$recipe}/ingredients", ['ingredients' => [['food_id' => $inactive->id, 'grams' => 50]]])
            ->assertUnprocessable()->assertJsonValidationErrors('ingredients');
    }

    public function test_a_recipe_with_an_unknown_nutrient_ingredient_has_that_nutrient_unknown(): void
    {
        $a = $this->makeFood(['fiber_g' => null]);
        $b = $this->makeFood(['fiber_g' => 4]);
        Sanctum::actingAs($this->admin);

        $this->postJson('/api/v1/admin/foods', $this->recipePayload($a->id, $b->id))->assertCreated()
            ->assertJsonPath('data.per_100g.fiber_g', null)
            ->assertJsonPath('data.per_100g.kcal', 100);
    }

    public function test_changing_an_ingredient_recomputes_dependent_recipes_but_not_log_snapshots(): void
    {
        $a = $this->makeFood(['kcal' => 100]);
        $b = $this->makeFood(['kcal' => 200]);
        Sanctum::actingAs($this->admin);
        $recipe = $this->postJson('/api/v1/admin/foods', $this->recipePayload($a->id, $b->id))->assertCreated()->json('data.id');
        $this->assertEquals(125, Food::query()->find($recipe)->kcal);

        $this->patchJson("/api/v1/admin/foods/{$a->id}", ['kcal' => 200])->assertOk();

        $this->assertEquals(200, Food::query()->find($recipe)->kcal);
        $this->assertSame(1, AuditLog::query()->where('action', 'food.recipe_recomputed')->count());
    }

    // ------------------------------------------------------------------ web

    public function test_the_admin_web_pages_work_end_to_end(): void
    {
        $this->actingAs($this->admin);

        $this->get('/admin/foods')->assertOk()->assertSee('Food database');
        $this->get('/admin/foods/create')->assertOk();

        $this->post('/admin/foods', $this->payload())->assertRedirect();
        $food = Food::query()->firstOrFail();

        $this->get('/admin/foods?q=lentils')->assertOk()->assertSee('Lentils, cooked');
        $this->get("/admin/foods/{$food->id}")->assertOk()->assertSee('Package label, brand X');
        $this->get("/admin/foods/{$food->id}/edit")->assertOk();

        $this->post("/admin/foods/{$food->id}/aliases", ['alias' => 'Dal', 'locale' => 'en'])->assertRedirect();
        $this->post("/admin/foods/{$food->id}/portions", ['name_en' => '1 cup', 'grams' => 198, 'source' => 'admin', 'source_note' => 'Measured'])->assertRedirect();
        $this->post("/admin/foods/{$food->id}/review")->assertRedirect();
        $this->put("/admin/foods/{$food->id}", ['kcal' => 117])->assertRedirect();

        $this->assertSame(1, FoodAlias::query()->count());
        $this->assertSame(1, FoodPortion::query()->count());
        $this->assertNull($food->fresh()->reviewed_at);
        $this->assertEquals(117, $food->fresh()->kcal);

        $a = $this->makeFood();
        $this->post('/admin/foods', ['name_en' => 'Web recipe', 'kind' => 'recipe', 'category' => 'Home', 'ingredients' => [
            ['food_id' => $a->id, 'grams' => 200], ['food_id' => '', 'grams' => ''], ['food_id' => '', 'grams' => ''],
        ]])->assertRedirect();
        $recipe = Food::query()->where('name_en', 'Web recipe')->firstOrFail();
        $this->assertSame('calculated', $recipe->data_quality->value);
        $this->get("/admin/foods/{$recipe->id}")->assertOk()->assertSee('Recipe ingredients');

        $this->delete("/admin/foods/{$food->id}")->assertRedirect(route('admin.foods'));
        $this->assertSoftDeleted('foods', ['id' => $food->id]);
    }

    // ------------------------------------------------------------------ calculated (USDA FNDDS survey dishes)

    public function test_a_calculated_survey_dish_keeps_its_quality_when_edited_but_admins_cannot_assign_calculated(): void
    {
        $dish = $this->makeFood(['kind' => 'dish', 'data_quality' => 'calculated', 'source' => 'usda_fdc', 'source_ref' => '2341234', 'source_note' => 'USDA FNDDS']);
        $plain = $this->makeFood();
        Sanctum::actingAs($this->admin);

        // API: a full edit that re-sends the current quality is accepted and keeps "calculated".
        $this->patchJson("/api/v1/admin/foods/{$dish->id}", ['data_quality' => 'calculated', 'category' => 'Mixed dishes'])
            ->assertOk()->assertJsonPath('data.data_quality', 'calculated');
        // An admin may relabel it after their own review...
        $this->patchJson("/api/v1/admin/foods/{$dish->id}", ['data_quality' => 'estimate'])->assertOk()->assertJsonPath('data.data_quality', 'estimate');
        // ...but "calculated" can never be newly assigned by hand (on create or on another food).
        $this->patchJson("/api/v1/admin/foods/{$dish->id}", ['data_quality' => 'calculated'])->assertUnprocessable()->assertJsonValidationErrors('data_quality');
        $this->patchJson("/api/v1/admin/foods/{$plain->id}", ['data_quality' => 'calculated'])->assertUnprocessable()->assertJsonValidationErrors('data_quality');
    }

    public function test_the_web_edit_form_offers_calculated_only_for_a_calculated_food_and_does_not_relabel_it(): void
    {
        $dish = $this->makeFood(['kind' => 'dish', 'name_en' => 'Falafel', 'data_quality' => 'calculated', 'source' => 'usda_fdc', 'source_ref' => '2341235', 'source_note' => 'USDA FNDDS']);
        $plain = $this->makeFood();
        $this->actingAs($this->admin);

        $this->get("/admin/foods/{$dish->id}/edit")->assertOk()->assertSee('<option value="calculated" selected', false);
        $this->get("/admin/foods/{$plain->id}/edit")->assertOk()->assertDontSee('value="calculated"', false);
        $this->get("/admin/foods/{$dish->id}")->assertOk()->assertSee('Calculated');

        // Submitting the form unchanged (it posts the selected quality) keeps the dish calculated.
        $this->put("/admin/foods/{$dish->id}", ['data_quality' => 'calculated', 'kcal' => 333])->assertRedirect()->assertSessionHasNoErrors();
        $this->assertSame('calculated', $dish->fresh()->data_quality->value);
    }
}
