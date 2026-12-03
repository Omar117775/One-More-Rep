<?php

namespace Tests\Feature;

use App\Http\Middleware\EnsureUserHasRole;
use App\Models\User;
use Illuminate\Routing\Route as RoutingRoute;
use Illuminate\Support\Facades\Route;
use Tests\Concerns\CreatesUsers;

/**
 * Web dashboard counterpart of J13 (docs/qa/backend-crud-matrix.md): every /admin/* and /coach/* Blade route must be
 * behind `auth` and the role gate of its prefix, and the parameterless GET pages answer each role as expected.
 * A new dashboard route without the gate fails here before it ships.
 */
class WebDashboardRoleMatrixTest extends FeatureTestCase
{
    use CreatesUsers;

    private const PREFIX_ROLE = ['admin/' => 'super_admin', 'coach/' => 'coach'];

    /** @return array<string, RoutingRoute> dashboard routes keyed "METHOD uri" */
    private function dashboardRoutes(): array
    {
        $routes = [];
        foreach (Route::getRoutes()->getRoutes() as $route) {
            foreach (array_keys(self::PREFIX_ROLE) as $prefix) {
                if (str_starts_with($route->uri(), $prefix)) {
                    $method = collect($route->methods())->first(fn ($m) => $m !== 'HEAD');
                    $routes["{$method} {$route->uri()}"] = $route;
                }
            }
        }

        return $routes;
    }

    private static function roleFor(string $uri): string
    {
        foreach (self::PREFIX_ROLE as $prefix => $role) {
            if (str_starts_with($uri, $prefix)) {
                return $role;
            }
        }

        throw new \LogicException($uri);
    }

    public function test_every_dashboard_route_carries_auth_and_its_role_gate(): void
    {
        $routes = $this->dashboardRoutes();
        $this->assertGreaterThan(100, count($routes), 'the dashboard route set looks truncated');

        foreach ($routes as $key => $route) {
            $middleware = $route->gatherMiddleware();
            $role = self::roleFor($route->uri());

            // gatherMiddleware() does not subtract withoutMiddleware(): an excluded gate must fail here too.
            $excluded = collect($route->excludedMiddleware())->map(fn ($m) => (string) $m);
            $this->assertFalse(
                $excluded->contains(fn ($m) => $m === 'auth' || str_starts_with($m, 'auth:') || str_starts_with($m, 'role') || str_contains($m, 'EnsureUserHasRole')),
                "{$key} excludes its auth or role middleware",
            );
            $this->assertTrue(
                collect($middleware)->contains(fn ($m) => $m === 'auth' || str_starts_with((string) $m, 'auth:')),
                "{$key} is missing the auth middleware",
            );
            $this->assertTrue(
                collect($middleware)->contains(fn ($m) => in_array($m, ["role:{$role}", EnsureUserHasRole::class.":{$role}"], true)),
                "{$key} is missing role:{$role}",
            );
        }
    }

    public function test_parameterless_dashboard_pages_answer_each_role(): void
    {
        $users = [
            'trainee' => $this->createTrainee(),
            'coach' => $this->createCoach(),
            'super_admin' => $this->createSuperAdmin(),
        ];
        $checked = 0;

        foreach ($this->dashboardRoutes() as $key => $route) {
            if (! str_starts_with($key, 'GET ') || str_contains($route->uri(), '{')) {
                continue;
            }
            $uri = '/'.$route->uri();
            $allowed = self::roleFor($route->uri());

            $this->app['auth']->forgetGuards();
            $this->get($uri)->assertRedirect('/login');

            foreach ($users as $role => $user) {
                /** @var User $user */
                $status = $this->actingAs($user)->get($uri)->status();
                if ($role === $allowed) {
                    // 200, or a redirect inside the dashboard (e.g. an index that forwards to a default filter).
                    $this->assertContains($status, [200, 302], "{$role} GET {$uri} got {$status}");
                } else {
                    $this->assertSame(403, $status, "{$role} GET {$uri} must be 403, got {$status}");
                }
            }
            $checked++;
        }

        $this->assertGreaterThan(20, $checked);
    }
}
