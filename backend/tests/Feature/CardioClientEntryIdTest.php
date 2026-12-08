<?php

namespace Tests\Feature;

use App\Models\CardioSession;
use App\Models\Subscription;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\CreatesTrainingData;
use Tests\Concerns\CreatesUsers;

/** POST /trainee/cardio with client_entry_id: a retried request never records a duplicate session. */
class CardioClientEntryIdTest extends FeatureTestCase
{
    use CreatesTrainingData;
    use CreatesUsers;

    private function payload(array $overrides = []): array
    {
        return array_merge([
            'activity_type' => 'running',
            'duration_seconds' => 1800,
            'distance_km' => 5.25,
            'performed_at' => '2026-01-15T08:00:00+00:00',
        ], $overrides);
    }

    public function test_replay_returns_existing_row_with_200(): void
    {
        $trainee = $this->createTrainee();
        Sanctum::actingAs($trainee);
        $key = (string) Str::uuid();

        $first = $this->postJson('/api/v1/trainee/cardio', $this->payload(['client_entry_id' => $key]))
            ->assertCreated()
            ->assertJsonPath('data.client_entry_id', $key);
        $second = $this->postJson('/api/v1/trainee/cardio', $this->payload(['client_entry_id' => $key]))->assertOk();

        $this->assertSame($first->json('data.id'), $second->json('data.id'));
        $this->assertSame(1, CardioSession::query()->where('trainee_id', $trainee->id)->count());
    }

    public function test_requests_without_a_key_create_separate_rows(): void
    {
        $trainee = $this->createTrainee();
        Sanctum::actingAs($trainee);

        $this->postJson('/api/v1/trainee/cardio', $this->payload())->assertCreated();
        $this->postJson('/api/v1/trainee/cardio', $this->payload())->assertCreated();

        $this->assertSame(2, CardioSession::query()->count());
    }

    public function test_key_is_scoped_to_the_trainee(): void
    {
        $key = (string) Str::uuid();
        $a = $this->createTrainee();
        $b = $this->createTrainee();

        Sanctum::actingAs($a);
        $this->postJson('/api/v1/trainee/cardio', $this->payload(['client_entry_id' => $key]))->assertCreated();
        Sanctum::actingAs($b);
        $created = $this->postJson('/api/v1/trainee/cardio', $this->payload(['client_entry_id' => $key]))->assertCreated();

        $this->assertSame($b->id, CardioSession::findOrFail($created->json('data.id'))->trainee_id);
        $this->assertSame(2, CardioSession::query()->count());
    }

    public function test_uppercase_and_lowercase_keys_are_the_same_key(): void
    {
        $trainee = $this->createTrainee();
        Sanctum::actingAs($trainee);
        $key = (string) Str::uuid();

        $this->postJson('/api/v1/trainee/cardio', $this->payload(['client_entry_id' => strtoupper($key)]))->assertCreated();
        $this->postJson('/api/v1/trainee/cardio', $this->payload(['client_entry_id' => $key]))->assertOk();

        $this->assertSame(1, CardioSession::query()->count());
        $this->assertSame($key, CardioSession::query()->firstOrFail()->client_entry_id);
    }

    public function test_key_can_be_reused_after_soft_delete(): void
    {
        if (DB::getDriverName() !== 'pgsql') {
            $this->markTestSkipped('The partial unique index that frees a key on soft delete exists on pgsql only.');
        }

        $trainee = $this->createTrainee();
        Sanctum::actingAs($trainee);
        $key = (string) Str::uuid();

        $id = $this->postJson('/api/v1/trainee/cardio', $this->payload(['client_entry_id' => $key]))->assertCreated()->json('data.id');
        $this->deleteJson("/api/v1/trainee/cardio/{$id}")->assertNoContent();
        $again = $this->postJson('/api/v1/trainee/cardio', $this->payload(['client_entry_id' => $key]))->assertCreated();

        $this->assertNotSame($id, $again->json('data.id'));
    }

