<?php

namespace Tests\Concerns;

use App\Models\User;
use Illuminate\Support\Facades\Auth;
use Laravel\Sanctum\Sanctum;

/**
 * M14 journey helpers. Journeys talk to the API only through HTTP calls, as real clients do. Requires
 * CreatesUsers, CreatesTrainingData and CreatesPayments in the using class.
 */
trait JourneyHelpers
{
    /** @var array<int, string> */
    private array $journeyTokens = [];

    /** Real login (POST /auth/login) and bearer token; the factory password is "Password123". */
    protected function loginAs(User $user): static
    {
        if (! isset($this->journeyTokens[$user->id])) {
            $this->flushHeaders();
            Auth::forgetGuards();
            $response = $this->postJson('/api/v1/auth/login', [
                'email' => $user->email,
                'password' => 'Password123',
                'device_name' => 'journey-'.$user->id,
            ])->assertOk();
            $this->journeyTokens[$user->id] = (string) $response->json('data.token', $response->json('token'));
            $this->assertNotSame('', $this->journeyTokens[$user->id], 'Login must return a bearer token.');
        }

        Auth::forgetGuards();

        return $this->withToken($this->journeyTokens[$user->id]);
    }

    /** Cheaper than a login when the journey is not about authentication. */
    protected function as(?User $user): static
    {
        Auth::forgetGuards();
        $this->flushHeaders();
        if ($user !== null) {
            Sanctum::actingAs($user);
        }

        return $this;
    }

    protected function strengthProgramPayload(int $exerciseId, array $overrides = []): array
    {
        return array_merge([
            'name' => 'Journey Program',
            'description' => 'Built from the catalog.',
            'days' => [[
                'day_number' => 1,
                'name' => 'Upper',
                'exercises' => [[
                    'exercise_id' => $exerciseId,
                    'sort_order' => 1,
                    'target_sets' => 3,
                    'target_reps_min' => 8,
                    'target_reps_max' => 12,
                    'target_weight_kg' => 60,
                    'rest_seconds' => 90,
                ]],
            ]],
        ], $overrides);
    }

    protected function sessionPayload(int $assignmentId, int $exerciseId, array $overrides = []): array
    {
        return array_merge([
            'assignment_id' => $assignmentId,
            'started_at' => now()->subHours(2)->toIso8601String(),
            'completed_at' => now()->subHour()->toIso8601String(),
            'sets' => [['exercise_id' => $exerciseId, 'set_number' => 1, 'weight_kg' => 60, 'reps' => 10, 'is_completed' => true]],
        ], $overrides);
    }

    /** Trainee creates an own program over HTTP; returns [programId, assignmentId, exerciseId]. */
    protected function traineeOwnProgram(User $trainee, ?int $exerciseId = null, string $name = 'My Plan'): array
    {
        $exerciseId ??= $this->makeExercise()->id;
        $this->as($trainee);
        $program = $this->postJson('/api/v1/trainee/programs', $this->strengthProgramPayload($exerciseId, ['name' => $name]))->assertCreated();
        $assignmentId = collect($this->getJson('/api/v1/trainee/assignments')->assertOk()->json('data'))
            ->firstWhere('program.id', $program->json('data.id'))['id'];

        return [(int) $program->json('data.id'), (int) $assignmentId, $exerciseId];
    }

    /** Coach builds a program over HTTP and assigns it to the trainee; returns [programId, assignmentId, exerciseId]. */
    protected function coachProgramAssigned(User $coach, User $trainee, ?int $exerciseId = null, string $name = 'Coach Plan'): array
    {
        $exerciseId ??= $this->makeExercise(['name' => 'Coach Lift '.uniqid()])->id;
        $this->as($coach);
        $programId = (int) $this->postJson('/api/v1/coach/programs', $this->strengthProgramPayload($exerciseId, ['name' => $name]))->assertCreated()->json('data.id');
        $assignmentId = (int) $this->postJson("/api/v1/coach/programs/{$programId}/assignments", [
            'trainee_id' => $trainee->id,
            'starts_on' => now()->subDays(7)->toDateString(),
            'ends_on' => now()->addMonth()->toDateString(),
        ])->assertCreated()->json('data.id');

        return [$programId, $assignmentId, $exerciseId];
    }

