<?php

namespace Tests\Feature;

use App\Models\ExerciseRequest;
use App\Models\ScheduleEntry;
use App\Models\User;
use App\Models\WorkoutAssignment;
use App\Models\WorkoutDayExercise;
use App\Services\Nutrition\NutritionPlanService;
use App\Services\Subscriptions\SubscriptionService;
use App\Services\Training\ExerciseService;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Route;
use Illuminate\Testing\TestResponse;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\CreatesTrainingData;
use Tests\Concerns\CreatesUsers;

/**
 * PRODUCT_DECISIONS_R1 #6 (trainee read-only after expiry) and #7 (coach expiry).
 * Every subscription-protected route is declared below; a route-table check keeps the list honest.
 */
class SubscriptionEnforcementTest extends FeatureTestCase
{
    use CreatesTrainingData;
    use CreatesUsers;

    protected bool $autoSubscribe = false;

    /** Declared trainee-protected routes (method + uri). Reads and deletes are intentionally absent. */
    private const TRAINEE_PROTECTED = [
        'POST api/v1/trainee/progress',
        'PATCH api/v1/trainee/progress/{measurement}',
        'POST api/v1/trainee/exercises/custom',
        'PATCH api/v1/trainee/exercises/custom/{id}',
        'POST api/v1/trainee/programs',
        'PATCH api/v1/trainee/programs/{program}',
        'POST api/v1/trainee/schedule/generate',
        'POST api/v1/trainee/schedule/{entry}/cancel',
        'POST api/v1/trainee/sessions',
        'PATCH api/v1/trainee/sessions/{session}',
        'POST api/v1/trainee/cardio',
        'PATCH api/v1/trainee/cardio/{cardio}',
        'POST api/v1/trainee/food-log',
        'PATCH api/v1/trainee/food-log/{entry}',
        'POST api/v1/trainee/food-log/parse',
        'POST api/v1/trainee/food-log/confirm',
        'POST api/v1/trainee/nutrition-plans',
        'PATCH api/v1/trainee/nutrition-plans/{plan}',
        'PUT api/v1/trainee/nutrition/meals/{meal}/status',
        'POST api/v1/trainee/water',
        'PATCH api/v1/trainee/water/goal',
        'POST api/v1/ai/conversations',
        'POST api/v1/ai/conversations/{conversation}/messages',
        'POST api/v1/ai/plan-requests',
        'POST api/v1/ai/messages/{message}/adopt-workout',
        'POST api/v1/ai/messages/{message}/adopt-nutrition',
    ];

    /** Declared coach-protected routes (all coach management writes). */
    private const COACH_PROTECTED = [
        'POST api/v1/coach/programs',
        'PATCH api/v1/coach/programs/{program}',
        'DELETE api/v1/coach/programs/{program}',
        'POST api/v1/coach/programs/{program}/assignments',
        'POST api/v1/coach/assignments/{assignment}/end',
        'POST api/v1/coach/trainees/{trainee}/schedule/generate',
        'POST api/v1/coach/trainees/{trainee}/schedule/{entry}/cancel',
        'POST api/v1/coach/exercise-requests',
        'POST api/v1/coach/trainees/{trainee}/nutrition-plans',
        'PATCH api/v1/coach/trainees/{trainee}/nutrition-plans/{plan}',
        'DELETE api/v1/coach/trainees/{trainee}/nutrition-plans/{plan}',
        'POST api/v1/coach/trainees/{trainee}/nutrition-plans/{plan}/activate',
        'POST api/v1/coach/trainees/{trainee}/nutrition-plans/{plan}/deactivate',
        'POST coach/exercise-requests',
        'POST coach/programs',
        'PUT coach/programs/{id}',
        'DELETE coach/programs/{id}',
        'POST coach/programs/{id}/toggle-active',
        'POST coach/trainees/{trainee}/nutrition',
        'PUT coach/trainees/{trainee}/nutrition/{plan}',
        'POST coach/trainees/{trainee}/nutrition/{plan}/activate',
        'POST coach/trainees/{trainee}/nutrition/{plan}/deactivate',
        'DELETE coach/trainees/{trainee}/nutrition/{plan}',
        'POST coach/assignments',
        'POST coach/assignments/{id}/end',
        'POST coach/trainees/{trainee}/schedule/generate',
        'POST coach/trainees/{trainee}/schedule/{entry}/cancel',
    ];

    private User $coach;

    private User $trainee;

    private array $ids = [];

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo(CarbonImmutable::parse('2026-11-04 12:00:00', 'UTC'));

