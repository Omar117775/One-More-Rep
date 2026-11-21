<?php

namespace Tests\Feature;

use App\Enums\Enums\ScheduleEntryStatus;
use App\Models\Exercise;
use App\Models\ExerciseCategory;
use App\Models\ScheduleEntry;
use App\Models\User;
use App\Models\WorkoutAssignment;
use App\Models\WorkoutProgram;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Route;
use Tests\Concerns\CreatesTrainingData;
use Tests\Concerns\CreatesUsers;

/** M6: coach web management (program builder, assignments, schedule, adherence) over the API services. */
class CoachWebManagementTest extends FeatureTestCase
{
    use CreatesTrainingData;
    use CreatesUsers;

    private User $coach;

    private User $trainee;

    protected function setUp(): void
    {
        parent::setUp();

        // Wednesday 2026-11-04 12:00 UTC (Cairo is also 2026-11-04).
        $this->travelTo(CarbonImmutable::parse('2026-11-04 12:00:00', 'UTC'));

        $this->coach = $this->createCoach();
        $this->trainee = $this->createTrainee(['email_verified_at' => now()]);
        $this->linkCoach($this->coach, $this->trainee);
    }

    private function exercise(string $name = 'Web Press', string $metric = 'weight_reps'): Exercise
    {
        return $this->makeExercise(['name' => $name, 'metric_type' => $metric]);
    }

    private function payload(?Exercise $exercise = null, array $overrides = []): array
    {
        $exercise ??= $this->exercise();

        return array_merge([
            'name' => 'Web Program',
            'description' => 'Built in the dashboard',
            'is_active' => '1',
            'days' => [[
                'day_number' => '1',
                'name' => 'Push',
                'exercises' => [[
                    'exercise_id' => (string) $exercise->id,
                    'sort_order' => '0',
                    'target_sets' => '3',
                    'target_reps_min' => '8',
                    'target_reps_max' => '12',
                    'target_weight_kg' => '60',
                    'rest_seconds' => '90',
                ]],
                'cardio_items' => [[
                    'sort_order' => '0',
                    'activity_type' => 'running',
                    'target_duration_seconds' => '600',
                ]],
            ]],
        ], $overrides);
    }

    // ---- Program builder ----

    public function test_coach_creates_program_with_exercises_and_cardio(): void
    {
        $this->actingAs($this->coach)->get('/coach/programs/create')->assertOk()->assertSee('Training days');

        $response = $this->actingAs($this->coach)->post('/coach/programs', $this->payload());

        $program = WorkoutProgram::query()->ownedByCoach($this->coach->id)->firstOrFail();
        $response->assertRedirect(route('coach.programs.show', $program->id));
        $this->assertSame(1, $program->days()->count());
        $this->assertSame(1, $program->days->first()->exercises()->count());
        $this->assertSame(1, $program->days->first()->cardioItems()->count());
        $this->assertDatabaseHas('audit_logs', ['action' => 'workout_program.created']);
    }

    public function test_builder_validation_errors_match_the_api_rules(): void
    {
        $bad = $this->payload(null, ['days' => [[
            'day_number' => '9', 'name' => 'X', 'exercises' => [],
        ]]]);

        $this->actingAs($this->coach)->from('/coach/programs/create')->post('/coach/programs', $bad)
            ->assertRedirect('/coach/programs/create')
            ->assertSessionHasErrors(['days.0.day_number', 'days.0.exercises']);

        $this->assertSame(0, WorkoutProgram::count());
    }

    public function test_metric_type_targets_are_enforced_like_the_api(): void
    {
        $duration = $this->exercise('Plank', 'duration');
        $payload = $this->payload($duration); // reps targets are not allowed for duration exercises

        $this->actingAs($this->coach)->post('/coach/programs', $payload)->assertSessionHasErrors();
        $this->assertSame(0, WorkoutProgram::count());

        $payload['days'][0]['exercises'][0] = [
            'exercise_id' => (string) $duration->id, 'sort_order' => '0', 'target_sets' => '3', 'target_duration_seconds' => '60',
        ];
        $this->actingAs($this->coach)->post('/coach/programs', $payload)->assertSessionDoesntHaveErrors();
        $this->assertSame(1, WorkoutProgram::count());
    }

