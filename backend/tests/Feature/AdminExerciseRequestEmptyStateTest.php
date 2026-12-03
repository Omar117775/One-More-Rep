<?php

namespace Tests\Feature;

use Tests\Concerns\CreatesUsers;

/** E2E 2026-12-03: the empty request list read "لا توجد طلبات pending." in the Arabic dashboard. */
class AdminExerciseRequestEmptyStateTest extends FeatureTestCase
{
    use CreatesUsers;

    public function test_the_empty_state_names_the_status_in_arabic(): void
    {
        $html = $this->actingAs($this->createSuperAdmin())->withUnencryptedCookie('omr_locale', 'ar')
            ->get('/admin/exercise-requests')->assertOk()->getContent();

        $this->assertStringContainsString('لا توجد طلبات قيد المراجعة.', $html);
        $this->assertStringNotContainsString('طلبات pending', $html);
    }

    public function test_the_empty_state_stays_readable_in_english(): void
    {
        $this->actingAs($this->createSuperAdmin())->withUnencryptedCookie('omr_locale', 'en')
            ->get('/admin/exercise-requests?status=rejected')->assertOk()->assertSee('No rejected requests.');
    }
}
