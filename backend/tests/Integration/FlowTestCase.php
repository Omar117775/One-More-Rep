<?php

namespace Tests\Integration;

use App\Enums\Enums\CoachService;
use App\Models\SubscriptionPlan;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Auth;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\CreatesPayments;
use Tests\Concerns\CreatesTrainingData;
use Tests\Concerns\CreatesUsers;

/**
 * Base for PostgreSQL flow tests: real HTTP requests and real services on the isolated test database,
 * reusing the fixture traits of the SQLite suite. Run with `vendor/bin/phpunit -c phpunit.integration.xml`.
 */
abstract class FlowTestCase extends IntegrationTestCase
{
    use CreatesPayments;
    use CreatesTrainingData;
    use CreatesUsers;

    protected bool $autoSubscribe = false;

    protected function setUp(): void
    {
        parent::setUp();

        // Midday UTC keeps the business date and the Cairo date equal.
        $this->travelTo(CarbonImmutable::parse('2026-11-04 12:00:00', 'UTC'));
    }

    protected function as(User $user): static
    {
        Auth::forgetGuards();
        $this->flushHeaders();
        Sanctum::actingAs($user);

        return $this;
    }

    protected function servicePlan(int $adminId, string $service = 'workout', array $overrides = []): SubscriptionPlan
    {
        $plan = $this->makePlan('trainee', array_merge(['created_by' => $adminId, 'price_minor' => 50000], $overrides));
        $plan->service = CoachService::from($service);
        $plan->save();

        return $plan;
    }

    protected function pgPlan(int $adminId, array $overrides = []): SubscriptionPlan
    {
        return $this->makePlan('trainee', array_merge(['created_by' => $adminId], $overrides));
    }

    /** Admin API: link coach and trainee (optionally with services); returns the relationship id. */
    protected function adminLink(User $admin, User $coach, User $trainee, array $services = []): int
    {
        $payload = ['coach_id' => $coach->id, 'trainee_id' => $trainee->id];
        if ($services !== []) {
            $payload += ['services' => $services, 'reason' => 'Flow setup'];
        }

        return (int) $this->as($admin)->postJson('/api/v1/admin/relationships', $payload)->assertCreated()->json('data.id');
    }
}