    public function test_builder_lists_catalog_and_categories(): void
    {
        $exercise = $this->exercise('Categorized Squat');
        $category = ExerciseCategory::create(['slug' => 'legs-test', 'name' => 'Legs Test', 'sort_order' => 1]);
        $exercise->categories()->attach($category->id);

        $this->actingAs($this->coach)->get('/coach/programs/create')
            ->assertOk()
            ->assertSee('Categorized Squat')
            ->assertSee('legs-test')
            ->assertSee('Legs Test');
    }

    public function test_coach_edits_unassigned_program_days_and_deactivates(): void
    {
        $program = $this->makeProgram($this->coach);
        $exercise = $this->exercise('Edit Press');

        $this->actingAs($this->coach)->put("/coach/programs/{$program->id}", $this->payload($exercise, ['name' => 'Renamed']))
            ->assertRedirect(route('coach.programs.show', $program->id));
        $this->assertSame('Renamed', $program->fresh()->name);

        $this->actingAs($this->coach)->post("/coach/programs/{$program->id}/toggle-active")->assertRedirect();
        $this->assertFalse($program->fresh()->is_active);
    }

    public function test_editing_days_after_assignment_is_rejected_with_the_service_message(): void
    {
        $program = $this->makeProgram($this->coach);
        $this->makeAssignment($this->coach, $this->trainee, $program);

        $this->actingAs($this->coach)->from("/coach/programs/{$program->id}/edit")
            ->put("/coach/programs/{$program->id}", $this->payload($this->exercise('Another')))
            ->assertRedirect("/coach/programs/{$program->id}/edit")
            ->assertSessionHasErrors('days');

        $this->actingAs($this->coach)->get("/coach/programs/{$program->id}/edit")
            ->assertOk()
            ->assertSee('assignment history');

        // Name-only update stays possible.
        $this->actingAs($this->coach)->put("/coach/programs/{$program->id}", ['name' => 'Only Name'])->assertSessionDoesntHaveErrors();
        $this->assertSame('Only Name', $program->fresh()->name);
    }

    public function test_delete_removes_unassigned_and_surfaces_message_for_assigned(): void
    {
        $free = $this->makeProgram($this->coach);
        $this->actingAs($this->coach)->delete("/coach/programs/{$free->id}")->assertRedirect(route('coach.programs'));
        $this->assertNull(WorkoutProgram::find($free->id));

        $used = $this->makeProgram($this->coach);
        $this->makeAssignment($this->coach, $this->trainee, $used);
        $this->actingAs($this->coach)->delete("/coach/programs/{$used->id}")->assertSessionHasErrors('program');
        $this->assertNotNull(WorkoutProgram::find($used->id));
    }

    // ---- Assignment ----

    public function test_coach_assigns_and_ends_a_program_for_an_active_trainee(): void
    {
        $program = $this->makeProgram($this->coach);

        $this->actingAs($this->coach)->post('/coach/assignments', [
            'program_id' => $program->id, 'trainee_id' => $this->trainee->id, 'starts_on' => '2026-11-04',
        ])->assertRedirect(route('coach.trainees.show', $this->trainee->id));

        $assignment = WorkoutAssignment::firstOrFail();
        $this->assertSame($this->coach->id, $assignment->assigned_by);

        $this->actingAs($this->coach)->post("/coach/assignments/{$assignment->id}/end")
            ->assertRedirect(route('coach.trainees.show', $this->trainee->id));
        $this->assertSame('ended', $assignment->fresh()->status->value);
    }

    public function test_coach_cannot_assign_to_unassigned_or_ended_trainees(): void
    {
        $program = $this->makeProgram($this->coach);
        $stranger = $this->createTrainee(['email_verified_at' => now()]);
        $ended = $this->createTrainee(['email_verified_at' => now()]);
        $this->linkCoach($this->coach, $ended, 'ended');

        foreach ([$stranger, $ended] as $target) {
            $this->actingAs($this->coach)->post('/coach/assignments', [
                'program_id' => $program->id, 'trainee_id' => $target->id, 'starts_on' => '2026-11-04',
            ])->assertSessionHasErrors('trainee_id');
        }

        $this->assertSame(0, WorkoutAssignment::count());
    }

