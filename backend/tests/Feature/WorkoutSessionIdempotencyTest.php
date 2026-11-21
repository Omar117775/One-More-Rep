<?php

namespace Tests\Feature;

use App\Models\User;
use App\Models\WorkoutSession;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\CreatesTrainingData;
use Tests\Concerns\CreatesUsers;

/** POST /trainee/sessions with client_session_id: a retried request never logs a duplicate session. */
class WorkoutSessionIdempotencyTest extends FeatureTestCase
{
    use CreatesTrainingData;
    use CreatesUsers;

    /** @return array{0: User, 1: array<string, mixed>} */
    private function setUpSession(?string $clientId): array
    {
        $coach = $this->createCoach();
        $trainee = $this->createTrainee();
        $this->linkCoach($coach, $trainee);
        $program = $this->makeProgram($coach);
        $assignment = $this->makeAssignment($coach, $trainee, $program);
        $exercise = $program->days->first()->exercises->first()->exercise;

        $payload = [
            'assignment_id' => $assignment->id,
            'started_at' => now()->subHours(2)->toIso8601String(),
            'completed_at' => now()->subHour()->toIso8601String(),
            'sets' => [['exercise_id' => $exercise->id, 'set_number' => 1, 'weight_kg' => 60, 'reps' => 10, 'is_completed' => true]],
        ];

        if ($clientId !== null) {
            $payload['client_session_id'] = $clientId;
        }

        return [$trainee, $payload];
    }

    public function test_retry_with_same_client_id_returns_existing_session_without_duplicate(): void
    {
        [$trainee, $payload] = $this->setUpSession((string) Str::uuid());
        Sanctum::actingAs($trainee);

        $first = $this->postJson('/api/v1/trainee/sessions', $payload)->assertCreated();
        $second = $this->postJson('/api/v1/trainee/sessions', $payload)->assertOk();

        $this->assertSame($first->json('data.id'), $second->json('data.id'));
        $this->assertSame(1, WorkoutSession::where('trainee_id', $trainee->id)->count());
    }

    public function test_client_id_is_case_insensitive_and_scoped_to_the_trainee(): void
    {
        $uuid = (string) Str::uuid();
        [$trainee, $payload] = $this->setUpSession($uuid);
        Sanctum::actingAs($trainee);

        $this->postJson('/api/v1/trainee/sessions', $payload)->assertCreated();
        $this->postJson('/api/v1/trainee/sessions', ['client_session_id' => strtoupper($uuid)] + $payload)->assertOk();
        $this->assertSame(1, WorkoutSession::where('trainee_id', $trainee->id)->count());

        // Another trainee using the same key gets their own session, never someone else's.
        [$other, $otherPayload] = $this->setUpSession($uuid);
        Sanctum::actingAs($other);
        $created = $this->postJson('/api/v1/trainee/sessions', $otherPayload)->assertCreated();
        $this->assertSame($other->id, WorkoutSession::findOrFail($created->json('data.id'))->trainee_id);
    }

    public function test_without_client_id_each_request_creates_a_session(): void
    {
        [$trainee, $payload] = $this->setUpSession(null);
        Sanctum::actingAs($trainee);

        $this->postJson('/api/v1/trainee/sessions', $payload)->assertCreated();
        $this->postJson('/api/v1/trainee/sessions', $payload)->assertCreated();
        $this->assertSame(2, WorkoutSession::where('trainee_id', $trainee->id)->count());
    }

    public function test_client_id_must_be_a_uuid(): void
    {
        [$trainee, $payload] = $this->setUpSession('not-a-uuid');
        Sanctum::actingAs($trainee);

        $this->postJson('/api/v1/trainee/sessions', $payload)->assertStatus(422)->assertJsonValidationErrors('client_session_id');
    }
}
