<?php

namespace Tests\Feature;

use Tests\Concerns\CreatesFoods;
use Tests\Concerns\CreatesUsers;

/** E2E 2026-12-03: missing fibre and sodium were shown as the English word "unknown" on the Arabic food page. */
class AdminFoodShowLocalizationTest extends FeatureTestCase
{
    use CreatesFoods;
    use CreatesUsers;

    public function test_missing_nutrients_read_unknown_in_the_dashboard_language(): void
    {
        $food = $this->makeFood(['fiber_g' => null, 'sodium_mg' => null]);
        $admin = $this->createSuperAdmin();

        $ar = $this->actingAs($admin)->withUnencryptedCookie('omr_locale', 'ar')->get("/admin/foods/{$food->id}")->assertOk()->getContent();
        $this->assertSame(2, substr_count($ar, '<td>غير معروف</td>'));
        $this->assertStringNotContainsString('<td>unknown</td>', $ar);

        $en = $this->actingAs($admin)->withUnencryptedCookie('omr_locale', 'en')->get("/admin/foods/{$food->id}")->assertOk()->getContent();
        $this->assertSame(2, substr_count($en, '<td>Unknown</td>'));
    }
}
