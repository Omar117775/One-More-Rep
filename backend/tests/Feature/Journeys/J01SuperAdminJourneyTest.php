<?php

namespace Tests\Feature\Journeys;

use App\Models\Role;
use App\Models\User;
use Illuminate\Support\Facades\Notification;

/** Journey 1: super admin provisions people, relationships, services, plans and subscriptions. */
class J01SuperAdminJourneyTest extends JourneyTestCase
{
    protected bool $autoSubscribe = false;

    public function test_admin_provisions_coach_and_trainee_links_them_grants_services_plan_subscription_and_reads_audit(): void
    {
        Notification::fake();
        $admin = $this->journeyAdmin();
        $this->loginAs($admin);

        foreach (['coach' => 'j1.coach@example.com', 'trainee' => 'j1.trainee@example.com'] as $role => $email) {
            $this->postJson('/api/v1/admin/users', [
                'name' => ucfirst($role).' One', 'email' => $email, 'email_confirmation' => $email, 'role' => $role,
            ])->assertCreated()->assertJsonPath('data.roles', [$role]);
        }
        $coach = User::query()->where('email', 'j1.coach@example.com')->firstOrFail();
        $trainee = User::query()->where('email', 'j1.trainee@example.com')->firstOrFail();
        // Invitees verify by e-mail link in production; the journey starts after that step.
        $coach->forceFill(['email_verified_at' => now()])->save();
        $trainee->forceFill(['email_verified_at' => now()])->save();

        $this->loginAs($admin);
        $this->getJson('/api/v1/admin/users')->assertOk();

        $relationshipId = $this->postJson('/api/v1/admin/relationships', ['coach_id' => $coach->id, 'trainee_id' => $trainee->id])
            ->assertCreated()->assertJsonPath('data.status', 'active')->json('data.id');
        $this->postJson("/api/v1/admin/relationships/{$relationshipId}/services", ['service' => 'workout', 'reason' => 'Journey grant'])
            ->assertCreated()->assertJsonPath('data.service', 'workout');
        $this->postJson("/api/v1/admin/relationships/{$relationshipId}/services", ['service' => 'nutrition', 'reason' => 'Journey grant'])
            ->assertCreated()->assertJsonPath('data.service', 'nutrition');
        $this->getJson('/api/v1/admin/relationships')->assertOk()->assertJsonCount(2, 'data.0.services');

        $planId = $this->postJson('/api/v1/admin/subscription-plans', [
            'name' => 'Journey Monthly', 'account_type' => 'trainee', 'duration_unit' => 'months', 'duration_value' => 1, 'price_minor' => 65000,
        ])->assertCreated()->json('data.id');
        $this->postJson("/api/v1/admin/users/{$trainee->id}/subscriptions", ['plan_id' => $planId, 'reason' => 'Welcome gift'])
            ->assertCreated()->assertJsonPath('data.status', 'active');
        $this->getJson("/api/v1/admin/users/{$trainee->id}/subscriptions")->assertOk()->assertJsonCount(1, 'data');

        $actions = collect($this->getJson('/api/v1/admin/audit-logs')->assertOk()->json('data'))->pluck('action')->all();
        foreach (['subscription_plan.created', 'relationship_service.granted'] as $expected) {
            $this->assertContains($expected, $actions);
        }
        $this->assertTrue(collect($actions)->contains(fn ($a) => str_starts_with($a, 'subscription.')), 'Subscription grant is audited.');

        // An admin-created trainee goes through the activation gate (owner decision H) until the admin activates it.
        $this->as($trainee)->getJson('/api/v1/subscription')->assertForbidden()->assertJsonPath('code', 'activation_required');
        $this->as($admin)->postJson("/api/v1/admin/users/{$trainee->id}/activate", ['reason' => 'Onboarded in person'])->assertOk();
        $this->as($trainee->fresh())->getJson('/api/v1/subscription')->assertOk();
    }

    public function test_admin_cannot_act_on_themselves_as_a_coach(): void
    {
        $admin = $this->journeyAdmin();
        $trainee = $this->createTrainee();
        $this->as($admin);

        // A pure super admin has no coach surface at all.
        $this->getJson('/api/v1/coach/trainees')->assertForbidden();
        $this->getJson("/api/v1/coach/trainees/{$trainee->id}/workouts")->assertForbidden();
        $this->getJson('/api/v1/coach/programs')->assertForbidden();

        // A dual-role admin still cannot be assigned as their own coach.
        $admin->roles()->attach(Role::firstOrCreate(['name' => 'coach'])->id);
        $this->as($admin->fresh(['roles']));
        $this->postJson('/api/v1/admin/relationships', ['coach_id' => $admin->id, 'trainee_id' => $trainee->id])
            ->assertStatus(422);
        $this->assertDatabaseCount('coach_trainee_relationships', 0);
    }

    public function test_only_super_admin_reaches_admin_api_and_audit_logs(): void
    {
        foreach ([$this->createCoach(), $this->createTrainee()] as $user) {
            $this->as($user);
            $this->getJson('/api/v1/admin/audit-logs')->assertForbidden();
            $this->getJson('/api/v1/admin/users')->assertForbidden();
        }
        $this->as(null)->getJson('/api/v1/admin/audit-logs')->assertUnauthorized();
    }
}
