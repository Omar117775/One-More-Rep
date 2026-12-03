<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use Tests\Concerns\CreatesUsers;

/** E2E 2026-12-03: a deleted (de-identified) account still offered "Enable Account" and could be re-enabled. */
class AdminDeletedAccountToggleTest extends FeatureTestCase
{
    use CreatesUsers;

    public function test_a_deleted_account_cannot_be_enabled_and_offers_no_toggle(): void
    {
        $admin = $this->createSuperAdmin();
        $coach = $this->createCoach();

        $this->actingAs($admin)->post("/admin/users/{$coach->id}/delete", ['reason' => 'QA cleanup', 'confirm' => '1'])
            ->assertRedirect('/admin/users');
        $coach->refresh();
        $this->assertNotNull($coach->account_deleted_at);
        $this->assertFalse($coach->is_active);
        $audits = AuditLog::query()->count();

        $this->actingAs($admin)->from("/admin/users/{$coach->id}")->post("/admin/users/{$coach->id}/toggle-status")
            ->assertRedirect("/admin/users/{$coach->id}")->assertSessionHas('error', 'A deleted account cannot be enabled or disabled.');
        $this->assertFalse($coach->refresh()->is_active);
        $this->assertSame($audits, AuditLog::query()->count());

        $this->actingAs($admin)->withUnencryptedCookie('omr_locale', 'ar')->get("/admin/users/{$coach->id}")->assertOk()
            ->assertDontSee("/admin/users/{$coach->id}/toggle-status", false)->assertSee('تم حذف الحساب');
        $this->actingAs($admin)->get('/admin/users')->assertOk()->assertDontSee("/admin/users/{$coach->id}/toggle-status", false);
    }

    public function test_an_active_account_can_still_be_disabled(): void
    {
        $admin = $this->createSuperAdmin();
        $coach = $this->createCoach();

        $this->actingAs($admin)->from('/admin/users')->post("/admin/users/{$coach->id}/toggle-status")->assertSessionHas('success');
        $this->assertFalse($coach->refresh()->is_active);
    }
}