    public function test_coach_cannot_assign_a_trainee_to_another_coachs_program(): void
    {
        $other = $this->createCoach();
        $foreign = $this->makeProgram($other);

        $this->actingAs($this->coach)->post('/coach/assignments', [
            'program_id' => $foreign->id, 'trainee_id' => $this->trainee->id, 'starts_on' => '2026-11-04',
        ])->assertSessionHasErrors('program_id');
        $this->assertSame(0, WorkoutAssignment::count());
    }

    // ---- Cross-coach isolation ----

    public function test_coach_cannot_view_edit_delete_or_toggle_another_coachs_program(): void
    {
        $other = $this->createCoach();
        $foreign = $this->makeProgram($other);

        $this->actingAs($this->coach)->get("/coach/programs/{$foreign->id}")->assertNotFound();
        $this->actingAs($this->coach)->get("/coach/programs/{$foreign->id}/edit")->assertNotFound();
        $this->actingAs($this->coach)->put("/coach/programs/{$foreign->id}", ['name' => 'Hijack'])->assertNotFound();
        $this->actingAs($this->coach)->delete("/coach/programs/{$foreign->id}")->assertNotFound();
        $this->actingAs($this->coach)->post("/coach/programs/{$foreign->id}/toggle-active")->assertNotFound();

        $this->assertSame('Foundation Strength', $foreign->fresh()->name);
        $this->actingAs($this->coach)->get('/coach/programs')->assertOk()->assertDontSee('Foundation Strength');
    }

    public function test_coach_cannot_end_another_coachs_assignment(): void
    {
        $other = $this->createCoach();
        $otherTrainee = $this->createTrainee(['email_verified_at' => now()]);
        $this->linkCoach($other, $otherTrainee);
        $assignment = $this->makeAssignment($other, $otherTrainee, $this->makeProgram($other));

        $this->actingAs($this->coach)->post("/coach/assignments/{$assignment->id}/end")->assertNotFound();
        $this->assertSame('active', $assignment->fresh()->status->value);
    }

    // ---- Schedule ----

    private function assignedWithDay(): WorkoutAssignment
    {
        return $this->makeAssignment($this->coach, $this->trainee, $this->makeProgram($this->coach), [
            'starts_on' => '2026-11-01', 'ends_on' => '2026-12-31',
        ]);
    }

    public function test_coach_generates_views_and_cancels_schedule(): void
    {
        $assignment = $this->assignedWithDay();

        $this->actingAs($this->coach)->post("/coach/trainees/{$this->trainee->id}/schedule/generate", [
            'assignment_id' => $assignment->id, 'from' => '2026-11-04', 'to' => '2026-11-10',
        ])->assertRedirect();

        $this->assertGreaterThan(0, ScheduleEntry::where('trainee_id', $this->trainee->id)->count());

        $page = $this->actingAs($this->coach)->get("/coach/trainees/{$this->trainee->id}?from=2026-11-04&to=2026-11-10");
        $page->assertOk()->assertSee('Scheduled')->assertSee('Rest day')->assertSee('Generate schedule');

        $entry = ScheduleEntry::where('status', ScheduleEntryStatus::SCHEDULED->value)->firstOrFail();
        $this->actingAs($this->coach)->post("/coach/trainees/{$this->trainee->id}/schedule/{$entry->id}/cancel")->assertRedirect();
        $this->assertSame(ScheduleEntryStatus::CANCELED, $entry->fresh()->status);
    }

