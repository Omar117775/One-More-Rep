<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\NutritionPlan;
use App\Models\Role;
use App\Models\Subscription;
use App\Models\SubscriptionPlan;
use App\Models\User;
use App\Services\Nutrition\NutritionPlanService;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\CreatesFoods;
use Tests\Concerns\CreatesUsers;

class QaProvisionHostedTraineeCommandTest extends FeatureTestCase
{
    use CreatesFoods;
    use CreatesUsers;

    private string $path;

    private User $admin;

    private SubscriptionPlan $plan;

    protected function setUp(): void
    {
        parent::setUp();
        $this->path = sys_get_temp_dir().DIRECTORY_SEPARATOR.'omr-hosted-qa-'.bin2hex(random_bytes(6)).'.json';
        $this->setHost('ep-test.eu-central-1.aws.neon.tech');
        $this->admin = $this->createSuperAdmin(['email' => 'owner@example.test']);
        Role::firstOrCreate(['name' => 'trainee']);
        $this->plan = $this->makePlan('trainee', ['name' => 'Real plan']);
    }

    private function setHost(string $host): void
    {
        config(['database.connections.'.config('database.default').'.host' => $host]);
    }

    protected function tearDown(): void
    {
        @unlink($this->path);
        parent::tearDown();
    }

    private function run_(array $overrides = [], bool $apply = true): int
    {
        $args = array_merge([
            '--granted-by' => 'owner@example.test',
            '--plan' => (string) $this->plan->id,
            '--tag' => 'abc123',
            '--credentials' => $this->path,
            '--confirm-database' => DB::connection()->getDatabaseName(),
            '--confirm-host' => 'ep-test.eu-central-1.aws.neon.tech',
        ], $overrides);
        if ($apply) {
            $args['--apply'] = true;
        }

        return Artisan::call('qa:provision-hosted-trainee', array_filter($args, fn ($v) => $v !== null));
    }

    private function assertNothingWritten(int $users = 1): void
    {
        $this->assertSame($users, User::count());
        $this->assertSame(0, NutritionPlan::count());
        $this->assertSame(1, SubscriptionPlan::count());
        $this->assertFileDoesNotExist($this->path);
    }

    private function seedFoods(): void
    {
        $this->makeFood(['name_en' => 'Egg, whole, raw']);
        $this->makeFood(['name_en' => 'Eggplant']);
        $this->makeFood(['name_en' => 'Chicken breast, cooked']);
        $this->makeFood(['name_en' => 'Rice']);
    }

    public function test_dry_run_writes_nothing(): void
    {
        $this->assertSame(0, $this->run_(apply: false));
        $this->assertStringContainsString('Dry run', Artisan::output());
        $this->assertNothingWritten();
        $this->assertSame(0, AuditLog::where('action', 'qa_fixture.trainee_provisioned')->count());
    }

    public function test_apply_without_matching_confirm_database_is_refused(): void
    {
        foreach (['wrong_db', null] as $confirm) {
            $this->assertSame(1, $this->run_(['--confirm-database' => $confirm]));
            $this->assertStringContainsString('--confirm-database', Artisan::output());
        }
        $this->assertNothingWritten();
    }

    public function test_refuses_existing_email_without_touching_it(): void
    {
        $existing = $this->createTrainee(['email' => 'qa-trainee-abc123@onemorerep.fit', 'name' => 'Pre-existing']);
        $hash = $existing->password;

        $this->assertSame(1, $this->run_());
        $this->assertStringContainsString('already exists', Artisan::output());
        $this->assertSame($hash, $existing->fresh()->password);
        $this->assertSame('Pre-existing', $existing->fresh()->name);
        $this->assertSame(0, NutritionPlan::count());
        $this->assertFileDoesNotExist($this->path);
    }

