<?php

namespace Tests\Feature;

use App\Enums\Enums\RelationshipStatus;
use App\Models\CoachTraineeRelationship;
use App\Support\Localization\Label;
use Tests\Concerns\CreatesTrainingData;
use Tests\Concerns\CreatesUsers;

/** E2E 2026-12-03: the assign form showed errors only in the page banner, never under the field. */
class AdminRelationshipFormTest extends FeatureTestCase
{
    use CreatesTrainingData;
    use CreatesUsers;

    public function test_a_duplicate_pair_is_shown_under_the_trainee_field_and_keeps_the_choices(): void
    {
        $admin = $this->createSuperAdmin();
        $coach = $this->createCoach();
        $trainee = $this->createTrainee();
        $this->linkCoach($coach, $trainee);

        $html = $this->actingAs($admin)->from('/admin/relationships')->followingRedirects()
            ->post('/admin/relationships', ['coach_id' => $coach->id, 'trainee_id' => $trainee->id])
            ->assertOk()->getContent();

        $this->assertMatchesRegularExpression('/<select[^>]*class="[^"]*is-invalid[^"]*"[^>]*name="trainee_id"|<select[^>]*name="trainee_id"[^>]*class="[^"]*is-invalid/s', $html);
        $this->assertStringContainsString('id="f-trainee-id-error"', $html);
        $this->assertMatchesRegularExpression('/<option value="'.$coach->id.'"[^>]*selected/', $html);
        $this->assertSame(1, CoachTraineeRelationship::query()->count());
    }

    /** E2E 2026-12-03: the "ended" status badge read "End date" in Arabic because it shared the column header's key. */
    public function test_the_ended_status_and_the_end_date_header_have_distinct_arabic_text(): void
    {
        app()->setLocale('ar');

        $this->assertSame('منتهي', Label::of(RelationshipStatus::ENDED->value));
        $this->assertSame('تاريخ الانتهاء', __('End date'));
        $this->assertNotSame(__('End date'), Label::of(RelationshipStatus::ENDED->value));
    }

    public function test_services_without_a_reason_are_shown_under_the_reason_field(): void
    {
        $admin = $this->createSuperAdmin();
        $coach = $this->createCoach();
        $trainee = $this->createTrainee();

        $html = $this->actingAs($admin)->from('/admin/relationships')->followingRedirects()
            ->post('/admin/relationships', ['coach_id' => $coach->id, 'trainee_id' => $trainee->id, 'services' => ['workout']])
            ->assertOk()->getContent();

        $this->assertStringContainsString('id="f-reason-error"', $html);
        $this->assertMatchesRegularExpression('/<input[^>]*value="workout"[^>]*checked/', $html);
        $this->assertSame(0, CoachTraineeRelationship::query()->count());
    }
}
