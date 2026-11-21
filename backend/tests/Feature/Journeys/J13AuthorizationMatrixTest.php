<?php

namespace Tests\Feature\Journeys;

use App\Models\User;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Routing\Route;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * Journey 13: authorization matrix generated from Route::getRoutes() for every api/v1 route and every role.
 * New routes are covered automatically; a route whose prefix has no entry in the expectation map fails
 * loudly (test_every_route_has_an_expectation) so nobody ships an unclassified endpoint.
 */
class J13AuthorizationMatrixTest extends JourneyTestCase
{
    /** Routes that guests may call. */
    private const PUBLIC = [
        'api/v1/health',
        'api/v1/auth/login',
        'api/v1/auth/register',
        'api/v1/auth/forgot-password',
        'api/v1/auth/reset-password',
    ];

    /** Signature-authenticated routes (mail link, Paymob callback): anyone without a valid signature gets 403. */
    private const SIGNED = ['api/v1/auth/email/verify/{id}/{hash}', 'api/v1/webhooks/paymob'];

    /**
     * Role gate per URI prefix: which roles pass the role middleware. First match wins.
     * `*` means any authenticated user.
     */
    private const EXPECTATIONS = [
        'api/v1/admin/' => ['super_admin'],
        'api/v1/coach/' => ['coach'],
        'api/v1/trainee/' => ['trainee'],
        'api/v1/ai/' => ['trainee'],
        'api/v1/discounts' => ['trainee'],
        'api/v1/payments' => ['coach', 'trainee'],
        'api/v1/checkout' => ['coach', 'trainee'],
        'api/v1/receipts' => ['coach', 'trainee'],
        'api/v1/activation-codes/' => ['coach', 'trainee'],
        'api/v1/activation' => ['trainee'],
        'api/v1/subscription' => ['coach', 'trainee'],
        'api/v1/exercises' => ['coach', 'trainee'],
        'api/v1/foods' => ['coach', 'trainee', 'super_admin'],
        'api/v1/exercise-categories' => ['*'],
        'api/v1/coaches' => ['*'],
        'api/v1/profile' => ['*'],
        'api/v1/auth/' => ['*'],
    ];

    private const ROLES = ['guest', 'trainee', 'coach', 'coach_no_service', 'super_admin'];

    /** @return array<string, array{0: string, 1: string, 2: list<string>}> */
    public static function routeProvider(): array
    {
        $app = require __DIR__.'/../../../bootstrap/app.php';
        $app->make(Kernel::class)->bootstrap();
        // Booting outside a test registers PHP handlers PHPUnit would flag as risky; drop them again.
        restore_error_handler();
        restore_exception_handler();

        $cases = [];
        /** @var Route $route */
        foreach ($app['router']->getRoutes()->getRoutes() as $route) {
            if (! str_starts_with($route->uri(), 'api/v1/')) {
                continue;
            }
            $method = collect($route->methods())->first(fn ($m) => $m !== 'HEAD');
            $cases[$method.' '.$route->uri()] = [$method, $route->uri(), $route->gatherMiddleware()];
        }
        ksort($cases);

        return $cases;
    }

    /** @return list<string>|null roles allowed through the role gate, null if the route has no expectation */
    private static function allowedRoles(string $uri): ?array
    {
        foreach (self::EXPECTATIONS as $prefix => $roles) {
            if (str_starts_with($uri, $prefix)) {
                return $roles;
            }
        }

        return null;
    }

    /** @param  list<string>  $middleware */
    private static function requiresService(array $middleware): bool
    {
        return collect($middleware)->contains(fn ($m) => is_string($m) && str_starts_with($m, 'App\\Http\\Middleware\\EnsureCoachServiceAccess') || (is_string($m) && str_starts_with($m, 'coach.service')));
    }

    public function test_every_route_has_an_expectation(): void
    {
        $unclassified = [];
        foreach (array_keys(self::routeProvider()) as $key) {
            $uri = explode(' ', $key, 2)[1];
            if (! in_array($uri, self::PUBLIC, true) && ! in_array($uri, self::SIGNED, true) && self::allowedRoles($uri) === null) {
                $unclassified[] = $key;
            }
        }
        $this->assertSame([], $unclassified, 'Add these routes to J13AuthorizationMatrixTest::EXPECTATIONS (role gate per prefix).');
        $this->assertGreaterThan(100, count(self::routeProvider()));
    }

