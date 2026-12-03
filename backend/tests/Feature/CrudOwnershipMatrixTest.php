<?php

namespace Tests\Feature;

use App\Models\BodyMeasurement;
use App\Models\User;
use Carbon\CarbonImmutable;
use Tests\Concerns\CreatesFoods;
use Tests\Concerns\FakesAi;
use Tests\Feature\Journeys\JourneyTestCase;

/**
 * Object-level CRUD matrix (docs/qa/backend-crud-matrix.md). J13 proves the role gate per route; this test proves
 * ownership behind the gate: a record created by trainee A cannot be read, changed or deleted by trainee B or by a
 * coach who is not (or no longer) assigned to A, while A keeps full CRUD on it.
 */
class CrudOwnershipMatrixTest extends JourneyTestCase
{
    use CreatesFoods;
    use FakesAi;

    private User $owner;

    private User $intruder;

    /** @var array<string, array{show: string, update: ?array{0: string, 1: array}, delete: ?string, index: string}> */
    private array $records = [];

    protected function setUp(): void
    {
        parent::setUp();

        $this->enableGroq(); // conversations are only created while an AI provider is configured (no request is sent here)
        $this->owner = $this->createTrainee();
        $this->intruder = $this->createTrainee();
        $this->records = $this->seedOwnerRecords($this->owner);
    }

    /** Creates one record of every trainee-owned resource for $trainee; returns the routes that address it. */
    private function seedOwnerRecords(User $trainee): array
    {
        $cardio = $this->makeCardio($trainee);
        $measurement = BodyMeasurement::create([
            'trainee_id' => $trainee->id, 'weight_kg' => 82.5, 'measured_on' => now()->subDay()->toDateString(),
        ]);
        [$programId, $assignmentId, $exerciseId] = $this->traineeOwnProgram($trainee);
        $sessionId = (int) $this->logSession($trainee, $assignmentId, $exerciseId)->assertCreated()->json('data.id');

        $this->as($trainee);
        $food = $this->makeFood(['name_en' => 'Rice, white, cooked', 'kcal' => 130, 'protein_g' => 2.7, 'carbs_g' => 28, 'fat_g' => 0.3]);
        $entryId = (int) $this->postJson('/api/v1/trainee/food-log', ['food_id' => $food->id, 'grams' => 150, 'meal' => 'lunch'])
            ->assertCreated()->json('data.id');
        $planId = (int) $this->postJson('/api/v1/trainee/nutrition-plans', ['title' => 'Mine', 'days' => $this->nutritionDays()])
            ->assertCreated()->json('data.id');
        $customId = (int) $this->postJson('/api/v1/trainee/exercises/custom', ['name' => 'Owner Custom Lift'])
            ->assertCreated()->json('data.id');
        $conversationId = (int) $this->postJson('/api/v1/ai/conversations', [])->assertCreated()->json('data.id');

        return [
            'cardio' => [
                'show' => "/api/v1/trainee/cardio/{$cardio->id}",
                'update' => ["/api/v1/trainee/cardio/{$cardio->id}", ['duration_seconds' => 60]],
                'delete' => "/api/v1/trainee/cardio/{$cardio->id}",
                'index' => '/api/v1/trainee/cardio',
                'id' => $cardio->id,
            ],
            'progress' => [
                'show' => "/api/v1/trainee/progress/{$measurement->id}",
                'update' => ["/api/v1/trainee/progress/{$measurement->id}", ['weight_kg' => 50]],
                'delete' => "/api/v1/trainee/progress/{$measurement->id}",
                'index' => '/api/v1/trainee/progress',
                'id' => $measurement->id,
            ],
            'program' => [
                'show' => "/api/v1/trainee/programs/{$programId}",
                'update' => ["/api/v1/trainee/programs/{$programId}", ['name' => 'Hijacked']],
                'delete' => "/api/v1/trainee/programs/{$programId}",
                'index' => '/api/v1/trainee/programs',
                'id' => $programId,
            ],
            'assignment' => [
                'show' => "/api/v1/trainee/assignments/{$assignmentId}",
                'update' => null,
                'delete' => null,
                'index' => '/api/v1/trainee/assignments',
                'id' => $assignmentId,
            ],
            'session' => [
                'show' => "/api/v1/trainee/sessions/{$sessionId}",
                'update' => ["/api/v1/trainee/sessions/{$sessionId}", ['notes' => 'Hijacked']],
                'delete' => "/api/v1/trainee/sessions/{$sessionId}",
                'index' => '/api/v1/trainee/sessions',
                'id' => $sessionId,
            ],
            'food-log' => [
                'show' => null,
                'update' => ["/api/v1/trainee/food-log/{$entryId}", ['grams' => 10]],
                'delete' => "/api/v1/trainee/food-log/{$entryId}",
                'index' => '/api/v1/trainee/food-log?date='.now()->toDateString(),
                'path' => 'data.entries',
                'id' => $entryId,
            ],
            'nutrition-plan' => [
                'show' => "/api/v1/trainee/nutrition-plans/{$planId}",
                'update' => ["/api/v1/trainee/nutrition-plans/{$planId}", ['title' => 'Hijacked']],
                'delete' => "/api/v1/trainee/nutrition-plans/{$planId}",
                'index' => '/api/v1/trainee/nutrition-plans',
                'id' => $planId,
            ],
            'custom-exercise' => [
                'show' => null,
                'update' => ["/api/v1/trainee/exercises/custom/{$customId}", ['name' => 'Hijacked Lift']],
                'delete' => "/api/v1/trainee/exercises/custom/{$customId}",
                'index' => '/api/v1/trainee/exercises/custom',
                'id' => $customId,
            ],
            'ai-conversation' => [
                'show' => "/api/v1/ai/conversations/{$conversationId}",
                'update' => null,
                'delete' => "/api/v1/ai/conversations/{$conversationId}",
                'index' => '/api/v1/ai/conversations',
                'id' => $conversationId,
            ],
        ];
    }

