<?php

namespace Tests\Feature;

use App\Enums\Enums\SubscriptionAccountType;
use App\Models\AuditLog;
use App\Models\ServiceEntitlement;
use App\Models\WorkoutProgram;
use App\Services\Payments\DiscountService;
use App\Services\Subscriptions\SubscriptionService;
use App\Services\Training\AnalyticsService;
use App\Services\Training\ScheduleService;
use App\Services\Training\WorkoutProgramService;
use App\Support\RequestMemo;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\CreatesSubscriptions;
use Tests\Concerns\CreatesTrainingData;
use Tests\Concerns\CreatesUsers;

/** P2-B correctness, performance and API consistency fixes. */
class P2BCorrectnessTest extends FeatureTestCase
{
    use CreatesSubscriptions;
    use CreatesTrainingData;
    use CreatesUsers;

    private function ownProgramPayload(int $exerciseId, string $name): array
    {
        return [
            'name' => $name,
            'days' => [[
                'day_number' => 1,
                'name' => 'Day',
                'exercises' => [['exercise_id' => $exerciseId, 'sort_order' => 1, 'target_sets' => 3, 'target_reps_min' => 8, 'target_reps_max' => 12]],
            ]],
        ];
    }

    /** Queries (SQL) executed while running the callback. */
    private function queriesDuring(callable $callback): array
    {
        $sql = [];
        DB::listen(function ($query) use (&$sql): void {
            $sql[] = strtolower($query->sql);
        });
        $callback();

        return $sql;
    }

    private function firstIndex(array $queries, string $needle): int|false
    {
        foreach ($queries as $i => $sql) {
            if (str_contains($sql, $needle)) {
                return $i;
            }
        }

        return false;
    }

    // ---- Q-H2: active-program cap on reactivation ---------------------------------------------

    public function test_reactivating_an_own_program_enforces_the_active_cap(): void
    {
        $trainee = $this->createTrainee();
        $exercise = $this->makeExercise();
        Sanctum::actingAs($trainee);

        $ids = [];
        for ($i = 1; $i <= WorkoutProgramService::MAX_ACTIVE_OWN_PROGRAMS; $i++) {
            $ids[] = $this->postJson('/api/v1/trainee/programs', $this->ownProgramPayload($exercise->id, "Plan {$i}"))->assertCreated()->json('data.id');
        }

        $this->patchJson("/api/v1/trainee/programs/{$ids[0]}", ['is_active' => false])->assertOk();
        $this->postJson('/api/v1/trainee/programs', $this->ownProgramPayload($exercise->id, 'Plan 11'))->assertCreated();

        $this->patchJson("/api/v1/trainee/programs/{$ids[0]}", ['is_active' => true])
            ->assertStatus(422)->assertJsonValidationErrors('is_active');

        $this->assertFalse(WorkoutProgram::query()->findOrFail($ids[0])->is_active);
    }

    // ---- Q-H3: lock order (trainee row first) -------------------------------------------------

    public function test_schedule_generate_locks_the_trainee_before_the_assignment(): void
    {
        $trainee = $this->createTrainee();
        $coach = $this->createCoach();
        $this->linkCoach($coach, $trainee);
        $assignment = $this->makeAssignment($coach, $trainee, $this->makeProgram($coach));
        $from = CarbonImmutable::now()->addDay()->toDateString();

        $queries = $this->queriesDuring(fn () => app(ScheduleService::class)->generate($coach, $assignment, $from, $from));

        $user = $this->firstIndex($queries, 'from "users"');
        $assignmentLock = $this->firstIndex($queries, 'from "workout_assignments"');

        $this->assertNotFalse($user);
        $this->assertNotFalse($assignmentLock);
        $this->assertLessThan($assignmentLock, $user);
    }

    public function test_own_program_update_locks_the_trainee_before_the_program(): void
    {
        $trainee = $this->createTrainee();
        $exercise = $this->makeExercise();
        Sanctum::actingAs($trainee);
        $id = $this->postJson('/api/v1/trainee/programs', $this->ownProgramPayload($exercise->id, 'Lock order'))->assertCreated()->json('data.id');
        $program = WorkoutProgram::query()->findOrFail($id);

        $queries = $this->queriesDuring(fn () => app(WorkoutProgramService::class)->updateOwn($trainee, $program, ['name' => 'Renamed']));

        $this->assertLessThan($this->firstIndex($queries, 'from "workout_programs"'), $this->firstIndex($queries, 'from "users"'));
    }

    // ---- Q-L3: discount creation -------------------------------------------------------------

