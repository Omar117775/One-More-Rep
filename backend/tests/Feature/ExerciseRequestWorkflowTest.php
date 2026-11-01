<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\Exercise;
use App\Models\ExerciseRequest;
use App\Services\Training\ExerciseRequestService;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;
use Tests\Concerns\CreatesTrainingData;
use Tests\Concerns\CreatesUsers;

class ExerciseRequestWorkflowTest extends FeatureTestCase
{
    use CreatesTrainingData;
    use CreatesUsers;

    private function payload(array $overrides = []): array
    {
        return array_merge([
            'name' => 'Cable Face Pull',
            'muscle_group' => 'shoulders',
            'equipment' => 'cable',
            'instructions' => 'Pull to the face.',
            'justification' => 'Missing from the library.',
        ], $overrides);
    }

    private function submitAs($coach, array $overrides = []): int
    {
        Sanctum::actingAs($coach);

        return $this->postJson('/api/v1/coach/exercise-requests', $this->payload($overrides))
            ->assertStatus(201)->json('data.id');
    }

    public function test_full_flow_request_approve_and_use_in_program(): void
    {
        $coach = $this->createCoach();
        $admin = $this->createSuperAdmin();

        Sanctum::actingAs($coach);
        $response = $this->postJson('/api/v1/coach/exercise-requests', $this->payload())
            ->assertStatus(201)
            ->assertJsonPath('data.status', 'pending')
            ->assertJsonPath('data.requested_by', $coach->id)
            ->assertJsonMissingPath('data.requester');
        $id = $response->json('data.id');
        $this->assertStringNotContainsString($coach->email, $response->getContent());

        $this->getJson('/api/v1/exercises?per_page=50&search=Face')->assertJsonCount(0, 'data');

        Sanctum::actingAs($admin);
        $this->getJson('/api/v1/admin/exercise-requests')
            ->assertOk()->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.requester.email', $coach->email);

        $exerciseId = null;
        $this->postJson("/api/v1/admin/exercise-requests/{$id}/approve", ['name' => 'Cable Face Pull (Rope)'])
            ->assertOk()
            ->assertJsonPath('data.status', 'approved')
            ->assertJsonPath('data.reviewed_by', $admin->id)
            ->tap(function ($r) use (&$exerciseId) {
                $exerciseId = $r->json('data.approved_exercise_id');
            });

        $this->assertDatabaseHas('exercises', ['id' => $exerciseId, 'name' => 'Cable Face Pull (Rope)', 'is_public' => true, 'created_by' => $admin->id]);

        Sanctum::actingAs($coach);
        $ids = collect($this->getJson('/api/v1/exercises?per_page=50')->json('data'))->pluck('id')->all();
        $this->assertContains($exerciseId, $ids);
        $this->getJson("/api/v1/coach/exercise-requests/{$id}")->assertOk()
            ->assertJsonPath('data.status', 'approved')
            ->assertJsonMissingPath('data.reviewed_by');

        $this->postJson('/api/v1/coach/programs', [
            'name' => 'Block',
            'days' => [[
                'day_number' => 1, 'name' => 'Pull',
                'exercises' => [['exercise_id' => $exerciseId, 'sort_order' => 0, 'target_sets' => 3, 'target_reps_min' => 8, 'target_reps_max' => 12]],
            ]],
        ])->assertStatus(201);

        foreach (['exercise_request.submitted' => $coach->id, 'exercise_request.approved' => $admin->id] as $action => $actor) {
            $this->assertSame(1, AuditLog::where('action', $action)->where('actor_user_id', $actor)->where('entity_id', $id)->count(), $action);
        }

        // History: an exercise created from an approved request cannot be hard-deleted.
        Sanctum::actingAs($admin);
        $this->deleteJson("/api/v1/admin/exercises/{$exerciseId}")
            ->assertStatus(422)
            ->assertJsonValidationErrors('exercise')
            ->assertJsonFragment(['This exercise was created from an approved coach request and cannot be deleted. Unpublish it instead.']);
        $this->assertDatabaseHas('exercises', ['id' => $exerciseId]);
    }