    public function test_refuses_missing_invalid_or_non_super_admin_granted_by(): void
    {
        $trainee = $this->createTrainee(['email' => 'trainee@example.test']);
        $inactive = $this->createSuperAdmin(['email' => 'inactive@example.test', 'is_active' => false]);

        foreach ([null, 'nobody@example.test', $trainee->email, $inactive->email] as $granted) {
            $this->assertSame(1, $this->run_(['--granted-by' => $granted]));
            $this->assertStringContainsString('--granted-by', Artisan::output());
        }
        $this->assertSame(3, User::count());
        $this->assertSame(0, NutritionPlan::count());
        $this->assertFileDoesNotExist($this->path);
    }

    public function test_refuses_inactive_non_trainee_missing_or_non_nutrition_plans(): void
    {
        $inactive = $this->makePlan('trainee', ['name' => 'Inactive', 'is_active' => false]);
        $coachPlan = $this->makePlan('coach', ['name' => 'Coach plan']);
        $noNutrition = $this->makePlan('trainee', ['name' => 'Workout only']);
        DB::table('subscription_plans')->where('id', $noNutrition->id)->update(['includes_nutrition' => false, 'includes_workout' => true]);

        foreach ([$inactive->id, $coachPlan->id, $noNutrition->id, 99999, 'abc', null] as $planId) {
            $this->assertSame(1, $this->run_(['--plan' => $planId === null ? null : (string) $planId]));
        }
        $this->assertStringContainsString('does not include nutrition', $this->outputFor($noNutrition->id));
        $this->assertSame(1, User::count());
        $this->assertSame(0, NutritionPlan::count());
        $this->assertSame(0, Subscription::where('grant_reason', 'Hosted QA fixture - not a real payment.')->count());
        $this->assertFileDoesNotExist($this->path);
    }

    private function outputFor(int $planId): string
    {
        $this->run_(['--plan' => (string) $planId]);

        return Artisan::output();
    }

    public function test_refuses_existing_credentials_file_and_invalid_tag(): void
    {
        file_put_contents($this->path, 'keep me');
        $this->assertSame(1, $this->run_());
        $this->assertStringContainsString('will not be overwritten', Artisan::output());
        $this->assertSame('keep me', file_get_contents($this->path));
        $this->assertSame(1, User::count());

        @unlink($this->path);
        $this->assertSame(1, $this->run_(['--tag' => 'Bad-Tag']));
        $this->assertStringContainsString('--tag must be', Artisan::output());
        $this->assertNothingWritten();
    }

    public function test_refuses_credentials_path_in_public_root_or_non_json(): void
    {
        $public = public_path('qa-hosted-'.bin2hex(random_bytes(4)).'.json');
        $this->assertSame(1, $this->run_(['--credentials' => $public]));
        $this->assertStringContainsString('public web root', Artisan::output());
        $this->assertFileDoesNotExist($public);

        $this->assertSame(1, $this->run_(['--credentials' => $this->path.'.txt']));
        $this->assertStringContainsString('.json', Artisan::output());
        $this->assertNothingWritten();
    }

