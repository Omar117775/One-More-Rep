<?php

namespace Tests\Feature;

use Laravel\Sanctum\Sanctum;
use Tests\Concerns\CreatesFoods;
use Tests\Concerns\CreatesUsers;

/** GET /foods: ranking (alias exact, prefix, fuzzy), locale and kind filters, visibility and roles. SQLite uses the LIKE fallback. */
class FoodSearchTest extends FeatureTestCase
{
    use CreatesFoods;
    use CreatesUsers;

    private function names(string $query): array
    {
        return collect($this->getJson('/api/v1/foods?'.$query)->assertOk()->json('data'))->pluck('name_en')->all();
    }

    public function test_exact_beats_prefix_beats_fuzzy_and_aliases_count_as_exact(): void
    {
        $this->makeFood(['name_en' => 'Spicy hen wings']);       // fuzzy (contains)
        $this->makeFood(['name_en' => 'Hen eggs']);              // prefix
        $poultry = $this->makeFood(['name_en' => 'Poultry meat']);
        $this->makeAlias($poultry, 'Hen');                       // alias exact
        $this->makeFood(['name_en' => 'Beef']);                  // no match

        Sanctum::actingAs($this->createTrainee());

        $this->assertSame(['Poultry meat', 'Hen eggs', 'Spicy hen wings'], $this->names('q=hen'));
        $this->assertSame(['Poultry meat', 'Hen eggs', 'Spicy hen wings'], $this->names('q=HEN%20'));
    }

    public function test_an_exact_name_match_ranks_first(): void
    {
        $this->makeFood(['name_en' => 'Chicken soup']);
        $this->makeFood(['name_en' => 'Chicken']);

        Sanctum::actingAs($this->createTrainee());

        $this->assertSame(['Chicken', 'Chicken soup'], $this->names('q=chicken'));
    }

    public function test_arabic_search_is_normalized_for_storage_and_query(): void
    {
        $rice = $this->makeFood(['name_en' => 'Rice', 'name_ar' => 'أرز أبيض']);
        $this->makeAlias($rice, 'رُز', 'ar-EG');
        $this->makeFood(['name_en' => 'Beans', 'name_ar' => 'فول']);

        Sanctum::actingAs($this->createTrainee());

        $this->assertSame(['Rice'], $this->names('q='.urlencode('ارز')));
        $this->assertSame(['Rice'], $this->names('q='.urlencode('أرز')));
        $this->assertSame(['Rice'], $this->names('q='.urlencode('رز')));
        $this->assertSame(['Beans'], $this->names('q='.urlencode('فُول')));
    }

    public function test_locale_only_prefers_it_never_filters_the_searched_names(): void
    {
        $this->makeFood(['name_en' => 'Rice', 'name_ar' => 'أرز']);

        Sanctum::actingAs($this->createTrainee());

        // Changed on purpose: locale used to FILTER terms (the Arabic UI returned nothing for English queries).
        $this->assertSame(['Rice'], $this->names('q='.urlencode('ارز').'&locale=en'));
        $this->assertSame(['Rice'], $this->names('q='.urlencode('ارز').'&locale=ar'));
        $this->assertSame(['Rice'], $this->names('q='.urlencode('ارز').'&locale=ar-EG'));
        $this->assertSame(['Rice'], $this->names('q=rice&locale=ar'));
        $this->getJson('/api/v1/foods?locale=fr')->assertUnprocessable();
    }

    public function test_kind_filter_pagination_and_wildcards_are_literal(): void
    {
        $this->makeFood(['name_en' => 'Pizza slice', 'kind' => 'dish']);
        $this->makeFood(['name_en' => 'Pizza dough', 'kind' => 'ingredient']);
        $this->makeFood(['name_en' => '100% juice']);

        Sanctum::actingAs($this->createTrainee());

        $this->assertSame(['Pizza slice'], $this->names('q=pizza&kind=dish'));
        $this->assertSame([], $this->names('q=%25%25'));
        $this->assertSame(['100% juice'], $this->names('q=100'));
        $this->getJson('/api/v1/foods?kind=bogus')->assertUnprocessable();
        $this->getJson('/api/v1/foods?q=p')->assertUnprocessable()->assertJsonValidationErrors('q'); // too short to search efficiently
        $this->getJson('/api/v1/foods?per_page=1&q=pizza')->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('meta.total', 2);
        $this->assertSame(3, count($this->names('')));
    }

    public function test_results_carry_portions_quality_source_and_per_100g_values(): void
    {
        $food = $this->makeFood(['name_en' => 'Bread', 'kcal' => 266, 'fiber_g' => null, 'source' => 'usda_fdc', 'source_ref' => '170000', 'source_license' => 'CC0 1.0 (USDA FoodData Central)']);
        $this->makePortion($food, '1 slice', 28, true);

        Sanctum::actingAs($this->createTrainee());

        $this->getJson('/api/v1/foods?q=bread')->assertOk()
            ->assertJsonPath('data.0.per_100g.kcal', 266)
            ->assertJsonPath('data.0.per_100g.fiber_g', null)
            ->assertJsonPath('data.0.data_quality', 'measured')
            ->assertJsonPath('data.0.source.type', 'usda_fdc')
            ->assertJsonPath('data.0.source.ref', '170000')
            ->assertJsonPath('data.0.source.license', 'CC0 1.0 (USDA FoodData Central)')
            ->assertJsonPath('data.0.reviewed', false)
            ->assertJsonPath('data.0.portions.0.name_en', '1 slice')
            ->assertJsonPath('data.0.portions.0.grams', 28)
            ->assertJsonMissingPath('data.0.is_active')
            ->assertJsonMissingPath('data.0.aliases');

        $this->getJson("/api/v1/foods/{$food->id}")->assertOk()->assertJsonPath('data.name_en', 'Bread')->assertJsonPath('data.portions.0.is_default', true);
    }

    public function test_inactive_and_deleted_foods_are_hidden_from_users_but_inactive_ones_are_visible_to_admins(): void
    {
        $inactive = $this->makeFood(['name_en' => 'Hidden rice', 'is_active' => false]);
        $deleted = $this->makeFood(['name_en' => 'Deleted rice']);
        $deleted->delete();
        $this->makeFood(['name_en' => 'Visible rice']);

        Sanctum::actingAs($this->createTrainee());
        $this->assertSame(['Visible rice'], $this->names('q=rice'));
        $this->getJson("/api/v1/foods/{$inactive->id}")->assertNotFound();
        $this->getJson("/api/v1/foods/{$deleted->id}")->assertNotFound();

        Sanctum::actingAs($this->createSuperAdmin());
        $this->assertSame(['Hidden rice', 'Visible rice'], $this->names('q=rice'));
        $this->getJson("/api/v1/foods/{$inactive->id}")->assertOk()->assertJsonPath('data.is_active', false);
    }

    public function test_coaches_and_admins_can_read_and_anonymous_users_cannot(): void
    {
        $this->makeFood(['name_en' => 'Oats']);

        Sanctum::actingAs($this->createCoach());
        $this->assertSame(['Oats'], $this->names('q=oats'));
        Sanctum::actingAs($this->createSuperAdmin());
        $this->assertSame(['Oats'], $this->names('q=oats'));

        $this->app['auth']->forgetGuards();
        $this->getJson('/api/v1/foods')->assertUnauthorized();
    }

    public function test_an_unactivated_trainee_is_blocked(): void
    {
        $trainee = $this->createTrainee();
        $trainee->forceFill(['activated_at' => null])->save();

        Sanctum::actingAs($trainee->fresh());
        $this->getJson('/api/v1/foods')->assertForbidden();
    }
}