    public function test_invalid_key_is_rejected(): void
    {
        Sanctum::actingAs($this->createTrainee());

        $this->postJson('/api/v1/trainee/cardio', $this->payload(['client_entry_id' => 'not-a-uuid']))
            ->assertStatus(422)
            ->assertJsonValidationErrors('client_entry_id');
    }

    public function test_key_cannot_be_changed_on_update(): void
    {
        $trainee = $this->createTrainee();
        Sanctum::actingAs($trainee);
        $id = $this->postJson('/api/v1/trainee/cardio', $this->payload())->assertCreated()->json('data.id');

        $this->patchJson("/api/v1/trainee/cardio/{$id}", ['client_entry_id' => (string) Str::uuid(), 'duration_seconds' => 60])
            ->assertStatus(422)
            ->assertJsonValidationErrors('client_entry_id');
    }

    public function test_replay_with_a_different_payload_is_rejected(): void
    {
        $trainee = $this->createTrainee();
        Sanctum::actingAs($trainee);
        $key = (string) Str::uuid();
        $this->postJson('/api/v1/trainee/cardio', $this->payload(['client_entry_id' => $key]))->assertCreated();

        foreach ([
            ['activity_type' => 'cycling'],
            ['duration_seconds' => 1900],
            ['performed_at' => '2026-01-15T09:00:00+00:00'],
            ['distance_km' => 9.5],
        ] as $change) {
            $this->postJson('/api/v1/trainee/cardio', $this->payload(['client_entry_id' => $key] + $change))
                ->assertStatus(422)
                ->assertJsonValidationErrors('client_entry_id');
        }

        $this->assertSame(1, CardioSession::query()->count());
    }

    public function test_concurrent_first_attempt_returns_the_winning_row(): void
    {
        $trainee = $this->createTrainee();
        Sanctum::actingAs($trainee);
        $key = (string) Str::uuid();
        $fired = false;

        // Simulate a concurrent request committing its row right after our replay lookup found nothing.
        DB::listen(function ($query) use (&$fired, $trainee, $key) {
            if ($fired || ! str_starts_with(strtolower($query->sql), 'select') || ! str_contains($query->sql, 'client_entry_id')) {
                return;
            }
            $fired = true;
            CardioSession::create($this->payload() + ['trainee_id' => $trainee->id, 'client_entry_id' => $key]);
        });

        $this->postJson('/api/v1/trainee/cardio', $this->payload(['client_entry_id' => $key]))->assertOk();

        $this->assertTrue($fired);
        $this->assertSame(1, CardioSession::query()->count());
    }

    public function test_coach_cannot_post_and_does_not_see_the_key(): void
    {
        $coach = $this->createCoach();
        $trainee = $this->createTrainee();
        $this->linkCoach($coach, $trainee);
        $program = $this->makeProgram($coach);
        $key = (string) Str::uuid();
        $cardio = $this->makeCoachCardio($trainee, $program, ['client_entry_id' => $key]);

        Sanctum::actingAs($coach);
        $this->postJson('/api/v1/trainee/cardio', $this->payload(['client_entry_id' => (string) Str::uuid()]))->assertForbidden();

        $response = $this->getJson("/api/v1/coach/trainees/{$trainee->id}/cardio/{$cardio->id}")->assertOk();
        $this->assertArrayNotHasKey('client_entry_id', $response->json('data'));
        $list = $this->getJson("/api/v1/coach/trainees/{$trainee->id}/cardio")->assertOk();
        $this->assertArrayNotHasKey('client_entry_id', $list->json('data.0'));
    }

    public function test_replay_pointing_at_a_different_planned_item_is_rejected(): void
    {
        $coach = $this->createCoach();
        $trainee = $this->createTrainee();
        $this->linkCoach($coach, $trainee);
        $existing = $this->makeCoachCardio($trainee, $this->makeProgram($coach), [
            'client_entry_id' => $key = (string) Str::uuid(),
            'performed_at' => '2026-01-15T08:00:00+00:00',
            'distance_km' => 5.25,
        ]);
        Sanctum::actingAs($trainee);

        // Same activity, duration, time and distance, but now claiming no planned link / another one.
        $this->postJson('/api/v1/trainee/cardio', $this->payload(['client_entry_id' => $key]))
            ->assertStatus(422)->assertJsonValidationErrors('client_entry_id');
        $this->postJson('/api/v1/trainee/cardio', $this->payload(['client_entry_id' => $key, 'workout_day_cardio_item_id' => $existing->workout_day_cardio_item_id + 99, 'schedule_entry_id' => 12345]))
            ->assertStatus(422)->assertJsonValidationErrors('client_entry_id');
        $this->assertSame(1, CardioSession::query()->count());
    }

