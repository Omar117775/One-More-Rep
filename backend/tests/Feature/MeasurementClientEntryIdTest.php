<?php

namespace Tests\Feature;

use App\Models\BodyMeasurement;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\CreatesTrainingData;
use Tests\Concerns\CreatesUsers;

/** POST /trainee/progress with client_entry_id: a retried request never records a duplicate measurement. */
class MeasurementClientEntryIdTest extends FeatureTestCase
{
    use CreatesTrainingData;
    use CreatesUsers;

    private function payload(array $overrides = []): array
    {
        return array_merge([
            'measured_on' => now()->subDay()->toDateString(),
            'weight_kg' => 82.5,
            'waist_cm' => 84,
        ], $overrides);
    }

    public function test_replay_returns_existing_row_with_200(): void
    {
        $trainee = $this->createTrainee();
        Sanctum::actingAs($trainee);
        $key = (string) Str::uuid();

        $first = $this->postJson('/api/v1/trainee/progress', $this->payload(['client_entry_id' => $key]))
            ->assertCreated()
            ->assertJsonPath('data.client_entry_id', $key);
        $second = $this->postJson('/api/v1/trainee/progress', $this->payload(['client_entry_id' => $key]))->assertOk();

        $this->assertSame($first->json('data.id'), $second->json('data.id'));
        $this->assertSame(1, BodyMeasurement::query()->where('trainee_id', $trainee->id)->count());
    }

    public function test_requests_without_a_key_create_separate_rows(): void
    {
        Sanctum::actingAs($this->createTrainee());

        $this->postJson('/api/v1/trainee/progress', $this->payload())->assertCreated();
        $this->postJson('/api/v1/trainee/progress', $this->payload())->assertCreated();

        $this->assertSame(2, BodyMeasurement::query()->count());
    }

    public function test_key_is_scoped_to_the_trainee(): void
    {
        $key = (string) Str::uuid();
        $a = $this->createTrainee();
        $b = $this->createTrainee();

        Sanctum::actingAs($a);
        $this->postJson('/api/v1/trainee/progress', $this->payload(['client_entry_id' => $key]))->assertCreated();
        Sanctum::actingAs($b);
        $created = $this->postJson('/api/v1/trainee/progress', $this->payload(['client_entry_id' => $key]))->assertCreated();

        $this->assertSame($b->id, BodyMeasurement::findOrFail($created->json('data.id'))->trainee_id);
        $this->assertSame(2, BodyMeasurement::query()->count());
    }

    public function test_uppercase_and_lowercase_keys_are_the_same_key(): void
    {
        Sanctum::actingAs($this->createTrainee());
        $key = (string) Str::uuid();

        $this->postJson('/api/v1/trainee/progress', $this->payload(['client_entry_id' => strtoupper($key)]))->assertCreated();
        $this->postJson('/api/v1/trainee/progress', $this->payload(['client_entry_id' => $key]))->assertOk();

        $this->assertSame(1, BodyMeasurement::query()->count());
        $this->assertSame($key, BodyMeasurement::query()->firstOrFail()->client_entry_id);
    }

    public function test_key_can_be_reused_after_soft_delete(): void
    {
        if (DB::getDriverName() !== 'pgsql') {
            $this->markTestSkipped('The partial unique index that frees a key on soft delete exists on pgsql only.');
        }

        Sanctum::actingAs($this->createTrainee());
        $key = (string) Str::uuid();

        $id = $this->postJson('/api/v1/trainee/progress', $this->payload(['client_entry_id' => $key]))->assertCreated()->json('data.id');
        $this->deleteJson("/api/v1/trainee/progress/{$id}")->assertNoContent();
        $again = $this->postJson('/api/v1/trainee/progress', $this->payload(['client_entry_id' => $key]))->assertCreated();

        $this->assertNotSame($id, $again->json('data.id'));
    }

    public function test_invalid_key_is_rejected(): void
    {
        Sanctum::actingAs($this->createTrainee());

        $this->postJson('/api/v1/trainee/progress', $this->payload(['client_entry_id' => 'not-a-uuid']))
            ->assertStatus(422)
            ->assertJsonValidationErrors('client_entry_id');
    }

    public function test_key_cannot_be_changed_on_update(): void
    {
        Sanctum::actingAs($this->createTrainee());
        $id = $this->postJson('/api/v1/trainee/progress', $this->payload())->assertCreated()->json('data.id');

        $this->patchJson("/api/v1/trainee/progress/{$id}", ['client_entry_id' => (string) Str::uuid(), 'weight_kg' => 80])
            ->assertStatus(422)
            ->assertJsonValidationErrors('client_entry_id');
    }

