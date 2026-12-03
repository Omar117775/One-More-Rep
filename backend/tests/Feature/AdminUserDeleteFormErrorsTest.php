<?php

namespace Tests\Feature;

use App\Models\User;
use Tests\Concerns\CreatesUsers;

/**
 * E2E 2026-12-03: deleting an account with a blank reason closed the delete panel and reported the error in the
 * subscription card below, because the grant form on the same page also has a `reason` field.
 */
class AdminUserDeleteFormErrorsTest extends FeatureTestCase
{
    use CreatesUsers;

    public function test_a_blank_reason_reopens_the_delete_panel_with_the_error_under_the_field(): void
    {
        $admin = $this->createSuperAdmin();
        $coach = $this->createCoach();

        $html = $this->actingAs($admin)->from("/admin/users/{$coach->id}")->followingRedirects()
            ->post("/admin/users/{$coach->id}/delete", ['reason' => '   ', 'confirm' => '1'])
            ->assertOk()->getContent();

        $this->assertMatchesRegularExpression('/<details class="mt-compact"\s+open\s*>/', $html);
        $this->assertMatchesRegularExpression('/<p id="delete-reason-error" class="form-error">\s*The reason field is required\./', $html);
        $this->assertMatchesRegularExpression('/<textarea id="delete-reason"[^>]*aria-invalid="true"/', $html);
        // The subscription card's summary (default bag) no longer repeats the delete error.
        $this->assertSame(1, substr_count($html, 'The reason field is required.'));
        $this->assertNull(User::query()->find($coach->id)?->account_deleted_at);
    }

    public function test_a_missing_confirmation_is_explained_under_the_checkbox(): void
    {
        $admin = $this->createSuperAdmin();
        $coach = $this->createCoach();

        $html = $this->actingAs($admin)->from("/admin/users/{$coach->id}")->followingRedirects()
            ->post("/admin/users/{$coach->id}/delete", ['reason' => 'QA reason'])
            ->assertOk()->getContent();

        $this->assertStringContainsString('id="delete-confirm-error"', $html);
        $this->assertMatchesRegularExpression('/<textarea id="delete-reason"[^>]*>QA reason<\/textarea>/', $html);
    }

    public function test_a_failed_grant_does_not_open_or_prefill_the_delete_panel(): void
    {
        $coach = $this->createCoach();

        $html = $this->actingAs($this->createSuperAdmin())->from("/admin/users/{$coach->id}")->followingRedirects()
            ->post("/admin/users/{$coach->id}/subscriptions", ['reason' => 'x'])
            ->assertOk()->getContent();

        $this->assertMatchesRegularExpression('/<details class="mt-compact"\s*>/', $html);
        $this->assertStringNotContainsString('delete-reason-error', $html);
        $this->assertMatchesRegularExpression('/<textarea id="delete-reason"[^>]*><\/textarea>/', $html);
    }

    public function test_the_closed_panel_has_no_errors_on_a_fresh_visit(): void
    {
        $coach = $this->createCoach();

        $html = $this->actingAs($this->createSuperAdmin())->get("/admin/users/{$coach->id}")->assertOk()->getContent();

        $this->assertMatchesRegularExpression('/<details class="mt-compact"\s*>/', $html);
        $this->assertStringNotContainsString('delete-reason-error', $html);
    }
}
