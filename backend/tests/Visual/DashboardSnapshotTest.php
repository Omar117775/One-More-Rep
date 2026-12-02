<?php

namespace Tests\Visual;

use App\Enums\Enums\DiscountType;
use App\Models\AuditLog;
use App\Models\Payment;
use App\Models\User;
use Illuminate\Support\Facades\Route;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\CreatesFoods;
use Tests\Concerns\CreatesKnowledge;
use Tests\Concerns\CreatesPayments;
use Tests\Concerns\CreatesTrainingData;
use Tests\Concerns\CreatesUsers;
use Tests\Feature\FeatureTestCase;

/**
 * Visual-evidence harness (NOT part of the phpunit.xml suites).
 *
 *   SNAPSHOT_DIR=D:/FitnessApp/docs/ui/snapshots/before vendor/bin/phpunit tests/Visual/DashboardSnapshotTest.php
 *
 * Seeds synthetic data in the in-memory SQLite test database, GETs every admin and coach page and writes the
 * HTML (CSS is inline) to $SNAPSHOT_DIR/<role>-<route-name>.html. Skipped unless SNAPSHOT_DIR is set.
 */
class DashboardSnapshotTest extends FeatureTestCase
{
    use CreatesFoods;
    use CreatesKnowledge;
    use CreatesPayments;
    use CreatesTrainingData;
    use CreatesUsers;

    /** Routes that stream files rather than render a page. */
    private const SKIP_ROUTES = ['admin.payments.evidence'];

    private string $dir = '';

    /** @var array<string, int> */
    private array $ids = [];

    protected function setUp(): void
    {
        $dir = getenv('SNAPSHOT_DIR');
        if (! is_string($dir) || $dir === '') {
            $this->markTestSkipped('SNAPSHOT_DIR is not set.');
        }
        parent::setUp();

        $this->dir = rtrim($dir, '/\\');
        if (! is_dir($this->dir)) {
            mkdir($this->dir, 0755, true);
        }

        // SNAPSHOT_LOCALE=ar|en renders every page in that dashboard language (SetWebLocale reads this default
        // per request; phpunit.xml pins English for the regular suites).
        $locale = getenv('SNAPSHOT_LOCALE');
        if (in_array($locale, ['ar', 'en'], true)) {
            config(['app.dashboard_locale' => $locale]);
        }
    }

    /** Renders the callback's requests with the given dashboard language, then restores the previous one. */
    private function inLocale(string $locale, callable $render): void
    {
        $previous = config('app.dashboard_locale');
        config(['app.dashboard_locale' => $locale]);
        try {
            $render();
        } finally {
            config(['app.dashboard_locale' => $previous]);
        }
    }

    private function write(string $name, string $html): void
    {
        file_put_contents($this->dir.'/'.$name.'.html', $html);
    }