    public function test_replay_with_a_different_payload_is_rejected(): void
    {
        Sanctum::actingAs($this->createTrainee());
        $key = (string) Str::uuid();
        $this->postJson('/api/v1/trainee/progress', $this->payload(['client_entry_id' => $key]))->assertCreated();

        foreach ([
            ['weight_kg' => 90],
            ['waist_cm' => 70],
            ['arm_cm' => 35],
            ['measured_on' => now()->subDays(2)->toDateString()],
        ] as $change) {
            $this->postJson('/api/v1/trainee/progress', $this->payload(['client_entry_id' => $key] + $change))
                ->assertStatus(422)
                ->assertJsonValidationErrors('client_entry_id');
        }

        $this->assertSame(1, BodyMeasurement::query()->count());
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
            BodyMeasurement::create($this->payload() + ['trainee_id' => $trainee->id, 'client_entry_id' => $key]);
        });

        $this->postJson('/api/v1/trainee/progress', $this->payload(['client_entry_id' => $key]))->assertOk();

        $this->assertTrue($fired);
        $this->assertSame(1, BodyMeasurement::query()->count());
    }

    public function test_coach_cannot_post_and_does_not_see_the_key(): void
    {
        $coach = $this->createCoach();
        $trainee = $this->createTrainee();
        $this->linkCoach($coach, $trainee);
        $measurement = BodyMeasurement::create($this->payload() + ['trainee_id' => $trainee->id, 'client_entry_id' => (string) Str::uuid()]);

        Sanctum::actingAs($coach);
        $this->postJson('/api/v1/trainee/progress', $this->payload(['client_entry_id' => (string) Str::uuid()]))->assertForbidden();

        $show = $this->getJson("/api/v1/coach/trainees/{$trainee->id}/progress/{$measurement->id}")->assertOk();
        $this->assertArrayNotHasKey('client_entry_id', $show->json('data'));
        $list = $this->getJson("/api/v1/coach/trainees/{$trainee->id}/progress")->assertOk();
        $this->assertArrayNotHasKey('client_entry_id', $list->json('data.0'));
    }

    public function test_key_held_by_a_soft_deleted_row_never_gives_a_false_200_or_500(): void
    {
        $trainee = $this->createTrainee();
        Sanctum::actingAs($trainee);
        $key = (string) Str::uuid();
        BodyMeasurement::create($this->payload() + ['trainee_id' => $trainee->id, 'client_entry_id' => $key])->delete();

        $response = $this->postJson('/api/v1/trainee/progress', $this->payload(['client_entry_id' => $key]));

        if (DB::getDriverName() === 'pgsql') {
            $response->assertCreated(); // partial index frees the key
        } else {
            $response->assertStatus(422)->assertJsonValidationErrors('client_entry_id');
            $this->assertSame(0, BodyMeasurement::query()->count());
        }
    }

    public function test_unique_violation_without_a_matching_live_row_gives_no_false_200(): void
    {
        $trainee = $this->createTrainee();
        Sanctum::actingAs($trainee);
        $key = (string) Str::uuid();
        $fired = false;

        // A row holding the key appears (already soft-deleted) right after the replay lookup found nothing.
        DB::listen(function ($query) use (&$fired, $trainee, $key) {
            if ($fired || ! str_starts_with(strtolower($query->sql), 'select') || ! str_contains($query->sql, 'client_entry_id')) {
                return;
            }
            $fired = true;
            BodyMeasurement::create($this->payload() + ['trainee_id' => $trainee->id, 'client_entry_id' => $key])->delete();
        });

        $response = $this->postJson('/api/v1/trainee/progress', $this->payload(['client_entry_id' => $key]));

        $this->assertTrue($fired);
        $this->assertNotSame(200, $response->getStatusCode());
        if (DB::getDriverName() !== 'pgsql') {
            $response->assertStatus(422)->assertJsonValidationErrors('client_entry_id');
        }
    }

    public function test_lapsed_subscription_replay_gets_the_middleware_403(): void
    {
        $trainee = $this->createTrainee();
        $key = (string) Str::uuid();
        BodyMeasurement::create($this->payload() + ['trainee_id' => $trainee->id, 'client_entry_id' => $key]);
        $this->expireSubscriptions($trainee);
        Sanctum::actingAs($trainee);

        $this->postJson('/api/v1/trainee/progress', $this->payload(['client_entry_id' => $key]))
            ->assertForbidden()->assertJsonPath('code', 'subscription_expired');
        $this->assertSame(1, BodyMeasurement::query()->count());
    }

    public function test_super_admin_cannot_post(): void
    {
        Sanctum::actingAs($this->createSuperAdmin());

        $this->postJson('/api/v1/trainee/progress', $this->payload(['client_entry_id' => (string) Str::uuid()]))->assertForbidden();
        $this->assertSame(0, BodyMeasurement::query()->count());
    }

    public function test_another_trainee_posting_the_same_key_and_payload_gets_their_own_row(): void
    {
        $key = (string) Str::uuid();
        $a = $this->createTrainee();
        $existing = BodyMeasurement::create($this->payload() + ['trainee_id' => $a->id, 'client_entry_id' => $key]);

        Sanctum::actingAs($this->createTrainee());
        $response = $this->postJson('/api/v1/trainee/progress', $this->payload(['client_entry_id' => $key]))->assertCreated();

        $this->assertNotSame($existing->id, $response->json('data.id'));
        $this->assertSame(2, BodyMeasurement::query()->count());
    }

    public function test_index_exists_on_pgsql(): void
    {
        if (DB::getDriverName() !== 'pgsql') {
            $this->markTestSkipped('pgsql only.');
        }

        $this->assertNotEmpty(DB::select("select 1 from pg_indexes where indexname = 'body_measurements_trainee_client_id_unique'"));
    }
}