    public function test_key_held_by_a_soft_deleted_row_never_gives_a_false_200_or_500(): void
    {
        $trainee = $this->createTrainee();
        Sanctum::actingAs($trainee);
        $key = (string) Str::uuid();
        $old = CardioSession::create($this->payload() + ['trainee_id' => $trainee->id, 'client_entry_id' => $key]);
        $old->delete();

        $response = $this->postJson('/api/v1/trainee/cardio', $this->payload(['client_entry_id' => $key]));

        if (DB::getDriverName() === 'pgsql') {
            $response->assertCreated(); // partial index frees the key
        } else {
            $response->assertStatus(422)->assertJsonValidationErrors('client_entry_id');
            $this->assertSame(0, CardioSession::query()->count());
        }
    }

    public function test_lost_workout_feature_blocks_a_new_key_but_not_a_replay(): void
    {
        $trainee = $this->createTrainee();
        Subscription::query()->where('user_id', $trainee->id)->update(['features_workout' => false]);
        $trainee = $trainee->fresh();
        $key = (string) Str::uuid();
        $existing = CardioSession::create($this->payload() + ['trainee_id' => $trainee->id, 'client_entry_id' => $key]);
        Sanctum::actingAs($trainee);

        $this->postJson('/api/v1/trainee/cardio', $this->payload(['client_entry_id' => (string) Str::uuid()]))
            ->assertForbidden()->assertJsonPath('code', 'subscription_feature_required');
        $this->postJson('/api/v1/trainee/cardio', $this->payload(['client_entry_id' => $key]))
            ->assertOk()->assertJsonPath('data.id', $existing->id);
        $this->assertSame(1, CardioSession::query()->count());
    }

    public function test_lapsed_subscription_replay_gets_the_middleware_403(): void
    {
        $trainee = $this->createTrainee();
        $key = (string) Str::uuid();
        CardioSession::create($this->payload() + ['trainee_id' => $trainee->id, 'client_entry_id' => $key]);
        $this->expireSubscriptions($trainee);
        Sanctum::actingAs($trainee);

        $this->postJson('/api/v1/trainee/cardio', $this->payload(['client_entry_id' => $key]))
            ->assertForbidden()->assertJsonPath('code', 'subscription_expired');
        $this->assertSame(1, CardioSession::query()->count());
    }

    public function test_super_admin_cannot_post(): void
    {
        Sanctum::actingAs($this->createSuperAdmin());

        $this->postJson('/api/v1/trainee/cardio', $this->payload(['client_entry_id' => (string) Str::uuid()]))->assertForbidden();
        $this->assertSame(0, CardioSession::query()->count());
    }

    public function test_another_trainee_posting_the_same_key_and_payload_gets_their_own_row(): void
    {
        $key = (string) Str::uuid();
        $a = $this->createTrainee();
        $existing = CardioSession::create($this->payload() + ['trainee_id' => $a->id, 'client_entry_id' => $key]);

        Sanctum::actingAs($this->createTrainee());
        $response = $this->postJson('/api/v1/trainee/cardio', $this->payload(['client_entry_id' => $key]))->assertCreated();

        $this->assertNotSame($existing->id, $response->json('data.id'));
        $this->assertSame(2, CardioSession::query()->count());
    }

    public function test_index_exists_on_pgsql(): void
    {
        if (DB::getDriverName() !== 'pgsql') {
            $this->markTestSkipped('pgsql only.');
        }

        $this->assertNotEmpty(DB::select("select 1 from pg_indexes where indexname = 'cardio_sessions_trainee_client_id_unique'"));
    }
}