    private function nutritionDays(): array
    {
        return [['day_of_week' => null, 'meals' => [['name' => 'Breakfast', 'items' => [
            ['food_name' => 'Oats', 'quantity' => 80, 'unit' => 'g', 'kcal' => 300],
        ]]]]];
    }

    /** Object-level denial: a foreign id must look exactly like a missing one (no 403 existence oracle). */
    private function assertForeignIsNotFound(int $status, string $what): void
    {
        $this->assertSame(404, $status, "{$what} must be 404 (foreign = missing), got {$status}.");
    }

    private function assertDenied(int $status, string $what): void
    {
        $this->assertContains($status, [403, 404], "{$what} must be denied (403/404), got {$status}.");
    }

    public function test_another_trainee_cannot_read_update_or_delete_owned_records(): void
    {
        // Control: trainee B passes every subscription/feature gate, so the denials below come from the ownership check.
        $own = $this->seedOwnerRecords($this->intruder);
        $this->as($this->intruder);
        foreach ($own as $resource => $r) {
            if ($r['update'] !== null) {
                $status = $this->patchJson($r['update'][0], $r['update'][1])->status();
                $this->assertLessThan(300, $status, "control: trainee B PATCH own {$resource} got {$status}");
            }
        }

        foreach ($this->records as $resource => $r) {
            if ($r['show'] !== null) {
                $this->assertForeignIsNotFound($this->getJson($r['show'])->status(), "trainee B GET {$resource}");
            }
            if ($r['update'] !== null) {
                $this->assertForeignIsNotFound($this->patchJson($r['update'][0], $r['update'][1])->status(), "trainee B PATCH {$resource}");
            }
            if ($r['delete'] !== null) {
                $this->assertForeignIsNotFound($this->deleteJson($r['delete'])->status(), "trainee B DELETE {$resource}");
            }
        }

        // Nothing was changed or removed: the owner still reads every record.
        $this->as($this->owner);
        foreach ($this->records as $resource => $r) {
            if ($r['show'] !== null) {
                $this->getJson($r['show'])->assertOk();
            }
            $this->assertContains($r['id'], $this->ids($this->getJson($r['index'])->assertOk(), $r['path'] ?? 'data'), "{$resource} survives the intruder.");
        }
        $this->getJson($this->records['program']['show'])->assertJsonPath('data.name', 'My Plan');
    }

    public function test_index_endpoints_list_only_the_callers_records(): void
    {
        $this->as($this->intruder);

        foreach ($this->records as $resource => $r) {
            $this->assertNotContains($r['id'], $this->ids($this->getJson($r['index'])->assertOk(), $r['path'] ?? 'data'), "trainee B index of {$resource} leaks A's record.");
        }
    }

    public function test_owner_has_full_crud_on_own_records(): void
    {
        $this->as($this->owner);

        foreach ($this->records as $resource => $r) {
            if ($r['update'] !== null) {
                $status = $this->patchJson($r['update'][0], $r['update'][1])->status();
                $this->assertLessThan(300, $status, "owner PATCH {$resource} got {$status}");
            }
        }

        // Sessions first: a program with logged history may legitimately refuse deletion.
        foreach (['session', 'cardio', 'progress', 'food-log', 'nutrition-plan', 'custom-exercise', 'ai-conversation'] as $resource) {
            $r = $this->records[$resource];
            $status = $this->deleteJson($r['delete'])->status();
            $this->assertLessThan(300, $status, "owner DELETE {$resource} got {$status}");
            $this->assertNotContains($r['id'], $this->ids($this->getJson($r['index'])->assertOk(), $r['path'] ?? 'data'), "{$resource} is gone after delete.");
        }
    }