    public function test_reject_flow_requires_reason_and_stores_it(): void
    {
        $coach = $this->createCoach();
        $admin = $this->createSuperAdmin();
        $id = $this->submitAs($coach);

        Sanctum::actingAs($admin);
        $this->postJson("/api/v1/admin/exercise-requests/{$id}/reject", [])
            ->assertStatus(422)->assertJsonValidationErrors('reason');
        $this->postJson("/api/v1/admin/exercise-requests/{$id}/reject", ['reason' => str_repeat('a', 1001)])
            ->assertStatus(422);
        $this->postJson("/api/v1/admin/exercise-requests/{$id}/reject", ['reason' => 'Duplicate of an existing movement.'])
            ->assertOk()->assertJsonPath('data.status', 'rejected');

        $this->assertSame(0, Exercise::where('name', 'Cable Face Pull')->count());

        Sanctum::actingAs($coach);
        $this->getJson("/api/v1/coach/exercise-requests/{$id}")
            ->assertOk()->assertJsonPath('data.rejection_reason', 'Duplicate of an existing movement.');

        $log = AuditLog::where('action', 'exercise_request.rejected')->firstOrFail();
        $this->assertStringNotContainsString('Duplicate', json_encode($log->metadata));
        $this->assertSame(['request_id', 'requested_by', 'status'], array_keys($log->metadata));
    }

    public function test_trainee_is_forbidden_everywhere(): void
    {
        $coach = $this->createCoach();
        $id = $this->submitAs($coach);

        Sanctum::actingAs($this->createTrainee());
        $this->getJson('/api/v1/coach/exercise-requests')->assertStatus(403);
        $this->postJson('/api/v1/coach/exercise-requests', $this->payload(['name' => 'Other']))->assertStatus(403);
        $this->getJson("/api/v1/coach/exercise-requests/{$id}")->assertStatus(403);
        $this->getJson('/api/v1/admin/exercise-requests')->assertStatus(403);
        $this->postJson("/api/v1/admin/exercise-requests/{$id}/approve")->assertStatus(403);
        $this->postJson("/api/v1/admin/exercise-requests/{$id}/reject", ['reason' => 'x1'])->assertStatus(403);
    }

    public function test_other_coach_gets_404_and_list_is_scoped(): void
    {
        $owner = $this->createCoach();
        $other = $this->createCoach();
        $id = $this->submitAs($owner);

        Sanctum::actingAs($other);
        $this->getJson("/api/v1/coach/exercise-requests/{$id}")->assertStatus(404);
        $this->getJson('/api/v1/coach/exercise-requests')->assertOk()->assertJsonCount(0, 'data');

        Sanctum::actingAs($owner);
        $this->getJson('/api/v1/coach/exercise-requests?status=pending')->assertOk()->assertJsonCount(1, 'data');
        $this->getJson('/api/v1/coach/exercise-requests?status=approved')->assertOk()->assertJsonCount(0, 'data');
        $this->getJson('/api/v1/coach/exercise-requests?status=bogus')->assertStatus(422);
    }

    public function test_coach_and_admin_cannot_cross_roles(): void
    {
        $coach = $this->createCoach();
        $id = $this->submitAs($coach);

        $this->postJson("/api/v1/admin/exercise-requests/{$id}/approve")->assertStatus(403);
        $this->postJson("/api/v1/admin/exercise-requests/{$id}/reject", ['reason' => 'nope'])->assertStatus(403);
        $this->getJson('/api/v1/admin/exercise-requests')->assertStatus(403);
        $this->assertSame('pending', ExerciseRequest::findOrFail($id)->status->value);

        Sanctum::actingAs($this->createSuperAdmin());
        $this->postJson('/api/v1/coach/exercise-requests', $this->payload(['name' => 'Admin Made']))->assertStatus(403);
    }

