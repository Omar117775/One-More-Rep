<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use Tests\Concerns\CreatesUsers;

/** E2E 2026-12-03: the user page listed audit events as raw codes ("user.registered") in the Arabic dashboard. */
class AdminUserAuditActionLabelTest extends FeatureTestCase
{
    use CreatesUsers;

    public function test_the_user_page_labels_audit_actions_like_the_audit_log(): void
    {
        $admin = $this->createSuperAdmin();
        $trainee = $this->createTrainee();
        AuditLog::create(['actor_user_id' => null, 'action' => 'user.registered', 'entity_type' => $trainee->getMorphClass(), 'entity_id' => $trainee->id, 'metadata' => ['role' => 'trainee']]);

        $this->actingAs($admin)->withUnencryptedCookie('omr_locale', 'ar')->get("/admin/users/{$trainee->id}")->assertOk()
            ->assertSee('<span class="badge badge-gold">تسجيل مستخدم</span>', false)
            ->assertDontSee('>user.registered<', false);
    }
}