    /** Every GET under /coach/trainees/{trainee}, with real child ids where the route has one. */
    private function coachReadUris(User $coach, User $trainee): array
    {
        $from = now()->toDateString();
        $to = now()->addDays(6)->toDateString();
        $base = "/api/v1/coach/trainees/{$trainee->id}";
        // A coach sees cardio only when it was logged against one of the coach's own programs (by design).
        $program = $this->makeProgram($coach);
        $cardio = $this->makeCoachCardio($trainee, $program);
        $session = $this->makeSession($trainee, $this->makeAssignment($coach, $trainee, $program));
        $measurement = BodyMeasurement::create(['trainee_id' => $trainee->id, 'weight_kg' => 80, 'measured_on' => now()->toDateString()]);

        return [
            $base,
            "{$base}/achievements",
            "{$base}/analytics",
            "{$base}/cardio",
            "{$base}/cardio/{$cardio->id}",
            "{$base}/nutrition-plans",
            "{$base}/personal-records",
            "{$base}/progress",
            "{$base}/progress/{$measurement->id}",
            "{$base}/schedule?from={$from}&to={$to}",
            "{$base}/workouts",
            "{$base}/workouts/{$session->id}",
        ];
    }

    public function test_unassigned_coach_cannot_reach_any_trainee_subresource(): void
    {
        $coach = $this->createCoach();
        $uris = $this->coachReadUris($coach, $this->owner);

        $this->as($coach);
        foreach ($uris as $uri) {
            $this->assertDenied($this->getJson($uri)->status(), "unassigned coach GET {$uri}");
        }
        $this->assertDenied(
            $this->postJson("/api/v1/coach/trainees/{$this->owner->id}/nutrition-plans", ['title' => 'X', 'days' => $this->nutritionDays()])->status(),
            'unassigned coach POST nutrition plan',
        );
        $this->assertDenied(
            $this->postJson("/api/v1/coach/trainees/{$this->owner->id}/schedule/generate", [])->status(),
            'unassigned coach POST schedule/generate',
        );
    }

    public function test_assigned_coach_reads_trainee_and_loses_access_when_the_link_ends(): void
    {
        $coach = $this->createCoach();
        $relationship = $this->linkCoach($coach, $this->owner);
        $uris = $this->coachReadUris($coach, $this->owner);

        $this->as($coach);
        foreach ($uris as $uri) {
            $this->assertSame(200, $this->getJson($uri)->status(), "assigned coach GET {$uri}");
        }

        // Privacy inside an active link: sessions/cardio of the trainee's OWN program stay hidden from the coach.
        $this->assertDenied($this->getJson("/api/v1/coach/trainees/{$this->owner->id}/workouts/{$this->records['session']['id']}")->status(), 'coach GET trainee-own session');
        $this->assertDenied($this->getJson("/api/v1/coach/trainees/{$this->owner->id}/cardio/{$this->records['cardio']['id']}")->status(), 'coach GET trainee-own cardio');

        $relationship->forceFill(['status' => 'ended', 'ended_at' => now()])->save();

        $this->as($coach);
        foreach ($uris as $uri) {
            $this->assertDenied($this->getJson($uri)->status(), "ended coach GET {$uri}");
        }
    }

    public function test_coach_cannot_reach_another_coachs_trainee_or_child_record_by_id(): void
    {
        $coachA = $this->createCoach();
        $coachB = $this->createCoach();
        $this->linkCoach($coachA, $this->owner);
        $this->linkCoach($coachB, $this->intruder);
        $planId = (int) $this->as($coachA)
            ->postJson("/api/v1/coach/trainees/{$this->owner->id}/nutrition-plans", ['title' => 'A plan', 'days' => $this->nutritionDays()])
            ->assertCreated()->json('data.id');
        // Records coach A really can see (coach A's own program), so the denials below prove cross-trainee isolation.
        $program = $this->makeProgram($coachA);
        $cardio = $this->makeCoachCardio($this->owner, $program);
        $session = $this->makeSession($this->owner, $this->makeAssignment($coachA, $this->owner, $program));
        $this->as($coachA);
        $this->getJson("/api/v1/coach/trainees/{$this->owner->id}/workouts/{$session->id}")->assertOk();
        $this->getJson("/api/v1/coach/trainees/{$this->owner->id}/cardio/{$cardio->id}")->assertOk();

        $this->as($coachB);
        $this->getJson("/api/v1/coach/trainees/{$this->intruder->id}")->assertOk(); // control: coach B is a working coach
        $this->assertDenied($this->getJson("/api/v1/coach/trainees/{$this->owner->id}")->status(), 'coach B GET A trainee');
        // Own trainee in the path, foreign child id: must not resolve across trainees.
        $own = "/api/v1/coach/trainees/{$this->intruder->id}";
        $this->assertForeignIsNotFound($this->getJson("{$own}/nutrition-plans/{$planId}")->status(), 'coach B GET foreign plan via own trainee');
        $this->assertForeignIsNotFound($this->patchJson("{$own}/nutrition-plans/{$planId}", ['title' => 'Hijack'])->status(), 'coach B PATCH foreign plan');
        $this->assertForeignIsNotFound($this->deleteJson("{$own}/nutrition-plans/{$planId}")->status(), 'coach B DELETE foreign plan');
        $this->assertForeignIsNotFound($this->postJson("{$own}/nutrition-plans/{$planId}/activate")->status(), 'coach B activate foreign plan');
        $this->assertForeignIsNotFound($this->postJson("{$own}/nutrition-plans/{$planId}/deactivate")->status(), 'coach B deactivate foreign plan');
        $this->assertForeignIsNotFound($this->getJson("{$own}/workouts/{$session->id}")->status(), 'coach B GET foreign session');
        $this->assertForeignIsNotFound($this->getJson("{$own}/cardio/{$cardio->id}")->status(), 'coach B GET foreign cardio');
        $this->assertForeignIsNotFound($this->getJson("{$own}/progress/{$this->records['progress']['id']}")->status(), 'coach B GET foreign measurement');

        $this->as($coachA)->getJson("/api/v1/coach/trainees/{$this->owner->id}/nutrition-plans/{$planId}")->assertOk()->assertJsonPath('data.title', 'A plan');
    }

