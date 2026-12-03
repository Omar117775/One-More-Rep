<?php

namespace Tests\Feature;

use App\Models\CoachPlanPrice;
use Tests\Concerns\CreatesSubscriptions;
use Tests\Concerns\CreatesUsers;

/** E2E 2026-12-03: the coach price form showed errors only in the page banner, never under the field. */
class AdminCoachPriceFormTest extends FeatureTestCase
{
    use CreatesSubscriptions;
    use CreatesUsers;

    public function test_an_invalid_price_is_shown_under_the_price_field_and_keeps_the_choices(): void
    {
        $admin = $this->createSuperAdmin();
        $coach = $this->createCoach();
        $plan = $this->makePlan('trainee', ['price_minor' => 40000, 'created_by' => $admin->id]);
        $plan->forceFill(['service' => 'workout'])->save();

        $html = $this->actingAs($admin)->from('/admin/coach-prices')->followingRedirects()
            ->post('/admin/coach-prices', ['coach_id' => $coach->id, 'plan_id' => $plan->id, 'price' => 'abc', 'is_available' => '1'])
            ->assertOk()->getContent();
        $this->assertMatchesRegularExpression('/<input[^>]*class="[^"]*is-invalid[^"]*"[^>]*name="price"|<input[^>]*name="price"[^>]*class="[^"]*is-invalid/s', $html);
        $this->assertStringContainsString('id="f-price-error"', $html);
        $this->assertMatchesRegularExpression('/<option value="'.$coach->id.'"[^>]*selected/', $html);
        $this->assertSame(0, CoachPlanPrice::query()->count());
    }

    public function test_a_valid_price_is_saved(): void
    {
        $admin = $this->createSuperAdmin();
        $coach = $this->createCoach();
        $plan = $this->makePlan('trainee', ['price_minor' => 40000, 'created_by' => $admin->id]);
        $plan->forceFill(['service' => 'workout'])->save();

        $this->actingAs($admin)->post('/admin/coach-prices', ['coach_id' => $coach->id, 'plan_id' => $plan->id, 'price' => '350.00', 'is_available' => '1'])
            ->assertSessionHasNoErrors();

        $this->assertSame(35000, CoachPlanPrice::query()->sole()->price_minor);
    }
}