    public function test_discount_for_an_unknown_or_non_trainee_user_is_a_validation_error_not_a_404(): void
    {
        $admin = $this->createSuperAdmin();
        $coach = $this->createCoach();

        foreach ([999999, $coach->id] as $traineeId) {
            try {
                app(DiscountService::class)->create($admin, ['trainee_id' => $traineeId, 'type' => 'fixed', 'amount_minor' => 1000]);
                $this->fail('Expected a validation exception.');
            } catch (ValidationException $e) {
                $this->assertArrayHasKey('trainee_id', $e->errors());
            }
        }
    }

    // ---- Q-M5 / Q-M7: profile ---------------------------------------------------------------

    public function test_profile_update_creates_the_profile_once_and_bounds_the_birth_date(): void
    {
        $trainee = $this->createTrainee();
        Sanctum::actingAs($trainee);

        $this->patchJson('/api/v1/profile', ['date_of_birth' => now()->subYears(10)->toDateString()])->assertJsonValidationErrors('date_of_birth');
        $this->patchJson('/api/v1/profile', ['date_of_birth' => '1899-12-31'])->assertJsonValidationErrors('date_of_birth');
        $this->patchJson('/api/v1/profile', ['date_of_birth' => '15/06/1990'])->assertJsonValidationErrors('date_of_birth');

        $this->patchJson('/api/v1/profile', ['date_of_birth' => '1990-06-15', 'height_cm' => 180])->assertOk();
        $this->patchJson('/api/v1/profile', ['height_cm' => 181])->assertOk()->assertJsonPath('data.trainee_profile.height_cm', fn ($v) => (float) $v === 181.0);

        $this->assertSame(1, DB::table('trainee_profiles')->where('user_id', $trainee->id)->count());
    }

    // ---- Q-H1: request-scoped memoisation ------------------------------------------------------

    public function test_subscription_access_is_memoised_per_request_and_flushed_on_write(): void
    {
        $user = $this->createTrainee();
        $service = app(SubscriptionService::class);
        $request = Request::create('/probe');
        app()->instance('request', $request);
        RequestMemo::activate($request);

        $queries = $this->queriesDuring(function () use ($service, $user): void {
            $service->hasAccess($user, SubscriptionAccountType::TRAINEE);
            $service->hasAccess($user, SubscriptionAccountType::TRAINEE);
            $service->hasAccess($user, SubscriptionAccountType::TRAINEE);
        });
        $this->assertCount(1, array_filter($queries, fn ($sql) => str_contains($sql, 'from "subscriptions"')));

        // A write invalidates the memo.
        $service->syncUser($user->id);
        $after = $this->queriesDuring(fn () => $service->hasAccess($user, SubscriptionAccountType::TRAINEE));
        $this->assertCount(1, array_filter($after, fn ($sql) => str_contains($sql, 'from "subscriptions"')));

        RequestMemo::deactivate($request);
        $inactive = $this->queriesDuring(function () use ($service, $user): void {
            $service->hasAccess($user, SubscriptionAccountType::TRAINEE);
            $service->hasAccess($user, SubscriptionAccountType::TRAINEE);
        });
        $this->assertCount(2, array_filter($inactive, fn ($sql) => str_contains($sql, 'from "subscriptions"')));
    }

    // ---- Q-M6: ids are no existence oracle ------------------------------------------------------

    public function test_session_with_missing_or_foreign_assignment_gets_the_same_error(): void
    {
        $trainee = $this->createTrainee();
        $other = $this->createTrainee();
        $coach = $this->createCoach();
        $this->linkCoach($coach, $other);
        $foreign = $this->makeAssignment($coach, $other, $this->makeProgram($coach));
        $exercise = $this->makeExercise();
        Sanctum::actingAs($trainee);

        $payload = fn (int $assignmentId) => [
            'assignment_id' => $assignmentId,
            'started_at' => now()->subHours(2)->toIso8601String(),
            'completed_at' => now()->subHour()->toIso8601String(),
            'sets' => [['exercise_id' => $exercise->id, 'set_number' => 1, 'weight_kg' => 40, 'reps' => 10, 'is_completed' => true]],
        ];

        $missing = $this->postJson('/api/v1/trainee/sessions', $payload(999999))->assertStatus(422);
        $foreignResponse = $this->postJson('/api/v1/trainee/sessions', $payload($foreign->id))->assertStatus(422);

        $this->assertSame($missing->json('errors'), $foreignResponse->json('errors'));
    }

