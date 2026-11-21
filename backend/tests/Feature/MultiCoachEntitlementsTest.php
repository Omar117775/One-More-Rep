<?php

namespace Tests\Feature;

use App\Enums\Enums\CoachService;
use App\Models\AuditLog;
use App\Models\CoachTraineeRelationship;
use App\Models\PersonalRecord;
use App\Models\Role;
use App\Models\ServiceEntitlement;
use App\Models\User;
use App\Models\UserAchievement;
use App\Models\WorkoutAssignment;
use App\Models\WorkoutDayExercise;
use App\Models\WorkoutProgram;
use App\Models\WorkoutProgramDay;
use App\Models\WorkoutSet;
use App\Services\Achievements\AchievementService;
use App\Services\Coaching\CoachServiceAccess;
use App\Services\Relationships\RelationshipService;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\CreatesTrainingData;
use Tests\Concerns\CreatesUsers;

/** Multi-coach isolation and per-service entitlements (docs/architecture/MULTI_COACH_ENTITLEMENTS.md). */
class MultiCoachEntitlementsTest extends FeatureTestCase
{
    use CreatesTrainingData;
    use CreatesUsers;

    private User $a;

    private User $b;

    private User $t;

    private CoachTraineeRelationship $relA;

    private CoachTraineeRelationship $relB;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo(CarbonImmutable::parse('2026-11-04 12:00:00', 'UTC'));
        $this->a = $this->createCoach();
        $this->b = $this->createCoach();
        $this->t = $this->createTrainee();
        $this->relA = $this->linkCoach($this->a, $this->t);
        $this->relB = $this->linkCoach($this->b, $this->t);
    }

    private function addRole(User $user, string $role): User
    {
        $user->roles()->attach(Role::firstOrCreate(['name' => $role])->id);

        return $user->fresh(['roles']);
    }

    /** @return array{program: WorkoutProgram, assignment: WorkoutAssignment} */
    private function coachData(User $coach): array
    {
        $program = $this->makeProgram($coach);
        $assignment = $this->makeAssignment($coach, $this->t, $program);

        return compact('program', 'assignment');
    }

    private function pr($session): PersonalRecord
    {
        $set = WorkoutSet::query()->where('workout_session_id', $session->id)->firstOrFail();

        return PersonalRecord::create([
            'trainee_id' => $this->t->id, 'exercise_id' => $set->exercise_id, 'record_type' => 'max_weight',
            'value' => 60, 'reps' => 10, 'workout_session_id' => $session->id, 'workout_set_id' => $set->id,
            'achieved_at' => now(),
        ]);
    }

    public function test_coach_a_never_sees_coach_b_data_across_every_workout_surface(): void
    {
        $da = $this->coachData($this->a);
        $db = $this->coachData($this->b);
        $sa = $this->makeSession($this->t, $da['assignment']);
        $sb = $this->makeSession($this->t, $db['assignment']);
        $pa = $this->pr($sa);
        $pb = $this->pr($sb);
        $ca = $this->makeCoachCardio($this->t, $da['program']);
        $cb = $this->makeCoachCardio($this->t, $db['program']);
        $unlinked = $this->makeCardio($this->t);

        Sanctum::actingAs($this->a);
        $base = "/api/v1/coach/trainees/{$this->t->id}";

        $this->assertSame([$sa->id], collect($this->getJson("$base/workouts")->assertOk()->json('data'))->pluck('id')->all());
        $this->getJson("$base/workouts/{$sb->id}")->assertNotFound();
        $this->assertSame([$pa->id], collect($this->getJson("$base/personal-records")->assertOk()->json('data'))->pluck('id')->all());
        $this->assertSame([$ca->id], collect($this->getJson("$base/cardio")->assertOk()->json('data'))->pluck('id')->all());
        $this->getJson("$base/cardio/{$cb->id}")->assertNotFound();
        $this->getJson("$base/cardio/{$unlinked->id}")->assertNotFound();
        $this->getJson("$base/analytics")->assertOk()
            ->assertJsonPath('data.workouts.sessions', 1)
            ->assertJsonPath('data.cardio.sessions', 1);
        $this->assertNotContains($pb->id, collect($this->getJson("$base/personal-records")->json('data'))->pluck('id')->all());
    }

    public function test_coach_cannot_assign_to_or_schedule_another_coachs_program(): void
    {
        $db = $this->coachData($this->b);
        Sanctum::actingAs($this->a);

        $this->postJson("/api/v1/coach/programs/{$db['program']->id}/assignments", [
            'trainee_id' => $this->t->id, 'starts_on' => now()->toDateString(),
        ])->assertNotFound();

        $this->postJson("/api/v1/coach/trainees/{$this->t->id}/schedule/generate", [
            'assignment_id' => $db['assignment']->id, 'from' => now()->toDateString(), 'to' => now()->addDays(6)->toDateString(),
        ])->assertStatus(404);
        $this->getJson("/api/v1/coach/trainees/{$this->t->id}/schedule?from=".now()->toDateString().'&to='.now()->addDays(6)->toDateString())
            ->assertOk()->assertJsonCount(0, 'data');
    }

    public function test_personal_program_data_is_never_visible_to_a_coach(): void
    {
        $exercise = $this->makeExercise();
        $own = WorkoutProgram::create([
            'owner_type' => 'trainee', 'trainee_owner_id' => $this->t->id, 'name' => 'Mine', 'is_active' => true,
        ]);
        $day = WorkoutProgramDay::create(['workout_program_id' => $own->id, 'day_number' => 1, 'name' => 'D']);
        WorkoutDayExercise::create([
            'workout_program_day_id' => $day->id, 'exercise_id' => $exercise->id, 'sort_order' => 0,
            'target_sets' => 3, 'target_reps_min' => 5, 'target_reps_max' => 8,
        ]);
        $assignment = WorkoutAssignment::create([
            'workout_program_id' => $own->id, 'trainee_id' => $this->t->id, 'assigned_by' => $this->t->id,
            'starts_on' => now()->subWeek()->toDateString(), 'status' => 'active',
        ]);
        $own->load('days.exercises.exercise');
        $assignment->setRelation('program', $own);
        $session = $this->makeSession($this->t, $assignment);

        Sanctum::actingAs($this->a);
        $base = "/api/v1/coach/trainees/{$this->t->id}";
        $this->getJson("$base/workouts")->assertOk()->assertJsonCount(0, 'data');
        $this->getJson("$base/workouts/{$session->id}")->assertNotFound();
        $this->assertSame(0, $this->getJson("$base/analytics")->json('data.workouts.sessions'));
        $this->getJson('/api/v1/coach/assignments')->assertOk()->assertJsonCount(0, 'data');
    }

    public function test_unrelated_and_related_without_service_return_identical_responses(): void
    {
        $stranger = $this->createTrainee();
        $noService = $this->createTrainee();
        $this->linkCoach($this->a, $noService, 'active', 'primary', []);

        Sanctum::actingAs($this->a);
        foreach (['workouts', 'cardio', 'analytics', 'achievements', 'personal-records', 'schedule', 'progress'] as $path) {
            $unrelated = $this->getJson("/api/v1/coach/trainees/{$stranger->id}/$path");
            $related = $this->getJson("/api/v1/coach/trainees/{$noService->id}/$path");
            $this->assertSame($unrelated->status(), $related->status(), $path);
            $this->assertSame($unrelated->getContent(), $related->getContent(), $path);
            $this->assertSame(403, $related->status(), $path);
        }
    }

    public function test_service_isolation_workout_only_nutrition_only_and_both(): void
    {
        $workoutOnly = $this->createTrainee();
        $nutritionOnly = $this->createTrainee();
        $this->linkCoach($this->a, $workoutOnly, 'active', 'primary', ['workout']);
        $this->linkCoach($this->a, $nutritionOnly, 'active', 'primary', ['nutrition']);

        $access = app(CoachServiceAccess::class);
        $this->assertTrue($access->allows($this->a, $workoutOnly, CoachService::WORKOUT));
        $this->assertFalse($access->allows($this->a, $workoutOnly, CoachService::NUTRITION));
        $this->assertTrue($access->allows($this->a, $nutritionOnly, CoachService::NUTRITION));
        $this->assertFalse($access->allows($this->a, $nutritionOnly, CoachService::WORKOUT));
        $this->assertTrue($access->allows($this->a, $this->t, CoachService::WORKOUT));
        $this->assertTrue($access->allows($this->a, $this->t, CoachService::NUTRITION));

        $this->assertTrue($this->a->can('coach-workout-access', $this->t));
        $this->assertTrue($this->a->can('coach-nutrition-access', $this->t));
        $this->assertFalse($this->a->can('coach-nutrition-access', $workoutOnly));
        $this->assertFalse($this->a->can('coach-workout-access', $nutritionOnly));

        // Nutrition-only coach: workout routes 403, measurements (either service, D-3) allowed.
        Sanctum::actingAs($this->a);
        $this->getJson("/api/v1/coach/trainees/{$nutritionOnly->id}/workouts")->assertForbidden();
        $this->getJson("/api/v1/coach/trainees/{$nutritionOnly->id}/progress")->assertOk();
        $this->getJson("/api/v1/coach/trainees/{$workoutOnly->id}/progress")->assertOk();
    }

    public function test_an_entitlement_on_one_relationship_never_grants_another(): void
    {
        $other = $this->createTrainee();
        $this->linkCoach($this->a, $other, 'active', 'primary', []);
        $this->linkCoach($this->b, $other, 'active', 'primary', ['workout']);

        $this->assertFalse($this->a->isCoachingFor($other, CoachService::WORKOUT));
        $this->assertTrue($this->b->isCoachingFor($other, CoachService::WORKOUT));
    }

    public function test_revoked_expired_future_and_ended_relationship_entitlements_grant_nothing(): void
    {
        $service = CoachService::WORKOUT;
        $admin = $this->createSuperAdmin();
        $relationships = app(RelationshipService::class);

        $entitlement = ServiceEntitlement::query()->where('relationship_id', $this->relA->id)->where('service', 'workout')->firstOrFail();
        $this->assertTrue($this->a->isCoachingFor($this->t, $service));

        // Expiry: access stops the instant ends_at passes.
        $entitlement->forceFill(['ends_at' => now()->addHour()])->save();
        $this->assertTrue($this->a->isCoachingFor($this->t, $service));
        $this->travel(2)->hours();
        $this->assertFalse($this->a->isCoachingFor($this->t, $service));
        $this->travelBack();
        $this->travelTo(CarbonImmutable::parse('2026-11-04 12:00:00', 'UTC'));

        // Future-dated.
        $entitlement->forceFill(['starts_at' => now()->addDay(), 'ends_at' => null])->save();
        $this->assertFalse($this->a->isCoachingFor($this->t, $service));
        $entitlement->forceFill(['starts_at' => now()->subDay()])->save();
        $this->assertTrue($this->a->isCoachingFor($this->t, $service));

        // Revoked.
        $relationships->revokeService($admin, $entitlement, 'Support request');
        $this->assertFalse($this->a->isCoachingFor($this->t, $service));

        // Ended relationship disables entitlements but leaves rows inert and unchanged.
        $this->assertTrue($this->b->isCoachingFor($this->t, $service));
        $relationships->end($admin, $this->relB);
        $this->assertFalse($this->b->isCoachingFor($this->t, $service));
        $this->assertSame(2, ServiceEntitlement::query()->where('relationship_id', $this->relB->id)->whereNull('revoked_at')->count());
    }

    public function test_expired_coach_subscription_allows_reads_but_not_writes_and_trainee_keeps_programs(): void
    {
        $d = $this->coachData($this->a);
        $this->expireSubscriptions($this->a);
        Sanctum::actingAs($this->a);

        $this->getJson("/api/v1/coach/trainees/{$this->t->id}/workouts")->assertOk();
        $this->postJson("/api/v1/coach/trainees/{$this->t->id}/schedule/generate", [
            'assignment_id' => $d['assignment']->id, 'from' => now()->toDateString(), 'to' => now()->addDays(6)->toDateString(),
        ])->assertForbidden()->assertJsonPath('code', 'subscription_expired');

        // D-4: the trainee still sees the assigned program.
        Sanctum::actingAs($this->t);
        $this->getJson("/api/v1/trainee/assignments/{$d['assignment']->id}")->assertOk();
    }

    public function test_coach_cannot_assign_a_program_without_the_workout_service(): void
    {
        $nutritionOnly = $this->createTrainee();
        $this->linkCoach($this->a, $nutritionOnly, 'active', 'primary', ['nutrition']);
        $program = $this->makeProgram($this->a);

        Sanctum::actingAs($this->a);
        $this->postJson("/api/v1/coach/programs/{$program->id}/assignments", [
            'trainee_id' => $nutritionOnly->id, 'starts_on' => now()->toDateString(),
        ])->assertStatus(422);
        $this->postJson("/api/v1/coach/programs/{$program->id}/assignments", [
            'trainee_id' => $this->t->id, 'starts_on' => now()->toDateString(),
        ])->assertCreated();
    }

    public function test_roster_lists_any_active_relationship_with_held_services(): void
    {
        $bare = $this->createTrainee();
        $this->linkCoach($this->a, $bare, 'active', 'primary', []);
        $part = $this->createTrainee();
        $this->linkCoach($this->a, $part, 'active', 'primary', ['nutrition']);

        Sanctum::actingAs($this->a);
        $rows = collect($this->getJson('/api/v1/coach/trainees')->assertOk()->json('data'))->keyBy('id');

        $this->assertSame(['nutrition', 'workout'], $rows[$this->t->id]['services']);
        $this->assertSame([], $rows[$bare->id]['services']);
        $this->assertSame(['nutrition'], $rows[$part->id]['services']);
    }

    public function test_achievements_show_only_badges_from_the_coachs_own_programs(): void
    {
        $da = $this->coachData($this->a);
        $db = $this->coachData($this->b);
        $this->makeSession($this->t, $da['assignment']);
        $this->makeSession($this->t, $db['assignment'], ['started_at' => now()->subDays(2), 'completed_at' => now()->subDays(2)]);
        app(AchievementService::class)->evaluate($this->t->id);

        // first_workout is sourced from the earliest session (coach B's); A must not see it.
        Sanctum::actingAs($this->a);
        $this->getJson("/api/v1/coach/trainees/{$this->t->id}/achievements")->assertOk()->assertJsonCount(0, 'data.earned');
        Sanctum::actingAs($this->b);
        $this->getJson("/api/v1/coach/trainees/{$this->t->id}/achievements")->assertOk()->assertJsonPath('data.earned.0.key', 'first_workout');
    }

    // ---------------------------------------------------------------- service layer

    public function test_grant_requires_reason_rejects_overlap_and_is_audited(): void
    {
        $admin = $this->createSuperAdmin();
        $coach = $this->createCoach();
        $trainee = $this->createTrainee();
        $rel = $this->linkCoach($coach, $trainee, 'active', 'primary', []);
        $svc = app(RelationshipService::class);
        $workout = CoachService::WORKOUT;

        try {
            $svc->grantService($admin, $rel, $workout, null, null, '  ');
            $this->fail('A reason is required.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('reason', $e->errors());
        }

        $first = $svc->grantService($admin, $rel, $workout, now(), now()->addDays(30), 'Paid offline');
        $this->assertDatabaseHas('audit_logs', ['actor_user_id' => $admin->id, 'action' => 'relationship_service.granted', 'entity_id' => $first->id]);

        foreach ([[now()->addDays(10), now()->addDays(40)], [now()->subDay(), now()->addDay()], [now()->addDays(5), null]] as [$from, $to]) {
            try {
                $svc->grantService($admin, $rel, $workout, $from, $to, 'Overlap');
                $this->fail('Overlap must be rejected.');
            } catch (ValidationException $e) {
                $this->assertArrayHasKey('service', $e->errors());
            }
        }

        // Adjacent period after the first is fine; the other service is independent.
        $svc->grantService($admin, $rel, $workout, now()->addDays(30), now()->addDays(60), 'Renewal');
        $svc->grantService($admin, $rel, CoachService::NUTRITION, null, null, 'Nutrition');
        $this->assertSame(3, ServiceEntitlement::query()->where('relationship_id', $rel->id)->count());
    }

    public function test_extend_and_revoke_are_audited_and_validated(): void
    {
        $admin = $this->createSuperAdmin();
        $svc = app(RelationshipService::class);
        $coach = $this->createCoach();
        $trainee = $this->createTrainee();
        $rel2 = $this->linkCoach($coach, $trainee, 'active', 'primary', []);
        $row = $svc->grantService($admin, $rel2, CoachService::WORKOUT, now(), now()->addDays(10), 'Trial');

        $extended = $svc->extendService($admin, $row, now()->addDays(20), 'Goodwill');
        $this->assertSame(now()->addDays(20)->toDateString(), $extended->ends_at->toDateString());
        $this->assertDatabaseHas('audit_logs', ['action' => 'relationship_service.extended', 'entity_id' => $row->id]);

        try {
            $svc->extendService($admin, $extended, now()->addDays(5), 'Shorten');
            $this->fail('Shortening must be rejected.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('ends_at', $e->errors());
        }

        $revoked = $svc->revokeService($admin, $extended, 'Policy breach');
        $this->assertNotNull($revoked->revoked_at);
        $this->assertSame('Policy breach', $revoked->revoke_reason);
        $this->assertDatabaseHas('audit_logs', ['action' => 'relationship_service.revoked', 'entity_id' => $row->id]);
    }

    public function test_revoke_requires_a_reason_and_only_super_admins_manage_services(): void
    {
        $svc = app(RelationshipService::class);
        $row = ServiceEntitlement::query()->where('relationship_id', $this->relA->id)->firstOrFail();

        try {
            $svc->revokeService($this->createSuperAdmin(), $row, '');
            $this->fail('Reason required.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('reason', $e->errors());
        }

        $this->expectException(AuthorizationException::class);
        $svc->revokeService($this->a, $row, 'I want it gone');
    }

    // ---------------------------------------------------------------- admin API

    public function test_admin_api_grants_and_revokes_and_non_admins_cannot(): void
    {
        $coach = $this->createCoach();
        $trainee = $this->createTrainee();
        $rel = $this->linkCoach($coach, $trainee, 'active', 'primary', []);

        Sanctum::actingAs($this->a);
        $this->postJson("/api/v1/admin/relationships/{$rel->id}/services", ['service' => 'workout', 'reason' => 'x'])->assertForbidden();

        Sanctum::actingAs($this->createSuperAdmin());
        $this->postJson("/api/v1/admin/relationships/{$rel->id}/services", ['service' => 'workout'])->assertStatus(422)->assertJsonValidationErrors('reason');
        $this->postJson("/api/v1/admin/relationships/{$rel->id}/services", ['service' => 'bogus', 'reason' => 'abc'])->assertStatus(422);
        $this->postJson("/api/v1/admin/relationships/{$rel->id}/services", ['service' => 'workout', 'reason' => 'abc', 'source' => 'payment_approval'])->assertStatus(422);

        $id = $this->postJson("/api/v1/admin/relationships/{$rel->id}/services", ['service' => 'workout', 'reason' => 'Paid cash'])
            ->assertCreated()->assertJsonPath('data.service', 'workout')->assertJsonPath('data.source', 'admin_grant')->json('data.id');
        $this->postJson("/api/v1/admin/relationships/{$rel->id}/services", ['service' => 'workout', 'reason' => 'again'])->assertStatus(422);

        $this->getJson('/api/v1/admin/relationships')->assertOk()->assertJsonPath('data.0.services.0.grant_reason', 'Paid cash');

        $this->postJson("/api/v1/admin/relationship-services/{$id}/revoke", [])->assertStatus(422);
        $this->postJson("/api/v1/admin/relationship-services/{$id}/revoke", ['reason' => 'Chargeback'])
            ->assertOk()->assertJsonPath('data.is_active', false);
        $this->postJson("/api/v1/admin/relationship-services/{$id}/revoke", ['reason' => 'Chargeback'])->assertStatus(422);
        $this->assertSame(2, AuditLog::query()->whereIn('action', ['relationship_service.granted', 'relationship_service.revoked'])
            ->where('entity_id', $id)->count());
    }

    public function test_admin_assign_can_grant_services_with_a_reason(): void
    {
        Sanctum::actingAs($this->createSuperAdmin());
        $coach = $this->createCoach();
        $trainee = $this->createTrainee();

        $this->postJson('/api/v1/admin/relationships', ['coach_id' => $coach->id, 'trainee_id' => $trainee->id, 'services' => ['workout']])
            ->assertStatus(422)->assertJsonValidationErrors('reason');
        $this->postJson('/api/v1/admin/relationships', ['coach_id' => $coach->id, 'trainee_id' => $trainee->id, 'services' => ['workout', 'nutrition'], 'reason' => 'Package A'])
            ->assertCreated()->assertJsonCount(2, 'data.services');
        $this->assertTrue($coach->isCoachingFor($trainee, CoachService::NUTRITION));
    }

    // ---------------------------------------------------------------- trainee API

    public function test_trainee_relationships_show_live_services_and_workspace_is_per_coach(): void
    {
        $da = $this->coachData($this->a);
        $db = $this->coachData($this->b);
        ServiceEntitlement::query()->where('relationship_id', $this->relB->id)->where('service', 'nutrition')->update(['revoked_at' => now(), 'revoked_by' => $this->b->id, 'revoke_reason' => 'x']);

        Sanctum::actingAs($this->t);
        $rows = collect($this->getJson('/api/v1/trainee/relationships')->assertOk()->json('data'))->keyBy('coach_id');
        $this->assertCount(2, $rows[$this->a->id]['services']);
        $this->assertCount(1, $rows[$this->b->id]['services']);
        $this->assertArrayNotHasKey('grant_reason', $rows[$this->a->id]['services'][0]);

        $response = $this->getJson("/api/v1/trainee/coaches/{$this->a->id}/workspace")->assertOk()
            ->assertJsonPath('data.coach.id', $this->a->id)
            ->assertJsonPath('data.nutrition.status', 'available');
        $this->assertSame([$da['assignment']->id], collect($response->json('data.programs'))->pluck('id')->all());
        $this->assertCount(2, $response->json('data.services'));
        $this->assertSame([$db['assignment']->id], collect($this->getJson("/api/v1/trainee/coaches/{$this->b->id}/workspace")->json('data.programs'))->pluck('id')->all());
    }

    public function test_workspace_requires_an_active_relationship_with_that_coach(): void
    {
        $stranger = $this->createCoach();
        Sanctum::actingAs($this->t);
        $this->getJson("/api/v1/trainee/coaches/{$stranger->id}/workspace")->assertNotFound();

        app(RelationshipService::class)->end($this->createSuperAdmin(), $this->relA);
        $this->getJson("/api/v1/trainee/coaches/{$this->a->id}/workspace")->assertNotFound();

        Sanctum::actingAs($this->a);
        $this->getJson("/api/v1/trainee/coaches/{$this->b->id}/workspace")->assertForbidden();
    }

    // ---------------------------------------------------------------- web

    public function test_coach_web_page_hides_workout_panels_without_the_workout_service(): void
    {
        $nutritionOnly = $this->createTrainee();
        $this->linkCoach($this->a, $nutritionOnly, 'active', 'primary', ['nutrition']);
        $noService = $this->createTrainee();
        $this->linkCoach($this->a, $noService, 'active', 'primary', []);

        $this->actingAs($this->a)->get(route('coach.trainees.show', $this->t->id))->assertOk()->assertSee('Assigned Workout Programs');
        $this->actingAs($this->a)->get(route('coach.trainees.show', $nutritionOnly->id))->assertOk()
            ->assertDontSee('Assigned Workout Programs')->assertDontSee('Assign a program')->assertSee('Recent Body Measurements');
        $this->actingAs($this->a)->get(route('coach.trainees.show', $noService->id))->assertNotFound();
        $this->actingAs($this->a)->get(route('coach.trainees.show', $this->createTrainee()->id))->assertNotFound();

        $this->actingAs($this->a)->get(route('coach.trainees'))->assertOk()->assertSee('Workout')->assertSee('No active service');
    }

    public function test_admin_web_grants_and_revokes_services(): void
    {
        $admin = $this->createSuperAdmin();
        $coach = $this->createCoach();
        $trainee = $this->createTrainee();
        $rel = $this->linkCoach($coach, $trainee, 'active', 'primary', []);

        $this->actingAs($admin)->from('/admin/relationships')
            ->post(route('admin.relationships.services.grant', $rel->id), ['service' => 'nutrition', 'reason' => 'Promo'])
            ->assertRedirect('/admin/relationships')->assertSessionHasNoErrors();
        $row = ServiceEntitlement::query()->where('relationship_id', $rel->id)->firstOrFail();

        $this->actingAs($admin)->get('/admin/relationships')->assertOk()->assertSee('Nutrition')->assertSee('Revoke');
        $this->actingAs($admin)->from('/admin/relationships')
            ->post(route('admin.relationships.services.revoke', $row->id), ['reason' => 'Ended promo'])->assertSessionHasNoErrors();
        $this->assertNotNull($row->fresh()->revoked_at);

        $this->actingAs($coach)->post(route('admin.relationships.services.grant', $rel->id), ['service' => 'workout', 'reason' => 'abc'])->assertForbidden();
    }

    public function test_admin_picker_still_lists_trainees_who_already_have_a_coach(): void
    {
        $admin = $this->createSuperAdmin();
        $this->actingAs($admin)->get('/admin/relationships')->assertOk()->assertSee($this->t->email);
    }

    // ---------------------------------------------------------------- grandfather command

    public function test_grandfather_command_is_dry_run_by_default_workout_only_and_idempotent(): void
    {
        $admin = $this->createSuperAdmin();
        $coach = $this->createCoach();
        $trainee = $this->createTrainee();
        $rel = $this->linkCoach($coach, $trainee, 'active', 'primary', []);
        $before = ServiceEntitlement::count();
        $cutoff = ['--before' => now()->toDateString()];

        $this->artisan('coaching:grandfather-services', $cutoff)->assertSuccessful();
        $this->assertSame($before, ServiceEntitlement::count(), 'dry run writes nothing');

        $this->artisan('coaching:grandfather-services')->assertFailed(); // --before is required
        $this->artisan('coaching:grandfather-services', ['--before' => 'tomorrow'])->assertFailed();
        $this->artisan('coaching:grandfather-services', $cutoff + ['--service' => 'nutrition', '--apply' => true, '--admin' => $admin->id])->assertFailed();
        $this->artisan('coaching:grandfather-services', $cutoff + ['--apply' => true])->assertFailed();
        $this->artisan('coaching:grandfather-services', $cutoff + ['--apply' => true, '--admin' => $coach->id])->assertFailed();
        $this->assertSame($before, ServiceEntitlement::count());

        $this->artisan('coaching:grandfather-services', $cutoff + ['--apply' => true, '--admin' => $admin->id])->assertSuccessful();
        $row = ServiceEntitlement::query()->where('relationship_id', $rel->id)->firstOrFail();
        $this->assertSame('workout', $row->service->value);
        $this->assertSame('grandfather', $row->source->value);
        $this->assertNotEmpty($row->grant_reason);
        $this->assertSame($admin->id, $row->granted_by);
        $this->assertSame(0, ServiceEntitlement::query()->where('relationship_id', $rel->id)->where('service', 'nutrition')->count());

        $count = ServiceEntitlement::count();
        $this->artisan('coaching:grandfather-services', $cutoff + ['--apply' => true, '--admin' => $admin->id])->assertSuccessful();
        $this->assertSame($count, ServiceEntitlement::count(), 'idempotent');
    }

    public function test_grandfather_never_regrants_revoked_nutrition_only_or_post_cutoff_relationships(): void
    {
        $admin = $this->createSuperAdmin();
        $revoked = $this->linkCoach($this->createCoach(), $this->createTrainee(), 'active', 'primary', ['workout']);
        app(RelationshipService::class)->revokeService($admin, ServiceEntitlement::query()->where('relationship_id', $revoked->id)->firstOrFail(), 'Deliberate revoke');
        $nutritionOnly = $this->linkCoach($this->createCoach(), $this->createTrainee(), 'active', 'primary', ['nutrition']);
        $late = $this->linkCoach($this->createCoach(), $this->createTrainee(), 'active', 'primary', []);
        $late->forceFill(['started_at' => now()->addDays(3)])->save();
        $count = ServiceEntitlement::count();

        $this->artisan('coaching:grandfather-services', ['--before' => now()->toDateString(), '--apply' => true, '--admin' => $admin->id])->assertSuccessful();

        $this->assertSame($count, ServiceEntitlement::count());
        $this->assertSame(0, ServiceEntitlement::query()->where('relationship_id', $nutritionOnly->id)->where('service', 'workout')->count());
        $this->assertSame(0, ServiceEntitlement::query()->where('relationship_id', $late->id)->count());
        $this->assertSame(1, ServiceEntitlement::query()->where('relationship_id', $revoked->id)->whereNotNull('revoked_at')->count());
    }

    public function test_a_super_admin_who_is_also_a_coach_cannot_assign_or_grant_to_themselves(): void
    {
        $both = $this->addRole($this->createCoach(), 'super_admin');
        $trainee = $this->createTrainee();
        $svc = app(RelationshipService::class);

        try {
            $svc->assign($both, $both->id, $trainee->id);
            $this->fail('Self assignment must be rejected.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('coach_id', $e->errors());
        }

        $own = $this->linkCoach($both, $trainee, 'active', 'primary', []);
        $other = $this->linkCoach($this->createCoach(), $trainee, 'active', 'primary', ['workout']);

        $this->assertFalse(Gate::forUser($both)->allows('manageServices', $own));
        $this->assertFalse(Gate::forUser($both)->allows('end', $own));
        $this->assertTrue(Gate::forUser($both)->allows('manageServices', $other));

        try {
            $svc->grantService($both, $own, CoachService::WORKOUT, null, null, 'Self grant');
            $this->fail('Self grant must be rejected.');
        } catch (AuthorizationException) {
            $this->assertSame(0, ServiceEntitlement::query()->where('relationship_id', $own->id)->count());
        }
    }

    public function test_self_dealing_is_blocked_over_the_admin_api_too(): void
    {
        $both = $this->addRole($this->createCoach(), 'super_admin');
        $own = $this->linkCoach($both, $this->createTrainee(), 'active', 'primary', []);

        Sanctum::actingAs($both);
        $this->postJson("/api/v1/admin/relationships/{$own->id}/services", ['service' => 'workout', 'reason' => 'Self grant'])->assertForbidden();
        $this->postJson('/api/v1/admin/relationships', ['coach_id' => $both->id, 'trainee_id' => $this->createTrainee()->id])->assertStatus(422)->assertJsonValidationErrors('coach_id');
    }

    public function test_nutrition_only_coach_cannot_end_a_workout_assignment_on_the_web(): void
    {
        $trainee = $this->createTrainee();
        $this->linkCoach($this->a, $trainee, 'active', 'primary', ['nutrition']);
        $assignment = $this->makeAssignment($this->a, $trainee, $this->makeProgram($this->a));

        $this->actingAs($this->a)->post(route('coach.assignments.end', $assignment->id))->assertNotFound();
        $this->assertSame('active', $assignment->fresh()->status->value);
    }

    public function test_coach_gates_have_no_admin_shortcut_and_deny_non_coaches(): void
    {
        $admin = $this->createSuperAdmin();
        $this->assertFalse($admin->can('coach-workout-access', $this->t));
        $this->assertFalse($admin->can('coach-nutrition-access', $this->t));
        $this->assertFalse($admin->can('coach-any-service-access', $this->t));
        $this->assertFalse($this->t->can('coach-workout-access', $this->t));
    }

    public function test_grant_request_allows_same_day_backfill_only(): void
    {
        $coach = $this->createCoach();
        $rel = $this->linkCoach($coach, $this->createTrainee(), 'active', 'primary', []);
        Sanctum::actingAs($this->createSuperAdmin());
        $url = "/api/v1/admin/relationships/{$rel->id}/services";

        $this->postJson($url, ['service' => 'workout', 'reason' => 'Backfill', 'starts_at' => now()->subDays(5)->toIso8601String()])
            ->assertStatus(422)->assertJsonValidationErrors('starts_at');
        $this->postJson($url, ['service' => 'workout', 'reason' => 'Past end', 'ends_at' => now()->subHour()->toIso8601String()])
            ->assertStatus(422)->assertJsonValidationErrors('ends_at');
        $this->postJson($url, ['service' => 'workout', 'reason' => 'Same day', 'starts_at' => now()->subHours(3)->toIso8601String()])->assertCreated();
    }

    public function test_coach_roster_page_does_not_load_assignments_without_the_workout_service(): void
    {
        $nutritionOnly = $this->createTrainee();
        $this->linkCoach($this->a, $nutritionOnly, 'active', 'primary', ['nutrition']);
        $this->makeAssignment($this->a, $nutritionOnly, $this->makeProgram($this->a, null, ['name' => 'Secret Program Name']));

        $this->actingAs($this->a)->get(route('coach.trainees'))->assertOk()->assertDontSee('Secret Program Name');
    }

    public function test_coach_achievements_hide_all_training_aggregates(): void
    {
        $da = $this->coachData($this->a);
        foreach (range(1, 10) as $i) {
            $this->makeSession($this->t, $da['assignment'], ['started_at' => now()->subDays($i), 'completed_at' => now()->subDays($i)]);
        }
        app(AchievementService::class)->evaluate($this->t->id);

        $this->assertContains('workouts_10', UserAchievement::query()->where('user_id', $this->t->id)->get()->map(fn ($r) => $r->achievement_key->value)->all());

        Sanctum::actingAs($this->a);
        $keys = collect($this->getJson("/api/v1/coach/trainees/{$this->t->id}/achievements")->assertOk()->json('data.earned'))->pluck('key')->all();
        $this->assertSame(['first_workout'], $keys);
    }
}