    /** @return array<string, User> */
    private function seedData(): array
    {
        $admin = $this->createSuperAdmin(['name' => 'Alex Admin', 'email' => 'admin@example.test', 'email_verified_at' => now()]);
        $coach = $this->createCoach(['name' => 'Casey Coach', 'email' => 'coach@example.test', 'email_verified_at' => now()]);
        $t1 = $this->createTrainee(['name' => 'Taylor Trainee', 'email' => 'taylor@example.test', 'email_verified_at' => now()]);
        $t2 = $this->createTrainee([
            'name' => 'Bartholomew-Maximilian Featherstonehaugh-Wolfeschlegelsteinhausenbergerdorff the Third',
            'email' => 'extremely.long.email.address.for.layout.testing.purposes.only.0123456789@subdomain-with-a-very-long-name.example-company-international.org',
            'email_verified_at' => now(),
        ]);
        $t3 = $this->createTrainee(['name' => 'Jordan Pending', 'email' => 'jordan@example.test', 'email_verified_at' => now(), 'is_active' => false]);

        $rel1 = $this->linkCoach($coach, $t1);
        $this->linkCoach($coach, $t2);
        $this->linkCoach($coach, $t3, 'pending');
        $ended = $this->createTrainee(['name' => 'Eli Ended', 'email' => 'eli@example.test', 'email_verified_at' => now()]);
        $this->linkCoach($coach, $ended, 'ended');

        $exercise = $this->makeExercise(['created_by' => $coach->id, 'is_public' => false]);
        $program = $this->makeProgram($coach, $exercise);
        $this->makeAssignment($coach, $t1, $program);

        // Plans, batch, payment, receipt (through the API, like the feature tests).
        Sanctum::actingAs($admin);
        $planId = $this->postJson('/api/v1/admin/subscription-plans', [
            'name' => 'Starter 30', 'description' => 'Thirty days.', 'account_type' => 'trainee',
            'duration_unit' => 'days', 'duration_value' => 30, 'price_minor' => 50000,
            'payment_instructions' => 'Pay 500 EGP by Vodafone Cash.', 'includes_workout' => true, 'includes_nutrition' => true,
        ])->assertCreated()->json('data.id');
        $this->postJson('/api/v1/admin/subscription-plans', [
            'name' => 'Coach Pro 90', 'account_type' => 'coach', 'duration_unit' => 'days', 'duration_value' => 90, 'price_minor' => 150000,
        ]);
        $batchId = $this->postJson('/api/v1/admin/activation-batches', ['plan_id' => $planId, 'quantity' => 4, 'expires_in_days' => 30, 'note' => 'Launch batch'])
            ->assertCreated()->json('data.id');

        $plan = $this->makePlan('trainee', ['price_minor' => 65000]);
        $discount = $this->createDiscount($admin, $t1, ['amount_minor' => 15000]);
        $receiptId = $this->submitAndApprove($admin, $t1, $plan, ['discount_id' => $discount->id])->assertOk()->json('data.receipt.id');
        $this->submitPayment($t2, $plan)->assertCreated();
        $this->createDiscount($admin, $t2, ['type' => DiscountType::PERCENT, 'percent_bp' => 2000]);

        // Nutrition plan by the coach.
        Sanctum::actingAs($coach);
        $nutritionId = $this->postJson('/api/v1/coach/trainees/'.$t1->id.'/nutrition-plans', [
            'title' => 'Cutting plan', 'notes' => 'Private note',
            'days' => [['day_of_week' => null, 'meals' => [[
                'name' => 'Breakfast', 'meal_time' => '08:00', 'sort_order' => 0,
                'items' => [['food_name' => 'Oats', 'quantity' => 80.5, 'unit' => 'g', 'kcal' => 300.55, 'protein_g' => 10.25, 'carbs_g' => 50.5, 'fat_g' => 5.1]],
            ]]]],
        ])->assertCreated()->json('data.id');

        $food = $this->makeFood(['name_en' => 'Grilled chicken breast']);
        $this->makeAlias($food, 'chicken', 'en', 'pending');
        $this->makePortion($food, '1 piece', 120, true);

        $this->useFakeEmbedder();
        $source = $this->makeSource(['title' => 'Sports Nutrition Handbook'], $admin->id);
        $doc = $this->makeDocument($source, ['Protein supports muscle repair.', 'Hydration matters.'], 'indexed', [], true, $admin->id);

        foreach (['user.created', 'subscription.plan_created', 'payment.approved', 'relationship.ended'] as $i => $action) {
            AuditLog::create(['actor_user_id' => $admin->id, 'action' => $action, 'entity_type' => 'user', 'entity_id' => $t1->id, 'metadata' => ['note' => 'synthetic #'.$i], 'created_at' => now()->subMinutes($i)]);
        }

        $this->ids = [
            'admin' => $admin->id, 'coach' => $coach->id, 'trainee' => $t1->id, 'long' => $t2->id,
            'exercise' => $exercise->id, 'program' => $program->id, 'plan' => (int) $planId, 'batch' => (int) $batchId,
            'receipt' => (int) $receiptId, 'payment' => (int) Payment::query()->orderBy('id')->value('id'),
            'nutrition' => (int) $nutritionId, 'food' => $food->id, 'source' => $source->id, 'doc' => $doc->id,
            'relationship' => $rel1->id,
        ];

        return ['admin' => $admin, 'coach' => $coach, 't1' => $t1, 't2' => $t2];
    }