    public function test_double_approval_is_rejected_and_creates_one_exercise(): void
    {
        $coach = $this->createCoach();
        $admin = $this->createSuperAdmin();
        $id = $this->submitAs($coach);

        Sanctum::actingAs($admin);
        $this->postJson("/api/v1/admin/exercise-requests/{$id}/approve")->assertOk();
        $this->postJson("/api/v1/admin/exercise-requests/{$id}/approve")->assertStatus(409);
        $this->postJson("/api/v1/admin/exercise-requests/{$id}/reject", ['reason' => 'Too late'])->assertStatus(409);

        $this->assertSame(1, Exercise::where('name', 'Cable Face Pull')->count());
        $this->assertSame(1, AuditLog::where('action', 'exercise_request.approved')->count());
        $this->assertSame(0, AuditLog::where('action', 'exercise_request.rejected')->count());
    }

    public function test_service_rejects_stale_instance_after_approval(): void
    {
        $coach = $this->createCoach();
        $admin = $this->createSuperAdmin();
        $service = app(ExerciseRequestService::class);

        $stale = $service->submit($coach, $this->payload());
        $service->approve($admin, $stale);

        $this->expectException(ConflictHttpException::class);
        $service->approve($admin, $stale);
    }

    public function test_validation_duplicates_and_prohibited_fields(): void
    {
        $coach = $this->createCoach();
        $this->makeExercise(['name' => 'Barbell Bench Press']);
        Sanctum::actingAs($coach);

        $this->postJson('/api/v1/coach/exercise-requests', $this->payload(['name' => 'barbell BENCH press']))
            ->assertStatus(422)->assertJsonValidationErrors('name');

        $this->postJson('/api/v1/coach/exercise-requests', $this->payload())->assertStatus(201);
        $this->postJson('/api/v1/coach/exercise-requests', $this->payload(['name' => 'CABLE face pull']))
            ->assertStatus(422)->assertJsonValidationErrors('name');

        // Another coach may still request the same name.
        Sanctum::actingAs($this->createCoach());
        $this->postJson('/api/v1/coach/exercise-requests', $this->payload())->assertStatus(201);

        Sanctum::actingAs($coach);
        foreach (['status', 'requested_by', 'reviewed_by', 'approved_exercise_id', 'is_public'] as $field) {
            $this->postJson('/api/v1/coach/exercise-requests', $this->payload(['name' => "Prohibited {$field}", $field => 'approved']))
                ->assertStatus(422)->assertJsonValidationErrors($field);
        }

        $this->postJson('/api/v1/coach/exercise-requests', $this->payload(['name' => 'Bad Group', 'muscle_group' => 'wings']))
            ->assertStatus(422)->assertJsonValidationErrors('muscle_group');
        $this->postJson('/api/v1/coach/exercise-requests', $this->payload(['name' => 'Long', 'justification' => str_repeat('a', 1001)]))
            ->assertStatus(422)->assertJsonValidationErrors('justification');

        Sanctum::actingAs($this->createSuperAdmin());
        $id = ExerciseRequest::where('requested_by', $coach->id)->value('id');
        $this->postJson("/api/v1/admin/exercise-requests/{$id}/approve", ['status' => 'rejected'])
            ->assertStatus(422)->assertJsonValidationErrors('status');
        $this->postJson("/api/v1/admin/exercise-requests/{$id}/approve", ['name' => 'Barbell Bench Press'])
            ->assertStatus(422)->assertJsonValidationErrors('name');
        $this->assertSame('pending', ExerciseRequest::findOrFail($id)->status->value);
    }

    public function test_submit_is_throttled_per_user(): void
    {
        $coach = $this->createCoach();
        Sanctum::actingAs($coach);

        for ($i = 0; $i < 20; $i++) {
            $this->postJson('/api/v1/coach/exercise-requests', $this->payload(['name' => "Move {$i}"]))->assertStatus(201);
        }
        $this->postJson('/api/v1/coach/exercise-requests', $this->payload(['name' => 'One too many']))->assertStatus(429);
    }

