<?php

namespace Tests\Feature;

use App\Enums\Enums\RelationshipStatus;
use App\Enums\Enums\RelationshipType;
use App\Models\CoachTraineeRelationship;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\CreatesUsers;

/**
 * Coach-facing relationship surface: read-only. Coaches cannot approve, reject or end.
 */
class RelationshipApprovalTest extends FeatureTestCase
{
    use CreatesUsers;

    private function link(int $coachId, int $traineeId, RelationshipStatus $status = RelationshipStatus::ACTIVE, RelationshipType $type = RelationshipType::PRIMARY): CoachTraineeRelationship
    {
        return CoachTraineeRelationship::create([
            'coach_id' => $coachId,
            'trainee_id' => $traineeId,
            'relationship_type' => $type,
            'status' => $status,
            'started_at' => $status === RelationshipStatus::ACTIVE ? now() : null,
        ]);
    }

    public function test_coach_cannot_approve_reject_or_end_relationships(): void
    {
        $coach = $this->createCoach();
        $pending = $this->link($coach->id, $this->createTrainee()->id, RelationshipStatus::PENDING);
        $active = $this->link($coach->id, $this->createTrainee()->id);

        Sanctum::actingAs($coach);

        $this->postJson("/api/v1/coach/requests/{$pending->id}/approve")->assertStatus(404);
        $this->postJson("/api/v1/coach/requests/{$pending->id}/reject")->assertStatus(404);
        $this->postJson("/api/v1/coach/relationships/{$active->id}/end")->assertStatus(404);
        $this->postJson('/api/v1/coach/relationships', [])->assertStatus(405);

        $this->assertDatabaseHas('coach_trainee_relationships', ['id' => $pending->id, 'status' => 'pending']);
        $this->assertDatabaseHas('coach_trainee_relationships', ['id' => $active->id, 'status' => 'active']);
    }

    public function test_coach_can_read_only_own_relationships(): void
    {
        $coach = $this->createCoach();
        $other = $this->createCoach();
        $mine = $this->link($coach->id, $this->createTrainee()->id);
        $this->link($other->id, $this->createTrainee()->id);

        Sanctum::actingAs($coach);

        $response = $this->getJson('/api/v1/coach/relationships')->assertStatus(200);
        $this->assertSame([$mine->id], array_column($response->json('data'), 'id'));
    }

    public function test_coach_relationship_list_hides_former_and_non_active_trainees(): void
    {
        $coach = $this->createCoach();
        $current = $this->link($coach->id, $this->createTrainee()->id);

        foreach ([RelationshipStatus::ENDED, RelationshipStatus::PENDING, RelationshipStatus::REJECTED, RelationshipStatus::CANCELLED] as $status) {
            $row = $this->link($coach->id, $this->createTrainee()->id);
            $row->update(['status' => $status]);
        }

        Sanctum::actingAs($coach);

        $response = $this->getJson('/api/v1/coach/relationships')->assertStatus(200);
        $this->assertSame([$current->id], array_column($response->json('data'), 'id'));

        $this->getJson('/api/v1/coach/relationships?status=ended')->assertStatus(422);
        $this->getJson('/api/v1/coach/requests?status=ended')->assertStatus(404);
        $this->getJson("/api/v1/coach/requests/{$row->id}")->assertStatus(404);
    }

    public function test_coach_client_list_is_scoped_and_paginated(): void
    {
        $coach = $this->createCoach();
        $otherCoach = $this->createCoach();

        $this->link($coach->id, $this->createTrainee()->id);
        $this->link($coach->id, $this->createTrainee()->id);
        $this->link($otherCoach->id, $this->createTrainee()->id);

        Sanctum::actingAs($coach);

        $response = $this->getJson('/api/v1/coach/trainees?per_page=1')->assertStatus(200);

        $this->assertCount(1, $response->json('data'));
        $this->assertSame(2, $response->json('meta.total'));
        $this->assertSame(2, $response->json('meta.last_page'));
        $this->assertSame(1, $response->json('meta.per_page'));
    }

    public function test_coach_trainee_endpoints_do_not_expose_sensitive_fields(): void
    {
        $coach = $this->createCoach();
        $trainee = $this->createTrainee();
        $this->link($coach->id, $trainee->id);

        Sanctum::actingAs($coach);

        $item = $this->getJson('/api/v1/coach/trainees')->assertStatus(200)->json('data.0');
        $this->assertSame(['id', 'name', 'is_active', 'services'], array_keys($item));

        $detail = $this->getJson("/api/v1/coach/trainees/{$trainee->id}")->assertStatus(200)->json('data');
        $this->assertSame(['id', 'name', 'is_active', 'services'], array_keys($detail));
    }

    public function test_unauthenticated_coach_routes_are_rejected(): void
    {
        $this->getJson('/api/v1/coach/requests')->assertStatus(404);
        $this->getJson('/api/v1/coach/relationships')->assertStatus(401);
    }
}