    /** @return array<string, int|string> */
    private function params(\Illuminate\Routing\Route $route): array
    {
        $name = (string) $route->getName();
        $i = $this->ids;
        $byName = [
            'admin.users.show' => ['id' => $i['trainee']], 'admin.users.activation' => ['id' => $i['trainee']],
            'admin.exercises.edit' => ['id' => $i['exercise']],
            'admin.knowledge.show' => ['id' => $i['source']], 'admin.knowledge.documents.show' => ['id' => $i['doc']],
            'admin.foods.show' => ['id' => $i['food']], 'admin.foods.edit' => ['id' => $i['food']],
            'admin.nutrition.show' => ['id' => $i['nutrition']],
            'admin.subscription-plans.show' => ['id' => $i['plan']], 'admin.subscription-plans.edit' => ['id' => $i['plan']],
            'admin.payments.show' => ['id' => $i['payment']], 'admin.receipts.show' => ['id' => $i['receipt']],
            'admin.activation-batches.show' => ['id' => $i['batch']],
            'coach.trainees.show' => ['trainee' => $i['trainee']], 'coach.nutrition.create' => ['trainee' => $i['trainee']],
            'coach.nutrition.edit' => ['trainee' => $i['trainee'], 'plan' => $i['nutrition']],
            'coach.programs.show' => ['id' => $i['program']], 'coach.programs.edit' => ['id' => $i['program']],
        ];

        if ($route->parameterNames() === []) {
            return [];
        }

        // Routes added after this harness was written (e.g. the mock checkout pages) have no synthetic record yet:
        // they are listed in _unmapped-routes.txt instead of aborting the whole run.
        return $byName[$name] ?? throw new \OutOfBoundsException($name);
    }

    public function test_write_dashboard_snapshots(): void
    {
        $users = $this->seedData();
        $count = 0;

        foreach (Route::getRoutes()->getRoutesByMethod()['GET'] ?? [] as $route) {
            $name = (string) $route->getName();
            $role = str_starts_with($name, 'admin.') ? 'admin' : (str_starts_with($name, 'coach.') ? 'coach' : null);
            if ($role === null || in_array($name, self::SKIP_ROUTES, true)) {
                continue;
            }
            $actor = $role === 'admin' ? $users['admin'] : $users['coach'];
            try {
                $params = $this->params($route);
            } catch (\OutOfBoundsException) {
                file_put_contents($this->dir.'/_unmapped-routes.txt', $name.PHP_EOL, FILE_APPEND);

                continue;
            }
            $response = $this->actingAs($actor)->get(route($name, $params));
            $response->assertOk();
            $this->write($role.'-'.substr($name, strlen($role) + 1), $response->getContent());
            $count++;
        }

        // Long-name detail pages.
        $this->write('admin-users.show-longname', $this->actingAs($users['admin'])->get(route('admin.users.show', $this->ids['long']))->assertOk()->getContent());
        $this->write('coach-trainees.show-longname', $this->actingAs($users['coach'])->get(route('coach.trainees.show', $this->ids['long']))->assertOk()->getContent());

        // RTL (the dashboard language is applied per request by SetWebLocale).
        $this->inLocale('ar', function () use ($users) {
            $this->write('admin-users-rtl', $this->actingAs($users['admin'])->get(route('admin.users'))->assertOk()->getContent());
            $this->write('admin-dashboard-rtl', $this->actingAs($users['admin'])->get(route('admin.dashboard'))->assertOk()->getContent());
            $this->write('coach-dashboard-rtl', $this->actingAs($users['coach'])->get(route('coach.dashboard'))->assertOk()->getContent());
            $this->write('coach-programs.edit-rtl', $this->actingAs($users['coach'])->get(route('coach.programs.edit', $this->ids['program']))->assertOk()->getContent());
        });

        // Mobile drawer open state (the JS toggle only adds this body class).
        foreach (['admin' => 'admin.dashboard', 'coach' => 'coach.dashboard'] as $role => $routeName) {
            $html = $this->actingAs($users[$role])->get(route($routeName))->assertOk()->getContent();
            $this->write($role.'-dashboard-drawer', str_replace('<body>', '<body class="nav-open">', $html));
        }

        // Errors (authenticated).
        $this->write('trainee-403', $this->actingAs($users['t1'])->get('/admin/dashboard')->assertForbidden()->getContent());
        $this->write('admin-404', $this->actingAs($users['admin'])->get('/admin/does-not-exist')->assertNotFound()->getContent());

        // Guest pages.
        $this->app['auth']->forgetGuards();
        $this->write('guest-login', $this->get('/login')->assertOk()->getContent());
        $this->write('guest-forgot-password', $this->get('/forgot-password')->assertOk()->getContent());
        $this->write('guest-reset-password', $this->get('/reset-password/sample-token?email=a@example.test')->assertOk()->getContent());
        $this->write('guest-account-delete', $this->get('/account/delete')->assertOk()->getContent());
        $this->inLocale('ar', fn () => $this->write('guest-login-rtl', $this->get('/login')->assertOk()->getContent()));

        $this->assertGreaterThan(30, $count);
    }
}