        $this->coach = $this->createCoach();
        $this->trainee = $this->createTrainee();
        $this->giveSubscription($this->coach);
        $this->giveSubscription($this->trainee);

        $program = $this->makeProgram($this->coach);
        $assignment = $this->makeAssignment($this->coach, $this->trainee, $program);
        $session = $this->makeSession($this->trainee, $assignment);
        $cardio = $this->makeCardio($this->trainee);
        $entry = ScheduleEntry::create([
            'trainee_id' => $this->trainee->id,
            'workout_assignment_id' => $assignment->id,
            'workout_program_day_id' => $program->days->first()->id,
            'scheduled_date' => '2026-11-06',
            'status' => 'scheduled',
        ]);

        Sanctum::actingAs($this->trainee);
        $measurement = $this->postJson('/api/v1/trainee/progress', ['measured_on' => '2026-11-04', 'weight_kg' => 80])->assertCreated()->json('data.id');
        $own = $this->postJson('/api/v1/trainee/programs', [
            'name' => 'Own',
            'days' => [[
                'day_number' => 1, 'name' => 'Push',
                'exercises' => [['exercise_id' => $this->makeExercise(['name' => 'Public Press'])->id, 'sort_order' => 1, 'target_sets' => 3, 'target_reps_min' => 5, 'target_reps_max' => 8]],
            ]],
        ])->assertCreated()->json('data.id');

        // I-8: a trainee with an active coach cannot create own programs, so link the coach afterwards.
        $this->linkCoach($this->coach, $this->trainee);

        $this->ids = [
            '{measurement}' => $measurement,
            '{program}' => $own,
            '{session}' => $session->id,
            '{cardio}' => $cardio->id,
            '{trainee}' => $this->trainee->id,
            '{assignment}' => $assignment->id,
            '{entry}' => $entry->id,
            '{id}' => 1, // custom exercise route (unbound id)
            '{conversation}' => 1,
            '{message}' => 1,
        ];

