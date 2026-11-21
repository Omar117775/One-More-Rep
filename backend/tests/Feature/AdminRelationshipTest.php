<?php

namespace Tests\Feature;

use App\Enums\Enums\RelationshipStatus;
use App\Enums\Enums\RelationshipType;
use App\Models\BodyMeasurement;
use App\Models\CoachTraineeRelationship;
use App\Models\ServiceEntitlement;
use App\Models\User;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\CreatesTrainingData;
use Tests\Concerns\CreatesUsers;

class AdminRelationshipTest extends FeatureTestCase
{
    use CreatesTrainingData;
    use CreatesUsers;

    private function row(User $coach, User $trainee, RelationshipStatus $status, RelationshipType $type = RelationshipType::PRIMARY): CoachTraineeRelationship
    {
        return CoachTraineeRelationship::create([
            'coach_id' => $coach->id,
            'trainee_id' => $trainee->id,
            'relationship_type' => $type,
            'status' => $status,
            'started_at' => $status === RelationshipStatus::ACTIVE ? now() : null,
            'ended_at' => in_array($status, [RelationshipStatus::ENDED, RelationshipStatus::REJECTED, RelationshipStatus::CANCELLED], true) ? now() : null,
        ]);
    }

    private function assign(User $coach, User $trainee)
    {
        return $this->postJson('/api/v1/admin/relationships', [
            'coach_id' => $coach->id,
            'trainee_id' => $trainee->id,
        ]);
    }

    public function test_admin_assigns_trainee_and_coach_can_then_read_trainee(): void
    {
        $admin = $this->createSuperAdmin();
        $coach = $this->createCoach();
        $trainee = $this->createTrainee();

        Sanctum::actingAs($coach);
        $this->getJson("/api/v1/coach/trainees/{$trainee->id}")->assertNotFound();

        Sanctum::actingAs($admin);
        $this->assign($coach, $trainee)
            ->assertStatus(201)
            ->assertJsonPath('data.status', 'active')
            ->assertJsonPath('data.relationship_type', 'primary')
            ->assertJsonPath('data.coach_id', $coach->id)
            ->assertJsonPath('data.trainee_id', $trainee->id);

        $this->assertNotNull(CoachTraineeRelationship::first()->started_at);
        $this->assertDatabaseHas('audit_logs', [
            'actor_user_id' => $admin->id,
            'action' => 'coach_relationship.assigned',
        ]);

        Sanctum::actingAs($coach);
        $this->getJson("/api/v1/coach/trainees/{$trainee->id}")->assertStatus(200);
    }

    public function test_assign_prohibits_lifecycle_fields(): void
    {
        Sanctum::actingAs($this->createSuperAdmin());
        $coach = $this->createCoach();
        $trainee = $this->createTrainee();

        foreach (['status' => 'ended', 'relationship_type' => 'secondary', 'started_at' => '2020-01-01', 'ended_at' => '2020-01-01'] as $field => $value) {
            $this->postJson('/api/v1/admin/relationships', [
                'coach_id' => $coach->id,
                'trainee_id' => $trainee->id,
                $field => $value,
            ])->assertStatus(422)->assertJsonValidationErrors($field);
        }

        $this->assertDatabaseCount('coach_trainee_relationships', 0);
    }

    public function test_a_trainee_may_have_several_active_coaches_but_a_pair_only_once(): void
    {
        Sanctum::actingAs($this->createSuperAdmin());
        $trainee = $this->createTrainee();
        $first = $this->createCoach();
        $second = $this->createCoach();

        $this->assign($first, $trainee)->assertStatus(201);
        $this->assign($second, $trainee)->assertStatus(201);
        $this->assign($first, $trainee)->assertStatus(422)->assertJsonValidationErrors('trainee_id');
        $this->assign($second, $trainee)->assertStatus(422)->assertJsonValidationErrors('trainee_id');

        $this->assertSame(2, CoachTraineeRelationship::where('status', 'active')->count());
        $this->assertSame(0, ServiceEntitlement::count(), 'assign without services grants nothing');
    }

