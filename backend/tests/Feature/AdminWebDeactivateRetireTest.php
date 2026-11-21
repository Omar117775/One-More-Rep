<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\CoachPlanPrice;
use App\Models\KnowledgeSource;
use Illuminate\Support\Facades\Auth;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\CreatesActivationData;
use Tests\Concerns\CreatesKnowledge;
use Tests\Concerns\CreatesTrainingData;
use Tests\Concerns\CreatesUsers;

/** G43: web routes admin/coach-prices/{id}/deactivate and admin/knowledge/{id}/retire (authorization, effect, audit). */
class AdminWebDeactivateRetireTest extends FeatureTestCase
{
    use CreatesActivationData;
    use CreatesKnowledge;
    use CreatesTrainingData;
    use CreatesUsers;

    protected bool $autoSubscribe = false;

    private function price(): CoachPlanPrice
    {
        $admin = $this->createSuperAdmin();
        $coach = $this->createCoach();
        $plan = $this->servicePlan();

        Sanctum::actingAs($admin);
        $id = $this->postJson('/api/v1/admin/coach-plan-prices', [
            'plan_id' => $plan->id, 'coach_id' => $coach->id, 'price_minor' => 30000, 'is_available' => true, 'reason' => 'Negotiated rate',
        ])->assertCreated()->json('data.id');

        Auth::forgetGuards();
        Auth::shouldUse('web');

        return CoachPlanPrice::query()->findOrFail($id);
    }

    public function test_coach_price_deactivate_requires_super_admin(): void
    {
        $price = $this->price();
        $coach = $this->createCoach();
        $trainee = $this->createTrainee();

        $this->post("/admin/coach-prices/{$price->id}/deactivate")->assertRedirect('/login');
        $this->actingAs($coach)->post("/admin/coach-prices/{$price->id}/deactivate")->assertForbidden();
        $this->actingAs($trainee)->post("/admin/coach-prices/{$price->id}/deactivate")->assertForbidden();

        $this->assertNull($price->fresh()->deactivated_at);
        $this->assertSame(0, AuditLog::query()->where('action', 'coach_plan_price.deactivated')->count());
    }

    public function test_coach_price_deactivate_effect_and_audit(): void
    {
        $price = $this->price();
        $admin = $this->createSuperAdmin();

        $this->actingAs($admin)->post("/admin/coach-prices/{$price->id}/deactivate", ['reason' => 'Rate ended'])
            ->assertRedirect(route('admin.coach-prices'))->assertSessionHas('success');

        $row = $price->fresh();
        $this->assertNotNull($row->deactivated_at);
        $this->assertSame($admin->id, $row->deactivated_by);
        $this->assertSame(30000, $row->price_minor, 'history keeps the price');
        $log = AuditLog::query()->where('action', 'coach_plan_price.deactivated')->firstOrFail();
        $this->assertSame($admin->id, $log->actor_user_id);
        $this->assertSame($price->id, (int) $log->entity_id);

        $this->actingAs($admin)->post('/admin/coach-prices/999999/deactivate')->assertNotFound();
        $this->actingAs($admin)->post("/admin/coach-prices/{$price->id}/deactivate", ['reason' => str_repeat('x', 501)])->assertSessionHasErrors('reason');
    }

    public function test_knowledge_retire_requires_super_admin(): void
    {
        $admin = $this->createSuperAdmin();
        $source = $this->makeSource([], $admin->id);
        $coach = $this->createCoach();
        $trainee = $this->createTrainee();

        $this->post("/admin/knowledge/{$source->id}/retire")->assertRedirect('/login');
        $this->actingAs($coach)->post("/admin/knowledge/{$source->id}/retire")->assertForbidden();
        $this->actingAs($trainee)->post("/admin/knowledge/{$source->id}/retire")->assertForbidden();

        $this->assertSame('approved', $source->fresh()->status->value);
        $this->assertSame(0, AuditLog::query()->where('action', 'knowledge_source.retired')->count());
    }

    public function test_knowledge_retire_effect_and_audit(): void
    {
        $admin = $this->createSuperAdmin();
        $source = $this->makeSource([], $admin->id);

        $this->actingAs($admin)->post("/admin/knowledge/{$source->id}/retire")
            ->assertRedirect(route('admin.knowledge.show', $source->id))->assertSessionHas('success');

        $row = KnowledgeSource::query()->findOrFail($source->id);
        $this->assertSame('retired', $row->status->value);
        $this->assertNotNull($row->retired_at);
        $log = AuditLog::query()->where('action', 'knowledge_source.retired')->firstOrFail();
        $this->assertSame($admin->id, $log->actor_user_id);
        $this->assertTrue($log->metadata['was_approved']);

        // Retiring twice is refused and does not add a second audit row.
        $this->actingAs($admin)->post("/admin/knowledge/{$source->id}/retire")->assertRedirect();
        $this->assertSame(1, AuditLog::query()->where('action', 'knowledge_source.retired')->count());

        $this->actingAs($admin)->post('/admin/knowledge/999999/retire')->assertNotFound();
    }
}