        $tree = [['day_of_week' => null, 'meals' => [['name' => 'Meal', 'items' => [['food_name' => 'Food', 'quantity' => 1, 'unit' => 'g', 'kcal' => 10]]]]]];
        $ownPlan = app(NutritionPlanService::class)->createOwn($this->trainee, ['title' => 'Own plan', 'days' => $tree]);
        $this->ids['{plan}'] = $ownPlan->id;
        $this->ids['{meal}'] = $ownPlan->days()->first()->meals()->first()->id;
        $this->coachPlanId = app(NutritionPlanService::class)->createForCoach($this->coach, $this->trainee, ['title' => 'Coach plan', 'days' => $tree])->id;
        $this->coachProgramId = $program->id;
        $this->assignmentId = $assignment->id;
        $this->programExerciseId = $program->days->first()->exercises->first()->exercise_id;
    }

    private int $coachProgramId;

    private int $coachPlanId = 0;

    private int $assignmentId;

    private int $programExerciseId;

    private function url(string $uri, bool $coach): string
    {
        $ids = $this->ids;
        if ($coach) {
            $ids['{program}'] = $this->coachProgramId;
            $ids['{plan}'] = $this->coachPlanId;
        }

        return '/'.strtr($uri, $ids);
    }

    /** @return array<string, array{0: string, 1: string}> */
    private function send(string $declared, bool $coach): TestResponse
    {
        [$method, $uri] = explode(' ', $declared, 2);

        return $this->json($method, $this->url($uri, $coach), []);
    }

    private function assertExpiredResponse($response, string $label): void
    {
        $response->assertStatus(403);
        $this->assertSame('subscription_expired', $response->json('code'), $label);
        $this->assertNotEmpty($response->json('message'), $label);
    }

    public function test_declared_lists_match_the_route_table(): void
    {
        $found = ['trainee' => [], 'coach' => []];

        foreach (Route::getRoutes() as $route) {
            foreach ($route->gatherMiddleware() as $middleware) {
                if (is_string($middleware) && str_starts_with($middleware, 'subscription.active:')) {
                    $type = substr($middleware, strlen('subscription.active:'));
                    foreach (array_diff($route->methods(), ['HEAD']) as $method) {
                        $found[$type][] = $method.' '.$route->uri();
                    }
                }
            }
        }

        $this->assertEqualsCanonicalizing(self::TRAINEE_PROTECTED, $found['trainee']);
        $this->assertEqualsCanonicalizing(self::COACH_PROTECTED, $found['coach']);
    }

    public function test_every_protected_trainee_route_is_blocked_when_expired_and_open_when_active(): void
    {
        Sanctum::actingAs($this->trainee);
        foreach (self::TRAINEE_PROTECTED as $declared) {
            $response = $this->send($declared, false);
            $this->assertNotSame('subscription_expired', $response->json('code'), "Active trainee blocked on {$declared}");
            // Not a subscription block (a policy 403, e.g. I-8 for own programs, is a different rule).
            $this->assertNotContains($response->status(), [401, 500], "Unexpected status on {$declared}");
        }

        $this->expireSubscriptions($this->trainee);

        foreach (self::TRAINEE_PROTECTED as $declared) {
            $this->assertExpiredResponse($this->send($declared, false), $declared);
        }
    }

    public function test_every_protected_coach_api_route_is_blocked_when_expired_and_open_when_active(): void
    {
        $apiRoutes = array_values(array_filter(self::COACH_PROTECTED, fn ($r) => str_contains($r, ' api/')));
        // Run destructive routes last so the fixtures they remove do not hide earlier checks.
        usort($apiRoutes, fn ($a, $b) => str_starts_with($a, 'DELETE') <=> str_starts_with($b, 'DELETE'));

        Sanctum::actingAs($this->coach);
        foreach ($apiRoutes as $declared) {
            $response = $this->send($declared, true);
            $this->assertNotSame('subscription_expired', $response->status() === 204 ? null : $response->json('code'), "Active coach blocked on {$declared}");
            $this->assertNotContains($response->status(), [401, 403, 500], "Unexpected status on {$declared}");
        }

        $this->expireSubscriptions($this->coach);

        foreach ($apiRoutes as $declared) {
            $this->assertExpiredResponse($this->send($declared, true), $declared);
        }
    }

    public function test_valid_requests_succeed_when_active_and_are_blocked_when_expired(): void
    {
        $exerciseId = $this->programExerciseId;
        $session = [
            'assignment_id' => $this->assignmentId,
            'started_at' => now()->subHours(2)->toIso8601String(),
            'completed_at' => now()->subHour()->toIso8601String(),
            'sets' => [['exercise_id' => $exerciseId, 'set_number' => 1, 'weight_kg' => 60, 'reps' => 10, 'is_completed' => true]],
        ];
        $cardio = ['activity_type' => 'running', 'duration_seconds' => 1200, 'performed_at' => now()->subHour()->toIso8601String()];
        $measurement = ['measured_on' => '2026-11-03', 'weight_kg' => 79];

        Sanctum::actingAs($this->trainee);
        $this->postJson('/api/v1/trainee/sessions', $session)->assertCreated();
        $this->postJson('/api/v1/trainee/cardio', $cardio)->assertCreated();
        $this->postJson('/api/v1/trainee/progress', $measurement)->assertCreated();

        $this->expireSubscriptions($this->trainee);
        $this->postJson('/api/v1/trainee/sessions', $session)->assertForbidden()->assertJsonPath('code', 'subscription_expired');
        $this->postJson('/api/v1/trainee/cardio', $cardio)->assertForbidden()->assertJsonPath('code', 'subscription_expired');
        $this->postJson('/api/v1/trainee/progress', ['measured_on' => '2026-11-02', 'weight_kg' => 79])->assertForbidden();
        $this->assertSame(2, $this->trainee->workoutSessions()->count(), 'fixture + the one created while active');
        $this->assertSame(2, $this->trainee->cardioSessions()->count(), 'fixture + the one created while active');
    }

    public function test_renewal_restores_access_immediately(): void
    {
        $admin = $this->createSuperAdmin();
        $plan = $this->makePlan('trainee', ['created_by' => $admin->id, 'duration_unit' => 'days', 'duration_value' => 30]);
        $this->expireSubscriptions($this->trainee);

        Sanctum::actingAs($this->trainee);
        $payload = ['measured_on' => '2026-11-04', 'weight_kg' => 81];
        $this->postJson('/api/v1/trainee/progress', $payload)->assertForbidden();

        app(SubscriptionService::class)->grant($admin, $this->trainee, $plan, 'renewal');

        $this->postJson('/api/v1/trainee/progress', ['measured_on' => '2026-11-01', 'weight_kg' => 81])->assertCreated();
    }

    public function test_reads_login_and_deletes_stay_available_to_an_expired_trainee(): void
    {
        $this->expireSubscriptions($this->trainee);
        Sanctum::actingAs($this->trainee);

        foreach (['progress', 'programs', 'sessions', 'cardio', 'personal-records', 'relationships', 'assignments', 'analytics'] as $path) {
            $this->getJson("/api/v1/trainee/{$path}")->assertOk();
        }
        $this->getJson('/api/v1/trainee/schedule?from=2026-11-04&to=2026-11-10')->assertOk();
        $this->getJson("/api/v1/trainee/progress/{$this->ids['{measurement}']}")->assertOk();
        $this->getJson('/api/v1/profile')->assertOk();
        $this->getJson('/api/v1/auth/me')->assertOk();
        $this->getJson('/api/v1/subscription')->assertOk()->assertJsonPath('data.has_access', false);
        $this->getJson('/api/v1/subscription-plans')->assertOk();
        $this->deleteJson("/api/v1/trainee/sessions/{$this->ids['{session}']}")->assertSuccessful();

        $this->app['auth']->forgetGuards();
        $this->trainee->update(['password' => 'Password123']);
        $this->postJson('/api/v1/auth/login', ['email' => $this->trainee->email, 'password' => 'Password123', 'device_name' => 'mobile'])
            ->assertOk();
    }

    public function test_coach_expiry_blocks_management_but_keeps_read_only_views(): void
    {
        $this->expireSubscriptions($this->coach);
        Sanctum::actingAs($this->coach);

        $this->getJson('/api/v1/coach/trainees')->assertOk()->assertJsonCount(1, 'data');
        $this->getJson("/api/v1/coach/trainees/{$this->trainee->id}")->assertOk();
        $this->getJson("/api/v1/coach/trainees/{$this->trainee->id}/workouts")->assertOk();
        $this->getJson("/api/v1/coach/trainees/{$this->trainee->id}/progress")->assertOk();
        $this->getJson('/api/v1/coach/programs')->assertOk();
        $this->getJson('/api/v1/coach/assignments')->assertOk();
        $this->getJson('/api/v1/coach/relationships')->assertOk();
        $this->getJson('/api/v1/coach/exercise-requests')->assertOk();

        $this->postJson('/api/v1/coach/exercise-requests', [
            'name' => 'Cable Face Pull', 'muscle_group' => 'shoulders', 'instructions' => 'Pull.', 'justification' => 'Missing.',
        ])->assertForbidden()->assertJsonPath('code', 'subscription_expired');
        $this->assertSame(0, ExerciseRequest::count());
    }

    public function test_coach_expiry_does_not_block_the_trainees_logging(): void
    {
        $this->expireSubscriptions($this->coach);
        $exerciseId = $this->programExerciseId;

        Sanctum::actingAs($this->trainee);
        $this->postJson('/api/v1/trainee/sessions', [
            'assignment_id' => $this->assignmentId,
            'started_at' => now()->subHours(2)->toIso8601String(),
            'completed_at' => now()->subHour()->toIso8601String(),
            'sets' => [['exercise_id' => $exerciseId, 'set_number' => 1, 'weight_kg' => 50, 'reps' => 8, 'is_completed' => true]],
        ])->assertCreated();
        $this->postJson('/api/v1/trainee/cardio', ['activity_type' => 'running', 'duration_seconds' => 600, 'performed_at' => now()->subHour()->toIso8601String()])->assertCreated();
    }

    public function test_trainee_expiry_does_not_block_the_coach(): void
    {
        $this->expireSubscriptions($this->trainee);

        Sanctum::actingAs($this->coach);
        $response = $this->postJson('/api/v1/coach/exercise-requests', [
            'name' => 'Cable Face Pull', 'muscle_group' => 'shoulders', 'instructions' => 'Pull.', 'justification' => 'Missing.',
        ]);
        $response->assertCreated();
    }

    public function test_account_types_do_not_substitute_for_each_other(): void
    {
        // A coach-typed subscription never grants trainee access, and vice versa.
        $this->expireSubscriptions($this->trainee);
        $this->giveSubscriptionOfType($this->trainee, 'coach');

        Sanctum::actingAs($this->trainee);
        $this->postJson('/api/v1/trainee/progress', ['measured_on' => '2026-11-02', 'weight_kg' => 81])
            ->assertForbidden()->assertJsonPath('code', 'subscription_expired');
    }

    private function giveSubscriptionOfType(User $user, string $type): void
    {
        $plan = $this->makePlan($type, ['created_by' => $user->id]);
        DB::table('subscriptions')->insert([
            'user_id' => $user->id, 'account_type' => $type, 'plan_id' => $plan->id, 'plan_name' => $plan->name,
            'plan_account_type' => $type, 'duration_unit' => 'days', 'duration_value' => 30, 'price_minor' => 1, 'currency' => 'EGP',
            'status' => 'active', 'starts_at' => now()->subDay(), 'ends_at' => now()->addDays(29), 'source' => 'admin_grant',
            'granted_by' => $user->id, 'grant_reason' => 'fixture', 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    public function test_coach_assignments_made_after_the_lapse_are_hidden_until_renewal(): void
    {
        $admin = $this->createSuperAdmin();
        $plan = $this->makePlan('trainee', ['created_by' => $admin->id, 'duration_unit' => 'days', 'duration_value' => 30]);

        // Existing assignment (created while subscribed, and already logged against) stays visible.
        $this->expireSubscriptions($this->trainee);
        $this->travelTo(now()->addDay());

        $newProgram = $this->makeProgram($this->coach, null, ['name' => 'Brand new block']);
        $newAssignment = $this->makeAssignment($this->coach, $this->trainee, $newProgram);

        Sanctum::actingAs($this->trainee);
        $ids = collect($this->getJson('/api/v1/trainee/assignments')->assertOk()->json('data'))->pluck('id');
        $this->assertContains($this->assignmentId, $ids->all(), 'assignment from the subscribed period stays visible');
        $this->assertNotContains($newAssignment->id, $ids->all(), 'assignment created after the lapse is hidden');
        $this->getJson("/api/v1/trainee/assignments/{$newAssignment->id}")->assertNotFound();
        $this->getJson("/api/v1/trainee/assignments/{$this->assignmentId}")->assertOk();

        app(SubscriptionService::class)->grant($admin, $this->trainee, $plan, 'renewal');

        $ids = collect($this->getJson('/api/v1/trainee/assignments')->assertOk()->json('data'))->pluck('id')->all();
        $this->assertContains($newAssignment->id, $ids);
        $this->getJson("/api/v1/trainee/assignments/{$newAssignment->id}")->assertOk();
    }

    public function test_assignment_with_logged_sessions_stays_visible_even_if_created_without_access(): void
    {
        $this->expireSubscriptions($this->trainee);
        $this->travelTo(now()->addDays(2));

        $program = $this->makeProgram($this->coach, null, ['name' => 'Legacy']);
        $assignment = $this->makeAssignment($this->coach, $this->trainee, $program);
        $this->makeSession($this->trainee, $assignment);

        Sanctum::actingAs($this->trainee);
        $this->getJson("/api/v1/trainee/assignments/{$assignment->id}")->assertOk();
    }

    public function test_enforcement_can_be_disabled_by_config(): void
    {
        $this->expireSubscriptions($this->trainee);
        config(['subscriptions.enforce' => false]);

        Sanctum::actingAs($this->trainee);
        $this->postJson('/api/v1/trainee/progress', ['measured_on' => '2026-11-01', 'weight_kg' => 81])->assertCreated();
        $this->getJson('/api/v1/subscription')->assertJsonPath('data.has_access', true)->assertJsonMissingPath('data.enforced');
    }

    public function test_web_exercise_request_is_blocked_with_a_friendly_redirect_when_expired(): void
    {
        $payload = ['name' => 'Cable Face Pull', 'muscle_group' => 'shoulders', 'equipment' => 'cable', 'instructions' => 'Pull.', 'justification' => 'Missing.'];

        $this->actingAs($this->coach)->post('/coach/exercise-requests', $payload)->assertRedirect(route('coach.exercises'));
        $this->assertSame(1, ExerciseRequest::count());

        $this->expireSubscriptions($this->coach);
        $this->actingAs($this->coach)->post('/coach/exercise-requests', array_merge($payload, ['name' => 'Another']))
            ->assertRedirect(route('coach.dashboard'))
            ->assertSessionHas('error');
        $this->assertSame(1, ExerciseRequest::count());
    }

    public function test_super_admin_is_not_subject_to_subscription_checks(): void
    {
        Sanctum::actingAs($this->createSuperAdmin());
        $this->getJson('/api/v1/admin/users')->assertOk();
    }

    /** Coach assigns a new program after the lapse and has schedule entries for it. */
    private function postLapseAssignment(): array
    {
        $this->expireSubscriptions($this->trainee);
        $this->travelTo(now()->addDay());

        $program = $this->makeProgram($this->coach, null, ['name' => 'Secret new block']);
        $assignment = $this->makeAssignment($this->coach, $this->trainee, $program);
        $entry = ScheduleEntry::create([
            'trainee_id' => $this->trainee->id,
            'workout_assignment_id' => $assignment->id,
            'workout_program_day_id' => $program->days->first()->id,
            'scheduled_date' => '2026-11-06',
            'status' => 'scheduled',
        ]);

        return compact('program', 'assignment', 'entry');
    }

    public function test_trainee_schedule_hides_post_lapse_coach_programs_until_renewal(): void
    {
        $ctx = $this->postLapseAssignment();
        $range = '/api/v1/trainee/schedule?from=2026-11-01&to=2026-11-30';

        Sanctum::actingAs($this->trainee);
        $response = $this->getJson($range)->assertOk();
        $ids = collect($response->json('data'))->pluck('id')->all();
        $this->assertContains($this->ids['{entry}'], $ids, 'entry of the subscribed-period assignment stays visible');
        $this->assertNotContains($ctx['entry']->id, $ids);
        $this->assertStringNotContainsString('Secret new block', $response->getContent());

        // The coach can still see and manage it; only the lapsed trainee is blind to it.
        Sanctum::actingAs($this->coach);
        $coachIds = collect($this->getJson("/api/v1/coach/trainees/{$this->trainee->id}/schedule?from=2026-11-01&to=2026-11-30")->json('data'))->pluck('id')->all();
        $this->assertContains($ctx['entry']->id, $coachIds);

        $this->giveSubscription($this->trainee, 'active', now()->subHour(), 30);
        Sanctum::actingAs($this->trainee);
        $this->assertContains($ctx['entry']->id, collect($this->getJson($range)->json('data'))->pluck('id')->all());
    }

    public function test_program_policy_and_exercise_visibility_follow_the_same_rule(): void
    {
        $ctx = $this->postLapseAssignment();
        $secret = $this->makeExercise(['name' => 'Secret lift', 'is_public' => false], $this->coach);
        WorkoutDayExercise::create([
            'workout_program_day_id' => $ctx['program']->days->first()->id, 'exercise_id' => $secret->id, 'sort_order' => 5,
            'target_sets' => 3, 'target_reps_min' => 5, 'target_reps_max' => 8,
        ]);
        $gate = fn () => Gate::forUser($this->trainee);

        $this->assertFalse($gate()->allows('view', $ctx['program']));
        $this->assertFalse($gate()->allows('view', $secret));
        $this->assertFalse(app(ExerciseService::class)->visibleTo($this->trainee)->whereKey($secret->id)->exists());

        $oldProgram = WorkoutAssignment::find($this->assignmentId)->program;
        $this->assertTrue($gate()->allows('view', $oldProgram), 'program from the subscribed period stays viewable');

        $this->giveSubscription($this->trainee, 'active', now()->subHour(), 30);
        $this->assertTrue($gate()->allows('view', $ctx['program']));
        $this->assertTrue($gate()->allows('view', $secret));
    }

    public function test_assignments_created_during_a_later_canceled_subscription_stay_visible(): void
    {
        $this->expireSubscriptions($this->trainee);
        $sub = $this->giveSubscription($this->trainee, 'active', now()->subDays(3), 30);
        $during = $this->makeAssignment($this->coach, $this->trainee, $this->makeProgram($this->coach, null, ['name' => 'Paid period block']));

        $this->travelTo(now()->addDay());
        DB::table('subscriptions')->where('id', $sub->id)->update([
            'status' => 'canceled', 'canceled_at' => now(), 'canceled_by' => $this->coach->id, 'cancel_reason' => 'refund',
        ]);
        $this->travelTo(now()->addDay());
        $after = $this->makeAssignment($this->coach, $this->trainee, $this->makeProgram($this->coach, null, ['name' => 'After cancel']));

        Sanctum::actingAs($this->trainee);
        $ids = collect($this->getJson('/api/v1/trainee/assignments')->assertOk()->json('data'))->pluck('id')->all();
        $this->assertContains($during->id, $ids, 'created during the paid, later canceled period');
        $this->assertNotContains($after->id, $ids, 'created after the cancellation');
    }

    public function test_trainee_schedule_cancel_requires_an_active_subscription(): void
    {
        $this->expireSubscriptions($this->trainee);
        Sanctum::actingAs($this->trainee);

        $this->assertExpiredResponse($this->postJson("/api/v1/trainee/schedule/{$this->ids['{entry}']}/cancel"), 'trainee schedule cancel');
    }
}