    public function test_invalid_targets_are_rejected(): void
    {
        Sanctum::actingAs($this->createSuperAdmin());
        $coach = $this->createCoach();
        $trainee = $this->createTrainee();

        $this->assign($this->createTrainee(), $trainee)->assertStatus(422)->assertJsonValidationErrors('coach_id');
        $this->assign($this->createCoach(['is_active' => false]), $trainee)->assertStatus(422)->assertJsonValidationErrors('coach_id');
        $this->assign($this->createCoach(['email_verified_at' => null]), $trainee)->assertStatus(422)->assertJsonValidationErrors('coach_id');
        $this->assign($coach, $this->createCoach())->assertStatus(422)->assertJsonValidationErrors('trainee_id');
        $this->assign($coach, $this->createTrainee(['is_active' => false]))->assertStatus(422)->assertJsonValidationErrors('trainee_id');
        $this->assign($coach, $coach)->assertStatus(422);
        $this->postJson('/api/v1/admin/relationships', ['coach_id' => 999999, 'trainee_id' => $trainee->id])
            ->assertStatus(422)->assertJsonValidationErrors('coach_id');
        $this->postJson('/api/v1/admin/relationships', [])->assertStatus(422);

        $this->assertDatabaseCount('coach_trainee_relationships', 0);
    }

    public function test_assign_cancels_only_the_legacy_pending_row_of_the_same_pair(): void
    {
        $admin = $this->createSuperAdmin();
        $coach = $this->createCoach();
        $trainee = $this->createTrainee();
        $otherCoachPending = $this->row($this->createCoach(), $trainee, RelationshipStatus::PENDING);
        $samePair = $this->row($coach, $trainee, RelationshipStatus::PENDING, RelationshipType::SECONDARY);

        Sanctum::actingAs($admin);
        $this->assign($coach, $trainee)->assertStatus(201);

        $this->assertDatabaseHas('coach_trainee_relationships', ['id' => $otherCoachPending->id, 'status' => 'pending']);
        $this->assertDatabaseHas('coach_trainee_relationships', ['id' => $samePair->id, 'status' => 'cancelled']);
        $this->assertDatabaseHas('audit_logs', ['actor_user_id' => $admin->id, 'action' => 'coach_relationship.cancelled', 'entity_id' => $samePair->id]);
    }

    public function test_admin_end_revokes_access_preserves_history_and_ends_assignments(): void
    {
        $admin = $this->createSuperAdmin();
        $coach = $this->createCoach();
        $trainee = $this->createTrainee();
        $relationship = $this->row($coach, $trainee, RelationshipStatus::ACTIVE);
        $program = $this->makeProgram($coach);
        $assignment = $this->makeAssignment($coach, $trainee, $program);
        $session = $this->makeSession($trainee, $assignment);
        $cardio = $this->makeCardio($trainee);
        $measurement = BodyMeasurement::create([
            'trainee_id' => $trainee->id,
            'weight_kg' => 80,
            'measured_on' => now()->toDateString(),
        ]);

        Sanctum::actingAs($admin);
        $this->postJson("/api/v1/admin/relationships/{$relationship->id}/end")
            ->assertStatus(200)
            ->assertJsonPath('data.status', 'ended');

        $this->assertNotNull($relationship->fresh()->ended_at);
        $this->assertSame('ended', $assignment->fresh()->status->value);
        $this->assertDatabaseHas('workout_sessions', ['id' => $session->id]);
        $this->assertDatabaseHas('cardio_sessions', ['id' => $cardio->id]);
        $this->assertDatabaseHas('body_measurements', ['id' => $measurement->id]);
        $this->assertDatabaseHas('audit_logs', ['actor_user_id' => $admin->id, 'action' => 'coach_relationship.ended', 'entity_id' => $relationship->id]);
        $this->assertDatabaseHas('audit_logs', ['actor_user_id' => $admin->id, 'action' => 'workout_assignment.ended', 'entity_id' => $assignment->id]);

        Sanctum::actingAs($coach);
        $this->getJson("/api/v1/coach/trainees/{$trainee->id}")->assertNotFound();
        $this->getJson('/api/v1/coach/assignments')->assertStatus(200)->assertJsonCount(0, 'data');

        Sanctum::actingAs($admin);
        $this->postJson("/api/v1/admin/relationships/{$relationship->id}/end")->assertStatus(422);
    }

    public function test_reassign_after_end_works(): void
    {
        Sanctum::actingAs($this->createSuperAdmin());
        $trainee = $this->createTrainee();
        $first = $this->createCoach();
        $second = $this->createCoach();

        $id = $this->assign($first, $trainee)->assertStatus(201)->json('data.id');
        $this->postJson("/api/v1/admin/relationships/{$id}/end")->assertStatus(200);
        $this->assign($second, $trainee)->assertStatus(201);
        $this->assign($first, $this->createTrainee())->assertStatus(201);

        $this->assertDatabaseCount('coach_trainee_relationships', 3);
        $this->assertDatabaseHas('coach_trainee_relationships', ['id' => $id, 'status' => 'ended']);
    }