    public function test_generate_enforces_the_92_day_limit_and_ownership(): void
    {
        $assignment = $this->assignedWithDay();

        $this->actingAs($this->coach)->post("/coach/trainees/{$this->trainee->id}/schedule/generate", [
            'assignment_id' => $assignment->id, 'from' => '2026-11-04', 'to' => '2027-06-30',
        ])->assertSessionHasErrors('to');

        $other = $this->createCoach();
        $otherTrainee = $this->createTrainee(['email_verified_at' => now()]);
        $this->linkCoach($other, $otherTrainee);
        $foreignAssignment = $this->makeAssignment($other, $otherTrainee, $this->makeProgram($other));

        // Another coach's trainee: 404 regardless of the assignment.
        $this->actingAs($this->coach)->post("/coach/trainees/{$otherTrainee->id}/schedule/generate", [
            'assignment_id' => $foreignAssignment->id, 'from' => '2026-11-04', 'to' => '2026-11-10',
        ])->assertNotFound();

        // Own trainee but someone else's assignment id.
        $this->actingAs($this->coach)->post("/coach/trainees/{$this->trainee->id}/schedule/generate", [
            'assignment_id' => $foreignAssignment->id, 'from' => '2026-11-04', 'to' => '2026-11-10',
        ])->assertNotFound();

        $this->assertSame(0, ScheduleEntry::count());
    }

    public function test_coach_cannot_view_or_cancel_schedule_of_others_trainees(): void
    {
        $other = $this->createCoach();
        $otherTrainee = $this->createTrainee(['email_verified_at' => now()]);
        $this->linkCoach($other, $otherTrainee);
        $assignment = $this->makeAssignment($other, $otherTrainee, $this->makeProgram($other));
        $entry = ScheduleEntry::create([
            'trainee_id' => $otherTrainee->id, 'workout_assignment_id' => $assignment->id,
            'workout_program_day_id' => $assignment->program->days->first()->id,
            'scheduled_date' => '2026-11-06', 'status' => 'scheduled',
        ]);

        $this->actingAs($this->coach)->get("/coach/trainees/{$otherTrainee->id}")->assertNotFound();
        $this->actingAs($this->coach)->post("/coach/trainees/{$otherTrainee->id}/schedule/{$entry->id}/cancel")->assertNotFound();
        // Own trainee id with a foreign entry id.
        $this->actingAs($this->coach)->post("/coach/trainees/{$this->trainee->id}/schedule/{$entry->id}/cancel")->assertNotFound();
        $this->assertSame(ScheduleEntryStatus::SCHEDULED, $entry->fresh()->status);
    }

    public function test_ended_relationship_blocks_trainee_page(): void
    {
        $former = $this->createTrainee(['email_verified_at' => now()]);
        $this->linkCoach($this->coach, $former, 'ended');

        $this->actingAs($this->coach)->get("/coach/trainees/{$former->id}")->assertNotFound();
    }

    public function test_trainee_page_shows_adherence_prs_and_sessions(): void
    {
        $assignment = $this->assignedWithDay();
        foreach (['2026-10-30' => 'completed', '2026-10-31' => 'missed', '2026-11-01' => 'completed'] as $date => $status) {
            ScheduleEntry::create([
                'trainee_id' => $this->trainee->id, 'workout_assignment_id' => $assignment->id,
                'workout_program_day_id' => $assignment->program->days->first()->id,
                'scheduled_date' => $date, 'status' => $status,
            ]);
        }
        $this->makeSession($this->trainee, $assignment);

        $this->actingAs($this->coach)->get("/coach/trainees/{$this->trainee->id}")
            ->assertOk()
            ->assertSee('Adherence (4 weeks)')
            ->assertSee('67%')
            ->assertSee('2 completed')
            ->assertSee('Personal Records')
            ->assertSee('Recent Workout Sessions');
    }

    public function test_trainee_page_shows_dashes_for_missing_physical_stats(): void
    {
        // D32: a profile without height/weight rendered a bare "cm / kg".
        $this->trainee->traineeProfile()->update(['height_cm' => null, 'initial_weight_kg' => null]);

        $this->actingAs($this->coach)->get("/coach/trainees/{$this->trainee->id}")
            ->assertOk()
            ->assertSee('— cm')
            ->assertSee('— kg');
    }

    // ---- Roles / subscription / CSRF ----