    protected ?User $journeyAdmin = null;

    protected function journeyAdmin(): User
    {
        return $this->journeyAdmin ??= $this->createSuperAdmin();
    }

    /** Admin API: assign a coach to a trainee with the given services (a reason is mandatory for services). Returns the relationship id. */
    protected function adminLink(User $coach, User $trainee, array $services = ['workout', 'nutrition']): int
    {
        $this->as($this->journeyAdmin());
        $payload = ['coach_id' => $coach->id, 'trainee_id' => $trainee->id];
        if ($services !== []) {
            $payload += ['services' => $services, 'reason' => 'Journey setup'];
        }

        return (int) $this->postJson('/api/v1/admin/relationships', $payload)->assertCreated()->json('data.id');
    }

    protected function logSession(User $trainee, int $assignmentId, int $exerciseId, array $overrides = [])
    {
        $this->as($trainee);

        return $this->postJson('/api/v1/trainee/sessions', $this->sessionPayload($assignmentId, $exerciseId, $overrides));
    }

    /** @return list<int|string> */
    protected function ids($response, string $path = 'data'): array
    {
        return collect($response->json($path))->pluck('id')->all();
    }

    protected function nutritionRoutesExist(): bool
    {
        foreach (app('router')->getRoutes()->getRoutes() as $route) {
            if (str_starts_with($route->uri(), 'api/v1/') && str_contains($route->uri(), 'nutrition')) {
                return true;
            }
        }

        return false;
    }

    protected function skipUnlessNutritionRoutes(): void
    {
        if (! $this->nutritionRoutesExist()) {
            $this->markTestIncomplete('M7 nutrition API routes do not exist yet; re-enable the nutrition assertions of this journey once they ship (see docs/qa/RELEASE_QA_PLAN.md).');
        }
    }

    /** GET paths that need the coach "workout" service. */
    protected function coachWorkoutPaths(User $trainee): array
    {
        $base = "/api/v1/coach/trainees/{$trainee->id}";

        return array_map(fn ($p) => "$base/$p", ['workouts', 'cardio', 'analytics', 'achievements', 'personal-records', 'schedule?from='.now()->toDateString().'&to='.now()->addDays(6)->toDateString()]);
    }

    protected function assertCoachWorkoutAccess(User $coach, User $trainee, bool $allowed, string $note = ''): void
    {
        $this->as($coach);
        foreach ($this->coachWorkoutPaths($trainee) as $path) {
            $allowed ? $this->getJson($path)->assertOk() : $this->getJson($path)->assertForbidden();
        }
    }

    /** Nutrition GET routes under /coach/trainees/{trainee} (empty until M7 ships). */
    protected function coachNutritionGetUris(User $trainee): array
    {
        $uris = [];
        foreach (app('router')->getRoutes()->getRoutes() as $route) {
            $uri = $route->uri();
            if (in_array('GET', $route->methods(), true) && str_starts_with($uri, 'api/v1/coach/trainees/{trainee}') && str_contains($uri, 'nutrition') && substr_count($uri, '{') === 1) {
                $uris[] = '/'.str_replace('{trainee}', (string) $trainee->id, $uri);
            }
        }

        return $uris;
    }

    /** Asserts every nutrition GET route is (not) reachable for the coach. */
    protected function assertCoachNutritionAccess(User $coach, User $trainee, bool $allowed): void
    {
        $this->skipUnlessNutritionRoutes();
        $uris = $this->coachNutritionGetUris($trainee);
        if ($uris === []) {
            $this->markTestIncomplete('Nutrition routes exist but none is a parameterless coach/trainees/{trainee}/nutrition* GET; extend the journey with the real contract.');
        }
        $this->as($coach);
        foreach ($uris as $uri) {
            $status = $this->getJson($uri)->status();
            $allowed ? $this->assertLessThan(300, $status, $uri) : $this->assertSame(403, $status, $uri);
        }
    }
}