    public function test_admin_rejects_legacy_pending_row(): void
    {
        $admin = $this->createSuperAdmin();
        $pending = $this->row($this->createCoach(), $this->createTrainee(), RelationshipStatus::PENDING);
        $active = $this->row($this->createCoach(), $this->createTrainee(), RelationshipStatus::ACTIVE);

        Sanctum::actingAs($admin);
        $this->postJson("/api/v1/admin/relationships/{$pending->id}/reject")
            ->assertStatus(200)
            ->assertJsonPath('data.status', 'rejected');
        $this->postJson("/api/v1/admin/relationships/{$pending->id}/reject")->assertStatus(422);
        $this->postJson("/api/v1/admin/relationships/{$active->id}/reject")->assertStatus(422);
        $this->postJson('/api/v1/admin/relationships/999999/reject')->assertStatus(404);

        $this->assertDatabaseHas('audit_logs', ['actor_user_id' => $admin->id, 'action' => 'coach_relationship.rejected', 'entity_id' => $pending->id]);
    }

    public function test_admin_can_list_with_filters_and_pagination(): void
    {
        $coachA = $this->createCoach();
        $coachB = $this->createCoach();
        $traineeA = $this->createTrainee();
        $this->row($coachA, $traineeA, RelationshipStatus::ACTIVE);
        $this->row($coachB, $this->createTrainee(), RelationshipStatus::ENDED);
        $this->row($coachB, $this->createTrainee(), RelationshipStatus::PENDING);

        Sanctum::actingAs($this->createSuperAdmin());

        $this->getJson('/api/v1/admin/relationships?per_page=2')->assertStatus(200)
            ->assertJsonCount(2, 'data')->assertJsonPath('meta.total', 3);
        $this->getJson('/api/v1/admin/relationships?status=ended')->assertJsonCount(1, 'data');
        $this->getJson("/api/v1/admin/relationships?coach_id={$coachB->id}")->assertJsonCount(2, 'data');
        $this->getJson("/api/v1/admin/relationships?trainee_id={$traineeA->id}")->assertJsonCount(1, 'data');
        $this->getJson('/api/v1/admin/relationships?status=bogus')->assertStatus(422);
    }

    public function test_non_admins_cannot_use_admin_relationship_routes(): void
    {
        $coach = $this->createCoach();
        $trainee = $this->createTrainee();
        $relationship = $this->row($coach, $trainee, RelationshipStatus::ACTIVE);
        $pending = $this->row($coach, $this->createTrainee(), RelationshipStatus::PENDING);

        foreach ([$coach, $trainee] as $actor) {
            Sanctum::actingAs($actor);
            $this->getJson('/api/v1/admin/relationships')->assertStatus(403);
            $this->assign($coach, $this->createTrainee())->assertStatus(403);
            $this->postJson("/api/v1/admin/relationships/{$relationship->id}/end")->assertStatus(403);
            $this->postJson("/api/v1/admin/relationships/{$pending->id}/reject")->assertStatus(403);
        }

        $this->assertDatabaseHas('coach_trainee_relationships', ['id' => $relationship->id, 'status' => 'active']);
        $this->assertDatabaseHas('coach_trainee_relationships', ['id' => $pending->id, 'status' => 'pending']);
        $this->assertDatabaseCount('coach_trainee_relationships', 2);
    }

    public function test_unauthenticated_admin_relationship_routes_are_rejected(): void
    {
        $this->getJson('/api/v1/admin/relationships')->assertStatus(401);
        $this->postJson('/api/v1/admin/relationships', [])->assertStatus(401);
    }

    public function test_active_trainee_relationships_include_every_active_coach(): void
    {
        $trainee = $this->createTrainee();
        $this->row($this->createCoach(), $trainee, RelationshipStatus::ACTIVE, RelationshipType::SECONDARY);
        $this->row($this->createCoach(), $trainee, RelationshipStatus::ACTIVE);
        $this->row($this->createCoach(), $trainee, RelationshipStatus::ENDED);

        $this->assertSame(2, $trainee->activeTraineeRelationships()->count());
    }
}