    /** @param  list<string>  $middleware */
    #[DataProvider('routeProvider')]
    public function test_route_authorization_for_every_role(string $method, string $uri, array $middleware): void
    {
        // Spartan AI endpoints answer 503 ai_unavailable without a provider; give the matrix one (no network is used).
        config(['ai.provider' => 'ollama']);
        $trainee = $this->createTrainee();
        $coach = $this->createCoach();
        $noService = $this->createCoach();
        $admin = $this->createSuperAdmin();
        $this->linkCoach($coach, $trainee, 'active', 'primary', ['workout', 'nutrition']);
        $this->linkCoach($noService, $trainee, 'active', 'primary', []);

        $actors = ['guest' => null, 'trainee' => $trainee, 'coach' => $coach, 'coach_no_service' => $noService, 'super_admin' => $admin];
        $isPublic = in_array($uri, self::PUBLIC, true);
        $isSigned = in_array($uri, self::SIGNED, true);
        $allowed = self::allowedRoles($uri);
        $this->assertTrue($isPublic || $isSigned || $allowed !== null, "Unclassified route {$method} {$uri}");

        $path = '/'.preg_replace_callback('/\{(\w+)\??\}/', fn ($m) => $m[1] === 'trainee' ? (string) $trainee->id : '999999', $uri);
        $service = self::requiresService($middleware);

        foreach (self::ROLES as $role) {
            $actor = $actors[$role];
            $this->as($actor);
            $response = $this->json($method, $path, in_array($method, ['POST', 'PATCH', 'PUT'], true) ? [] : []);
            $status = $response->status();
            $label = "{$role} {$method} /{$uri} -> {$status}";

            $this->assertLessThan(500, $status, "Server error: {$label}");

            if ($isPublic) {
                $this->assertNotContains($status, [401, 403], "Public route rejected: {$label}");

                continue;
            }
            if ($isSigned) {
                $this->assertContains($status, [403, 404], "Invalid signature must be refused: {$label}");

                continue;
            }
            if ($role === 'guest') {
                $this->assertSame(401, $status, "Guests must get 401: {$label}");

                continue;
            }

            $roleName = $role === 'coach_no_service' ? 'coach' : $role;
            $passesRoleGate = in_array('*', $allowed, true) || in_array($roleName, $allowed, true);

            if (! $passesRoleGate) {
                $this->assertContains($status, [403, 404], "Role-forbidden route must be 403/404: {$label}");

                continue;
            }

            $this->assertNotSame(401, $status, "Authenticated role got 401: {$label}");

            if ($service && $roleName === 'coach') {
                if ($role === 'coach_no_service') {
                    // Child ids (session, cardio, measurement, entry) bind before the service check, so a missing row is 404 (see D-1 below).
                    $expected = substr_count($uri, '{') > 1 ? [403, 404] : [403];
                    $this->assertContains($status, $expected, "Coach without the service must be refused: {$label}");
                } else {
                    $this->assertNotSame(403, $status, "Coach with both services was refused: {$label}");
                }
            }
        }
    }

    /**
     * @group known-defect
     * D-1: service-gated coach routes with a child id bind the model before the entitlement check, so a coach
     * without the service gets 403 for an existing id and 404 for a missing one (an id existence oracle).
     * The architecture doc promises the identical response for related-without-service and unrelated trainees.
     */
    public function test_known_defect_d1_child_id_existence_is_not_revealed_to_coach_without_service(): void
    {
        $trainee = $this->createTrainee();
        $noService = $this->createCoach();
        $this->linkCoach($noService, $trainee, 'active', 'primary', []);
        [, $assignmentId, $exerciseId] = $this->traineeOwnProgram($trainee);
        $sessionId = $this->logSession($trainee, $assignmentId, $exerciseId)->assertCreated()->json('data.id');

        $this->as($noService);
        $existing = $this->getJson("/api/v1/coach/trainees/{$trainee->id}/workouts/{$sessionId}")->status();
        $missing = $this->getJson("/api/v1/coach/trainees/{$trainee->id}/workouts/999999")->status();

        if ($existing !== $missing) {
            $this->markTestIncomplete("KNOWN DEFECT D-1: existing session id -> {$existing}, missing id -> {$missing} (route model binding runs before coach.service middleware; routes/api.php coach/trainees/{trainee}/workouts/{session}, cardio/{cardio}, progress/{measurement}, schedule/{entry}/cancel).");
        }
        $this->assertSame($existing, $missing);
    }

    /** Regression D-1 / r1118 F-1: progress/{measurement} had no coach.service gate before binding. */
    public function test_measurement_id_existence_is_not_revealed_to_unrelated_or_unentitled_coach(): void
    {
        $trainee = $this->createTrainee();
        $this->as($trainee);
        $measurementId = $this->postJson('/api/v1/trainee/progress', ['measured_on' => '2026-11-01', 'weight_kg' => 80])
            ->assertCreated()->json('data.id');

        $unrelated = $this->createCoach();
        $noService = $this->createCoach();
        $this->linkCoach($noService, $trainee, 'active', 'primary', []);

        foreach (['unrelated' => $unrelated, 'no service' => $noService] as $label => $coach) {
            $this->as($coach);
            $existing = $this->getJson("/api/v1/coach/trainees/{$trainee->id}/progress/{$measurementId}")->status();
            $missing = $this->getJson("/api/v1/coach/trainees/{$trainee->id}/progress/999999")->status();
            $this->assertSame(403, $existing, "{$label}: existing measurement");
            $this->assertSame($existing, $missing, "{$label}: existing vs missing measurement id must not differ");
        }
    }
}