    public function test_success_creates_one_trainee_with_subscription_and_nutrition_plan(): void
    {
        $this->seedFoods();
        $users = User::count();

        $this->assertSame(0, $this->run_());
        $output = Artisan::output();

        $creds = json_decode((string) file_get_contents($this->path), true)['accounts'][0];
        $password = $creds['password'];
        $this->assertGreaterThanOrEqual(24, strlen($password));
        $this->assertStringNotContainsString($password, $output);
        $this->assertSame('qa-trainee-abc123@onemorerep.fit', $creds['email']);

        $this->assertSame($users + 1, User::count());
        $trainee = User::where('email', 'qa-trainee-abc123@onemorerep.fit')->firstOrFail();
        $this->assertTrue(Hash::check($password, $trainee->password));
        $this->assertSame('QA Trainee abc123', $trainee->name);
        $this->assertTrue($trainee->is_active);
        $this->assertNotNull($trainee->email_verified_at);
        $this->assertSame('en', $trainee->locale);
        $this->assertSame('Africa/Cairo', $trainee->timezone);
        $this->assertSame(1, $trainee->roles()->count());
        $this->assertTrue($trainee->isTrainee() && ! $trainee->isCoach() && ! $trainee->isSuperAdmin());
        $this->assertNotNull($trainee->traineeProfile);
        $this->assertSame(1, DB::table('users')->count() - $users);

        // No new plans, admins or coaches.
        $this->assertSame(1, SubscriptionPlan::count());
        $this->assertSame(1, User::whereHas('roles', fn ($q) => $q->where('name', 'super_admin'))->count());
        $this->assertSame(0, User::whereHas('roles', fn ($q) => $q->where('name', 'coach'))->count());

        $subs = Subscription::where('user_id', $trainee->id)->get();
        $this->assertCount(1, $subs);
        $this->assertSame($this->admin->id, $subs->first()->granted_by);
        $this->assertSame('Hosted QA fixture - not a real payment.', $subs->first()->grant_reason);
        $this->assertTrue($subs->first()->features_nutrition);
        $this->assertSame(1, AuditLog::where('action', 'subscription.granted')->where('actor_user_id', $this->admin->id)->count());
        $audit = AuditLog::where('action', 'qa_fixture.trainee_provisioned')->firstOrFail();
        $this->assertSame($this->admin->id, $audit->actor_user_id);
        $this->assertStringNotContainsString($password, json_encode($audit->metadata));
        $this->assertSame('cli:qa:provision-hosted-trainee', $audit->metadata['via']);

        $plans = NutritionPlan::where('trainee_id', $trainee->id)->get();
        $this->assertCount(1, $plans);
        $this->assertTrue($plans->first()->is_active);
        $this->assertSame(4, DB::table('nutrition_meals')->count());
        $this->assertSame(['Breakfast', 'Lunch', 'Snack', 'Dinner'], DB::table('nutrition_meals')->orderBy('sort_order')->pluck('name')->all());
        $this->assertSame(['08:00', '13:00', '17:00', '21:00'], DB::table('nutrition_meals')->orderBy('sort_order')->pluck('meal_time')->map(fn ($t) => substr($t, 0, 5))->all());

        $foodItems = DB::table('nutrition_items')->whereNotNull('food_id')->get();
        $this->assertGreaterThanOrEqual(4, $foodItems->count());
        $this->assertTrue($foodItems->every(fn ($i) => $i->grams !== null && $i->kcal !== null));
        $this->assertSame(0, DB::table('nutrition_items')->where('food_name', 'like', 'Eggplant%')->count());
        $this->assertGreaterThanOrEqual(1, DB::table('nutrition_items')->whereNull('food_id')->count());

        // The trainee can use the nutrition day endpoint with the plan meals.
        Sanctum::actingAs($trainee);
        $this->getJson('/api/v1/trainee/nutrition/day')->assertOk()
            ->assertJsonCount(4, 'data.meals')
            ->assertJsonPath('data.meals.0.name', 'Breakfast')
            ->assertJsonPath('data.meals.3.name', 'Dinner');
    }

    public function test_success_login_works_with_file_password(): void
    {
        $this->assertSame(0, $this->run_());
        $creds = json_decode((string) file_get_contents($this->path), true)['accounts'][0];

        $this->postJson('/api/v1/auth/login', ['email' => $creds['email'], 'password' => $creds['password']])->assertOk();
    }

    public function test_without_catalog_foods_falls_back_to_free_text(): void
    {
        $this->assertSame(0, $this->run_());
        $this->assertSame(4, DB::table('nutrition_meals')->count());
        $this->assertSame(0, DB::table('nutrition_items')->whereNotNull('food_id')->count());
        $this->assertGreaterThan(0, DB::table('nutrition_items')->count());
    }