    // ---- Q-M10: audit log API --------------------------------------------------------------------

    public function test_audit_logs_are_paginated_filterable_and_free_of_emails(): void
    {
        $admin = $this->createSuperAdmin();
        $actor = $this->createCoach();
        AuditLog::create(['actor_user_id' => $actor->id, 'action' => 'custom.one', 'entity_type' => 'user', 'entity_id' => 1, 'metadata' => ['email' => 'leak@example.com', 'nested' => ['target_email' => 'x@y.z', 'role' => 'coach']], 'created_at' => now()]);
        AuditLog::create(['actor_user_id' => $admin->id, 'action' => 'custom.two', 'entity_type' => 'payment', 'entity_id' => 2, 'metadata' => [], 'created_at' => now()]);

        Sanctum::actingAs($admin);
        $response = $this->getJson('/api/v1/admin/audit-logs?action=custom.one')->assertOk();
        $response->assertJsonCount(1, 'data')->assertJsonStructure(['data', 'links', 'meta']);
        $this->assertStringNotContainsString('@', json_encode($response->json('data.0.metadata')));
        $this->assertSame('coach', $response->json('data.0.metadata.nested.role'));
        $this->assertArrayNotHasKey('email', $response->json('data.0.actor') ?? []);

        $this->getJson('/api/v1/admin/audit-logs?entity_type=payment')->assertJsonCount(1, 'data');
        $this->getJson("/api/v1/admin/audit-logs?actor_id={$actor->id}")->assertJsonCount(1, 'data');
        $this->getJson('/api/v1/admin/audit-logs?per_page=1000')->assertStatus(422);
    }

    // ---- Q-L7: ISO-8601 dates ----------------------------------------------------------------------

    public function test_resource_timestamps_are_iso_8601_utc(): void
    {
        Sanctum::actingAs($this->createTrainee());

        $created = $this->getJson('/api/v1/profile')->assertOk()->json('data.created_at');

        $this->assertMatchesRegularExpression('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}\+00:00$/', $created);
    }

    // ---- Q-L11: extend a relationship service -----------------------------------------------------

    public function test_admin_can_extend_a_relationship_service_and_it_is_audited(): void
    {
        $admin = $this->createSuperAdmin();
        $coach = $this->createCoach();
        $trainee = $this->createTrainee();
        $relationship = $this->linkCoach($coach, $trainee, 'active', 'primary', []);
        $this->grantServices($relationship, ['workout'], now()->addDays(10));
        $entitlement = ServiceEntitlement::query()->firstOrFail();

        $url = "/api/v1/admin/relationship-services/{$entitlement->id}/extend";

        Sanctum::actingAs($coach);
        $this->postJson($url, ['ends_at' => now()->addDays(40)->toIso8601String(), 'reason' => 'goodwill'])->assertForbidden();

        Sanctum::actingAs($admin);
        $this->postJson($url, ['ends_at' => now()->addDays(40)->toIso8601String()])->assertJsonValidationErrors('reason');
        $this->postJson($url, ['ends_at' => now()->addDays(40)->toIso8601String(), 'reason' => 'goodwill'])->assertOk();

        $this->assertTrue($entitlement->fresh()->ends_at->greaterThan(now()->addDays(30)));
        $this->assertDatabaseHas('audit_logs', ['actor_user_id' => $admin->id, 'action' => 'relationship_service.extended']);
    }

    // ---- Q-M16: analytics days in the trainee timezone --------------------------------------------

    public function test_analytics_buckets_days_in_the_trainee_timezone(): void
    {
        $trainee = $this->createTrainee();
        $trainee->traineeProfile->update(['timezone' => 'Africa/Cairo']);
        $coach = $this->createCoach();
        $this->linkCoach($coach, $trainee);
        $assignment = $this->makeAssignment($coach, $trainee, $this->makeProgram($coach), ['starts_on' => '2026-01-01', 'ends_on' => '2026-12-31']);

        // Sunday 2026-10-04 23:30 UTC is already Monday 2026-10-05 01:30 in Cairo (UTC+3 in October? EEST) -> next ISO week.
        $this->makeSession($trainee, $assignment, ['started_at' => '2026-10-04 23:30:00', 'completed_at' => '2026-10-05 00:10:00']);

        $overview = app(AnalyticsService::class)->forTrainee($trainee->fresh(), CarbonImmutable::parse('2026-10-01'), CarbonImmutable::parse('2026-10-10'));

        $this->assertSame(['2026-10-05'], array_column($overview['workouts']['weekly'], 'week_start'));
    }
}
