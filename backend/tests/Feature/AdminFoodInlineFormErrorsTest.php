<?php

namespace Tests\Feature;

use App\Models\FoodPortion;
use Tests\Concerns\CreatesFoods;
use Tests\Concerns\CreatesUsers;

/** E2E 2026-12-03: alias and portion errors on the food page showed only in the top banner, never under the field. */
class AdminFoodInlineFormErrorsTest extends FeatureTestCase
{
    use CreatesFoods;
    use CreatesUsers;

    public function test_a_duplicate_alias_is_explained_under_the_alias_field(): void
    {
        $food = $this->makeFood();
        $this->makeAlias($food, 'Test loaf', 'en');

        $html = $this->actingAs($this->createSuperAdmin())->from("/admin/foods/{$food->id}")->followingRedirects()
            ->post("/admin/foods/{$food->id}/aliases", ['alias' => 'Test loaf', 'locale' => 'en'])
            ->assertOk()->getContent();

        $this->assertMatchesRegularExpression('/<input[^>]*class="[^"]*is-invalid[^"]*"[^>]*name="alias"|<input[^>]*name="alias"[^>]*class="[^"]*is-invalid/s', $html);
        $this->assertStringContainsString('id="f-alias-error"', $html);
        $this->assertMatchesRegularExpression('/name="alias"[^>]*value="Test loaf"|value="Test loaf"[^>]*name="alias"/s', $html);
    }

    public function test_an_invalid_portion_is_explained_under_its_field_and_keeps_the_input(): void
    {
        $food = $this->makeFood();

        $html = $this->actingAs($this->createSuperAdmin())->from("/admin/foods/{$food->id}")->followingRedirects()
            ->post("/admin/foods/{$food->id}/portions", ['name_en' => '1 slice', 'grams' => '0', 'source' => 'admin', 'source_note' => 'label', 'is_default' => '0'])
            ->assertOk()->getContent();

        $this->assertStringContainsString('id="f-portion-grams-error"', $html);
        $this->assertMatchesRegularExpression('/name="name_en"[^>]*value="1 slice"|value="1 slice"[^>]*name="name_en"/s', $html);
        $this->assertSame(0, FoodPortion::query()->where('food_id', $food->id)->count());
    }
}