    public function test_failure_rolls_back_and_removes_credentials(): void
    {
        $this->mock(NutritionPlanService::class, function ($mock): void {
            $mock->shouldReceive('createOwn')->andThrow(new \RuntimeException('secret-binding-detail'));
        });

        $this->assertSame(1, $this->run_());
        $output = Artisan::output();
        $this->assertStringContainsString('nothing was created', $output);
        $this->assertStringContainsString('RuntimeException', $output);
        $this->assertStringNotContainsString('secret-binding-detail', $output);
        $this->assertNothingWritten();
        $this->assertSame(0, Subscription::where('grant_reason', 'Hosted QA fixture - not a real payment.')->count());
    }

    public function test_refuses_in_production_environment(): void
    {
        $previous = $this->app['env'];
        $this->app['env'] = 'production';

        try {
            $this->assertSame(1, $this->run_());
            $this->assertStringContainsString('production', Artisan::output());
            $this->assertSame(1, $this->run_(apply: false));
        } finally {
            $this->app['env'] = $previous;
        }
        $this->assertNothingWritten();
    }

    public function test_refuses_host_not_on_the_allow_list(): void
    {
        foreach (['db.example.ondigitalocean.com', 'neon.tech.evil.example', '127.0.0.1', ''] as $host) {
            $this->setHost($host);
            $this->assertSame(1, $this->run_(['--confirm-host' => $host]));
            $this->assertStringContainsString('allow-list', Artisan::output());
            $this->assertSame(1, $this->run_(['--confirm-host' => $host], apply: false));
        }
        $this->assertNothingWritten();
    }

    public function test_suffix_without_leading_dot_still_requires_a_label_boundary(): void
    {
        config(['dev.hosted_qa.allowed_host_suffixes' => ['neon.tech']]);
        $this->setHost('evilneon.tech');
        $this->assertSame(1, $this->run_(['--confirm-host' => 'evilneon.tech'], apply: false));
        $this->assertStringContainsString('allow-list', Artisan::output());
        $this->assertNothingWritten();
    }

    public function test_host_is_taken_from_db_url_when_set(): void
    {
        $name = config('database.default');
        config(["database.connections.{$name}.url" => 'postgresql://u:p@db.example.ondigitalocean.com:5432/x', "database.connections.{$name}.host" => 'ep-test.eu-central-1.aws.neon.tech']);

        $this->assertSame(1, $this->run_());
        $this->assertStringContainsString('allow-list', Artisan::output());
        $this->assertNothingWritten();
    }

    public function test_dry_run_prints_the_host_and_apply_needs_matching_confirm_host(): void
    {
        $this->assertSame(0, $this->run_(apply: false));
        $this->assertStringContainsString('Host: ep-test.eu-central-1.aws.neon.tech', Artisan::output());

        foreach ([null, 'other.neon.tech', ''] as $confirm) {
            $this->assertSame(1, $this->run_(['--confirm-host' => $confirm]));
            $this->assertStringContainsString('--confirm-host', Artisan::output());
        }
        $this->assertNothingWritten();
    }

    public function test_refuses_credentials_path_in_a_not_yet_existing_public_subfolder(): void
    {
        $sub = 'qa-hosted-'.bin2hex(random_bytes(4));
        foreach ([public_path("{$sub}/deep/x.json"), public_path("{$sub}/../{$sub}/x.json")] as $path) {
            $this->assertSame(1, $this->run_(['--credentials' => $path]));
            $this->assertStringContainsString('public web root', Artisan::output());
        }
        $this->assertDirectoryDoesNotExist(public_path($sub));
        $this->assertNothingWritten();
    }

    public function test_missing_trainee_role_fails_without_creating_it_or_the_credentials_file(): void
    {
        DB::table('roles')->where('name', 'trainee')->delete();

        $this->assertSame(1, $this->run_());
        $this->assertStringContainsString('trainee role does not exist', Artisan::output());
        $this->assertSame(0, DB::table('roles')->where('name', 'trainee')->count());
        $this->assertSame(0, NutritionPlan::count());
        $this->assertFileDoesNotExist($this->path);
    }
}