    public function test_coach_programs_are_private_to_their_author(): void
    {
        $author = $this->createCoach();
        $other = $this->createCoach();
        $this->linkCoach($author, $this->owner);
        $this->linkCoach($other, $this->intruder);
        [$programId] = $this->coachProgramAssigned($author, $this->owner);

        $this->as($other);
        $this->assertNotContains($programId, $this->ids($this->getJson('/api/v1/coach/programs')->assertOk()));
        $this->assertDenied($this->getJson("/api/v1/coach/programs/{$programId}")->status(), 'coach GET foreign program');
        $this->assertDenied($this->patchJson("/api/v1/coach/programs/{$programId}", ['name' => 'Hijack'])->status(), 'coach PATCH foreign program');
        $this->assertDenied($this->deleteJson("/api/v1/coach/programs/{$programId}")->status(), 'coach DELETE foreign program');
        $this->assertDenied($this->postJson("/api/v1/coach/programs/{$programId}/assignments", [
            'trainee_id' => $this->intruder->id, 'starts_on' => now()->toDateString(), 'ends_on' => now()->addMonth()->toDateString(),
        ])->status(), 'coach assigns foreign program');

        $this->as($author)->getJson("/api/v1/coach/programs/{$programId}")->assertOk();
    }

    public function test_trainee_cannot_read_coach_or_admin_resources_by_id(): void
    {
        $coach = $this->createCoach();
        $this->linkCoach($coach, $this->intruder);
        [$programId, $assignmentId] = $this->coachProgramAssigned($coach, $this->intruder);

        $this->as($this->owner);
        $this->assertDenied($this->getJson("/api/v1/coach/programs/{$programId}")->status(), 'trainee GET coach program');
        $this->assertDenied($this->getJson("/api/v1/trainee/assignments/{$assignmentId}")->status(), 'trainee GET foreign assignment');
        $this->assertDenied($this->getJson("/api/v1/admin/users/{$this->intruder->id}/subscriptions")->status(), 'trainee GET admin user subscriptions');

        // A role supplied by the client is never trusted.
        $this->patchJson('/api/v1/profile', ['role' => 'super_admin', 'roles' => ['super_admin']]);
        $this->assertFalse($this->owner->fresh()->hasRole('super_admin'), 'role escalation via profile');
    }

    public function test_super_admin_cannot_use_the_trainee_private_api(): void
    {
        // Admin catalog CRUD is covered by AdminExerciseLibraryTest / FoodAdminTest; here: no back door to private records.
        $this->as($this->createSuperAdmin());
        foreach ($this->records as $resource => $r) {
            if ($r['show'] !== null) {
                $this->assertDenied($this->getJson($r['show'])->status(), "super_admin GET trainee {$resource}");
            }
            if ($r['update'] !== null) {
                $this->assertDenied($this->patchJson($r['update'][0], $r['update'][1])->status(), "super_admin PATCH trainee {$resource}");
            }
            if ($r['delete'] !== null) {
                $this->assertDenied($this->deleteJson($r['delete'])->status(), "super_admin DELETE trainee {$resource}");
            }
            $this->assertDenied($this->getJson($r['index'])->status(), "super_admin index trainee {$resource}");
        }
    }

    protected function tearDown(): void
    {
        CarbonImmutable::setTestNow();
        parent::tearDown();
    }
}
