<?php

namespace Tests\Feature;

use Laravel\Sanctum\Sanctum;
use Tests\Concerns\CreatesFoods;
use Tests\Concerns\CreatesUsers;

/** The food API carries the documented, computed health rating (additive field; nothing stored). */
class FoodHealthRatingApiTest extends FeatureTestCase
{
    use CreatesFoods;
    use CreatesUsers;

    public function test_food_detail_exposes_the_rating_and_unknown_when_a_nutrient_is_missing(): void
    {
        $chips = $this->makeFood(['name_en' => 'Potato chips', 'kcal' => 536, 'protein_g' => 7, 'carbs_g' => 53, 'fat_g' => 34, 'sat_fat_g' => 3.1, 'sugars_g' => 0.3, 'sodium_mg' => 525]);
        $plain = $this->makeFood(['name_en' => 'Plain food', 'kcal' => 100, 'protein_g' => 5, 'carbs_g' => 20, 'fat_g' => 0.2, 'sat_fat_g' => null, 'sugars_g' => null, 'sodium_mg' => null]);
        Sanctum::actingAs($this->createTrainee());

        $this->getJson("/api/v1/foods/{$chips->id}")->assertOk()
            ->assertJsonPath('data.health_rating.rating', 'less_healthy')
            ->assertJsonPath('data.health_rating.levels.fat_g', 'high')
            ->assertJsonPath('data.health_rating.rule', 'uk_fop_traffic_light_2016');
        $this->getJson("/api/v1/foods/{$plain->id}")->assertOk()
            ->assertJsonPath('data.health_rating.rating', 'unknown')
            ->assertJsonPath('data.health_rating.levels.sugars_g', null);
    }
}
