<?php

namespace Tests\Feature;

use App\Enums\Enums\RelationshipStatus;
use App\Enums\Enums\RelationshipType;
use App\Models\CoachTraineeRelationship;
use App\Models\User;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\CreatesUsers;

/**
 * Trainee-facing relationship surface: read-only. Mutations are super_admin only.
 */
class RelationshipRequestTest extends FeatureTestCase
{
    use CreatesUsers;

    private function link(User $coach, User $trainee, RelationshipStatus $status = RelationshipStatus::ACTIVE): CoachTraineeRelationship
    {
        return CoachTraineeRelationship::create([
            'coach_id' => $coach->id,
            'trainee_id' => $trainee->id,
            'relationship_type' => RelationshipType::PRIMARY,
            'status' => $status,
            'started_at' => $status === RelationshipStatus::ACTIVE ? now() : null,
        ]);
    }

    public function test_trainee_cannot_request_cancel_or_end_relationships(): void
    {
        $trainee = $this->createTrainee();
        $coach = $this->createCoach();
        $active = $this->link($coach, $trainee);
        $pending = $this->link($this->createCoach(), $this->createTrainee(), RelationshipStatus::PENDING);

        Sanctum::actingAs($trainee);

        $this->postJson('/api/v1/trainee/relationships', ['coach_id' => $coach->id])->assertStatus(405);
        foreach ([$active, $pending] as $relationship) {
            $this->postJson("/api/v1/trainee/relationships/{$relationship->id}/cancel")->assertStatus(404);
            $this->postJson("/api/v1/trainee/relationships/{$relationship->id}/end")->assertStatus(404);
        }

        $this->assertDatabaseHas('coach_trainee_relationships', ['id' => $active->id, 'status' => 'active']);
        $this->assertDatabaseHas('coach_trainee_relationships', ['id' => $pending->id, 'status' => 'pending']);
        $this->assertDatabaseCount('coach_trainee_relationships', 2);
    }

    public function test_trainee_lists_only_own_relationships(): void
    {
        $trainee = $this->createTrainee();
        $other = $this->createTrainee();
        $mine = $this->link($this->createCoach(), $trainee);
        $this->link($this->createCoach(), $other);

        Sanctum::actingAs($trainee);

        $response = $this->getJson('/api/v1/trainee/relationships')->assertStatus(200);
        $data = $response->json('data');

        $this->assertCount(1, $data);
        $this->assertSame($trainee->id, $data[0]['trainee_id']);
        $this->assertArrayNotHasKey('email', $data[0]['coach']);

        $this->getJson("/api/v1/trainee/relationships/{$mine->id}")->assertStatus(200);
    }

    public function test_trainee_cannot_view_another_trainees_relationship(): void
    {
        $other = $this->createTrainee();
        $relationship = $this->link($this->createCoach(), $other);

        Sanctum::actingAs($this->createTrainee());

        $this->getJson("/api/v1/trainee/relationships/{$relationship->id}")->assertStatus(404);
    }

    public function test_coach_and_super_admin_cannot_use_trainee_relationship_routes(): void
    {
        Sanctum::actingAs($this->createCoach());
        $this->getJson('/api/v1/trainee/relationships')->assertStatus(403);

        Sanctum::actingAs($this->createSuperAdmin());
        $this->getJson('/api/v1/trainee/relationships')->assertStatus(403);
    }

    public function test_unauthenticated_request_is_rejected(): void
    {
        $this->getJson('/api/v1/trainee/relationships')->assertStatus(401);
    }

    public function test_coach_directory_hides_inactive_coaches_and_emails(): void
    {
        $trainee = $this->createTrainee();
        $coach = $this->createCoach();
        $inactive = $this->createCoach(['is_active' => false]);
        $unverified = $this->createCoach(['email_verified_at' => null]);

        Sanctum::actingAs($trainee);

        $response = $this->getJson('/api/v1/coaches')->assertStatus(200);
        $ids = array_column($response->json('data'), 'id');

        $this->assertContains($coach->id, $ids);
        $this->assertNotContains($inactive->id, $ids);
        $this->assertNotContains($unverified->id, $ids);
        $this->assertArrayNotHasKey('email', $response->json('data.0'));

        $this->getJson("/api/v1/coaches/{$inactive->id}")->assertStatus(404);
        $this->getJson("/api/v1/coaches/{$unverified->id}")->assertStatus(404);
        $this->getJson("/api/v1/coaches/{$trainee->id}")->assertStatus(404);
    }

    public function test_coach_directory_requires_authentication(): void
    {
        $this->getJson('/api/v1/coaches')->assertStatus(401);
    }
}
