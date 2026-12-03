<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Services\Activation\ActivationService;
use Tests\Concerns\CreatesActivationData;
use Tests\Concerns\CreatesTrainingData;
use Tests\Concerns\CreatesUsers;

/** E2E 2026-12-03 (security review of bug 29): a deleted, never-activated trainee could still be activated by an admin. */
class AdminDeletedAccountActivationTest extends FeatureTestCase
{
    use CreatesActivationData;
    use CreatesTrainingData;
    use CreatesUsers;

    protected bool $autoSubscribe = false;

    public function test_a_deleted_trainee_cannot_be_activated_on_the_web_the_api_or_by_grandfathering(): void
    {
        $admin = $this->createSuperAdmin();
        $trainee = $this->unactivatedTrainee();
        $this->actingAs($admin)->post("/admin/users/{$trainee->id}/delete", ['reason' => 'QA cleanup', 'confirm' => '1'])->assertRedirect('/admin/users');
        $audits = AuditLog::query()->count();

        $this->actingAs($admin)->from("/admin/users/{$trainee->id}/activation")
            ->post("/admin/users/{$trainee->id}/activate", ['reason' => 'QA activation'])
            ->assertSessionHasErrors('user');

        $this->actingAs($admin, 'sanctum')
            ->postJson("/api/v1/admin/users/{$trainee->id}/activate", ['reason' => 'QA activation'])
            ->assertUnprocessable()->assertJsonValidationErrors('user');

        $this->assertFalse(app(ActivationService::class)->grandfather($trainee));

        $this->assertNull($trainee->refresh()->activated_at);
        $this->assertSame($audits, AuditLog::query()->count());
    }
}