    /** @return list<array{0: string, 1: string}> */
    private function coachWriteRoutes(?WorkoutProgram $program = null): array
    {
        $program ??= $this->makeProgram($this->coach);

        return [
            ['post', '/coach/programs'],
            ['put', "/coach/programs/{$program->id}"],
            ['delete', "/coach/programs/{$program->id}"],
            ['post', "/coach/programs/{$program->id}/toggle-active"],
            ['post', '/coach/assignments'],
            ['post', '/coach/assignments/1/end'],
            ['post', "/coach/trainees/{$this->trainee->id}/schedule/generate"],
            ['post', "/coach/trainees/{$this->trainee->id}/schedule/1/cancel"],
        ];
    }

    public function test_trainee_and_admin_cannot_use_coach_web_routes(): void
    {
        $admin = $this->createSuperAdmin(['email_verified_at' => now()]);
        $routes = [...$this->coachWriteRoutes(), ['get', '/coach/programs'], ['get', '/coach/programs/create']];

        foreach ([$this->trainee, $admin] as $user) {
            foreach ($routes as [$method, $uri]) {
                $this->actingAs($user)->call(strtoupper($method), $uri)->assertForbidden();
            }
        }

        foreach ($routes as [$method, $uri]) {
            auth()->logout();
            $this->call(strtoupper($method), $uri)->assertRedirect('/login');
        }

        $this->assertSame(0, WorkoutProgram::where('name', 'Web Program')->count());
    }

    public function test_expired_coach_is_blocked_on_writes_but_can_read(): void
    {
        $program = $this->makeProgram($this->coach);
        $routes = $this->coachWriteRoutes($program);
        $this->expireSubscriptions($this->coach);

        foreach ($routes as [$method, $uri]) {
            $this->actingAs($this->coach)->call(strtoupper($method), $uri, $this->payload())
                ->assertRedirect(route('coach.dashboard'))
                ->assertSessionHas('error', 'Your subscription has expired. Renew your subscription to use this feature.');
        }

        $this->assertSame(1, WorkoutProgram::count());
        $this->assertSame('Foundation Strength', $program->fresh()->name);

        $this->actingAs($this->coach)->get('/coach/dashboard')->assertOk()->assertSee('coach subscription has expired');
        $this->actingAs($this->coach)->get('/coach/programs')->assertOk()->assertSee('btn-disabled', false);
        $this->actingAs($this->coach)->get("/coach/programs/{$program->id}")->assertOk();
        $this->actingAs($this->coach)->get("/coach/trainees/{$this->trainee->id}")->assertOk();
        $this->actingAs($this->coach)->get('/coach/programs/create')->assertOk();
    }

    public function test_active_coach_sees_no_subscription_banner(): void
    {
        $this->actingAs($this->coach)->get('/coach/dashboard')->assertOk()->assertDontSee('coach subscription has expired');
    }

    public function test_write_forms_are_csrf_protected(): void
    {
        $program = $this->makeProgram($this->coach);
        $this->makeAssignment($this->coach, $this->trainee, $program);

        foreach (["/coach/programs/{$program->id}", "/coach/trainees/{$this->trainee->id}", '/coach/programs/create'] as $uri) {
            $html = $this->actingAs($this->coach)->get($uri)->assertOk()->getContent();
            $forms = preg_match_all('/<form[^>]*method="POST"[^>]*>(.*?)<\/form>/is', $html, $matches);
            $this->assertGreaterThan(0, $forms, $uri);

            foreach ($matches[1] as $body) {
                $this->assertStringContainsString('name="_token"', $body, "Form without CSRF token on {$uri}");
            }
        }

        // The routes sit in the `web` group, which carries the CSRF middleware.
        $router = app('router');
        foreach (Route::getRoutes() as $route) {
            if (! str_starts_with($route->uri(), 'coach/') || in_array('GET', $route->methods(), true)) {
                continue;
            }

            $middleware = implode(',', $router->gatherRouteMiddleware($route));
            $this->assertMatchesRegularExpression('/ValidateCsrfToken|VerifyCsrfToken|PreventRequestForgery/', $middleware, $route->uri());
        }
    }
}