    public function test_admin_list_defaults_to_pending(): void
    {
        $coach = $this->createCoach();
        $admin = $this->createSuperAdmin();
        $first = $this->submitAs($coach, ['name' => 'First']);
        $this->submitAs($coach, ['name' => 'Second']);

        Sanctum::actingAs($admin);
        $this->postJson("/api/v1/admin/exercise-requests/{$first}/reject", ['reason' => 'No thanks'])->assertOk();

        $this->getJson('/api/v1/admin/exercise-requests')->assertJsonCount(1, 'data')->assertJsonPath('data.0.name', 'Second');
        $this->getJson('/api/v1/admin/exercise-requests?status=rejected')->assertJsonCount(1, 'data')->assertJsonPath('data.0.name', 'First');
        $this->getJson("/api/v1/admin/exercise-requests/{$first}")->assertOk();
    }

    public function test_web_pages_render_and_role_boundaries_hold(): void
    {
        $coach = $this->createCoach(['email_verified_at' => now()]);
        $other = $this->createCoach(['email_verified_at' => now()]);
        $admin = $this->createSuperAdmin(['email_verified_at' => now()]);
        $trainee = $this->createTrainee(['email_verified_at' => now()]);

        $this->actingAs($coach)->post(route('coach.exercise-requests.store'), $this->payload(['name' => 'Web Request']))
            ->assertRedirect(route('coach.exercises'));
        $request = ExerciseRequest::where('name', 'Web Request')->firstOrFail();
        $this->assertSame($coach->id, $request->requested_by);

        $this->actingAs($coach)->get(route('coach.exercises'))
            ->assertOk()->assertSee('Request missing exercise')->assertSee('Web Request')->assertSee('Pending');
        $this->actingAs($other)->get(route('coach.exercises'))->assertOk()->assertDontSee('Web Request');

        $this->actingAs($admin)->get(route('admin.exercise-requests'))
            ->assertOk()->assertSee('Web Request')->assertSee('Exercise Requests');
        $this->actingAs($admin)->post(route('admin.exercise-requests.reject', $request->id), [])
            ->assertSessionHasErrors('reason');

        // Role boundaries.
        $this->actingAs($coach)->get(route('admin.exercise-requests'))->assertForbidden();
        $this->actingAs($coach)->post(route('admin.exercise-requests.approve', $request->id))->assertForbidden();
        $this->actingAs($coach)->post(route('admin.exercise-requests.reject', $request->id), ['reason' => 'nope'])->assertForbidden();
        $this->actingAs($trainee)->get(route('admin.exercise-requests'))->assertForbidden();
        $this->actingAs($trainee)->post(route('coach.exercise-requests.store'), $this->payload(['name' => 'Nope']))->assertForbidden();
        $this->actingAs($admin)->post(route('coach.exercise-requests.store'), $this->payload(['name' => 'Nope']))->assertForbidden();
        $this->assertSame('pending', $request->fresh()->status->value);

        $this->actingAs($admin)->post(route('admin.exercise-requests.approve', $request->id), [
            'name' => 'Web Request', 'muscle_group' => 'shoulders', 'equipment' => '', 'instructions' => 'Edited',
        ])->assertRedirect(route('admin.exercise-requests'))->assertSessionHas('success');

        $this->assertDatabaseHas('exercises', ['name' => 'Web Request', 'is_public' => true, 'instructions' => 'Edited']);
        $this->actingAs($admin)->post(route('admin.exercise-requests.approve', $request->id))
            ->assertRedirect(route('admin.exercise-requests'))->assertSessionHas('error');
        $this->assertSame(1, Exercise::where('name', 'Web Request')->count());

        $this->actingAs($coach)->get(route('coach.exercises'))->assertSee('Approved');
    }

    public function test_database_allows_only_one_pending_request_per_coach_and_name(): void
    {
        $coach = $this->createCoach();
        $row = fn (string $name, string $status = 'pending') => [
            'requested_by' => $coach->id, 'name' => $name, 'muscle_group' => 'chest',
            'status' => $status, 'created_at' => now(), 'updated_at' => now(),
        ];

        DB::table('exercise_requests')->insert($row('Cable Fly'));
        DB::table('exercise_requests')->insert($row('Cable Fly', 'rejected'));

        $this->expectException(UniqueConstraintViolationException::class);
        DB::table('exercise_requests')->insert($row('CABLE FLY'));
    }
}
