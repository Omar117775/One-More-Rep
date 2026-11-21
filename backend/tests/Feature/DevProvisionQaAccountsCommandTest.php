<?php

namespace Tests\Feature;

use App\Console\Commands\ProvisionQaAccountsCommand as Cmd;
use App\Enums\Enums\CoachService;
use App\Enums\Enums\SubscriptionAccountType;
use App\Models\Subscription;
use App\Models\User;
use App\Models\WorkoutAssignment;
use App\Services\Subscriptions\SubscriptionService;
use Database\Seeders\DevTestAccountSeeder;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Tests\Concerns\CreatesUsers;

class DevProvisionQaAccountsCommandTest extends FeatureTestCase
{
    use CreatesUsers;

    private string $credentialsPath;

    protected function setUp(): void
    {
        parent::setUp();
        $this->credentialsPath = sys_get_temp_dir().DIRECTORY_SEPARATOR.'omr-qa-'.bin2hex(random_bytes(6)).'.json';
    }

    protected function tearDown(): void
    {
        @unlink($this->credentialsPath);
        parent::tearDown();
    }

    private function runProvision(): int
    {
        $previous = $this->app['env'];
        $this->app['env'] = 'local';

        try {
            return Artisan::call('dev:provision-qa-accounts', ['--credentials' => $this->credentialsPath]);
        } finally {
            $this->app['env'] = $previous;
        }
    }

    /** @return array<string, string> email => password */
    private function credentials(): array
    {
        $data = json_decode((string) file_get_contents($this->credentialsPath), true);

        return array_column($data['accounts'], 'password', 'email');
    }

    public function test_refuses_outside_local_environment(): void
    {
        $this->assertSame(1, Artisan::call('dev:provision-qa-accounts', ['--credentials' => $this->credentialsPath]));
        $this->assertStringContainsString('APP_ENV must be "local"', Artisan::output());
        $this->assertSame(0, User::count());
        $this->assertFileDoesNotExist($this->credentialsPath);
    }

    public function test_refuses_unlisted_database(): void
    {
        $default = config('database.default');
        config(['database.connections.guard_probe' => ['driver' => 'pgsql', 'host' => '127.0.0.1', 'port' => '5432', 'database' => 'one_more_rep_prod']]);
        config(['database.default' => 'guard_probe']);
        $this->assertSame(1, $this->runProvision());
        $this->assertStringContainsString('not in DEV_PROVISION_DATABASES', Artisan::output());

        // Regression QA-1117-07: loopback tunnel on another port with the allowed database name.
        config(['database.connections.guard_probe.database' => 'one_more_rep', 'database.connections.guard_probe.port' => '15432']);
        $this->assertSame(1, $this->runProvision());
        $this->assertStringContainsString('port [15432] is not in DEV_PROVISION_PORTS', Artisan::output());
        config(['database.default' => $default]);

        $this->assertSame(0, User::count());
        $this->assertFileDoesNotExist($this->credentialsPath);
    }

    public function test_creates_three_new_accounts_with_correct_roles_and_access(): void
    {
        $this->assertSame(0, $this->runProvision());
        $output = Artisan::output();
        $passwords = $this->credentials();
        $this->assertCount(3, $passwords);

        foreach ($passwords as $password) {
            $this->assertGreaterThanOrEqual(24, strlen($password));
            $this->assertStringNotContainsString($password, $output, 'Passwords must never be printed.');
        }

        $admin = User::where('email', Cmd::ADMIN_EMAIL)->firstOrFail();
        $coach = User::where('email', Cmd::COACH_EMAIL)->firstOrFail();
        $trainee = User::where('email', Cmd::TRAINEE_EMAIL)->firstOrFail();

        foreach ([$admin, $coach, $trainee] as $user) {
            $this->assertTrue($user->is_active);
            $this->assertNotNull($user->email_verified_at);
            $this->assertTrue(Hash::check($passwords[$user->email], $user->password));
            $this->assertSame(1, $user->roles()->count());
        }
        $this->assertTrue($admin->isSuperAdmin());
        $this->assertTrue($coach->isCoach() && ! $coach->isTrainee() && ! $coach->isSuperAdmin());
        $this->assertTrue($trainee->isTrainee() && ! $trainee->isCoach() && ! $trainee->isSuperAdmin());
        $this->assertSame('admin_grant', $trainee->activation_source instanceof \BackedEnum ? $trainee->activation_source->value : $trainee->activation_source);
        $this->assertTrue($coach->isCoachingFor($trainee, CoachService::WORKOUT));
        $this->assertTrue($coach->isCoachingFor($trainee, CoachService::NUTRITION));

        $subscriptions = app(SubscriptionService::class);
        $this->assertNotNull($subscriptions->currentAccess($coach, SubscriptionAccountType::COACH));
        $this->assertNotNull($subscriptions->currentAccess($trainee, SubscriptionAccountType::TRAINEE));
        $this->assertSame(0, Subscription::where('user_id', $admin->id)->count());
        $this->assertSame(1, WorkoutAssignment::where('trainee_id', $trainee->id)->count());

        // Web dashboards and role boundaries.
        $this->post('/login', ['email' => Cmd::ADMIN_EMAIL, 'password' => $passwords[Cmd::ADMIN_EMAIL]])->assertRedirect('/admin/dashboard');
        $this->get('/admin/users')->assertOk();
        $this->post('/logout');

        $this->post('/login', ['email' => Cmd::COACH_EMAIL, 'password' => $passwords[Cmd::COACH_EMAIL]])->assertRedirect('/coach/dashboard');
        $this->get('/coach/trainees')->assertOk()->assertSee($trainee->name);
        $this->get('/admin/dashboard')->assertForbidden();
        $this->post('/logout');

        // Trainee: API only.
        $token = $this->postJson('/api/v1/auth/login', ['email' => Cmd::TRAINEE_EMAIL, 'password' => $passwords[Cmd::TRAINEE_EMAIL]])
            ->assertOk()->json('data.token');
        $this->withToken($token)->getJson('/api/v1/subscription')->assertOk()->assertJsonPath('data.has_access', true);
        $this->withToken($token)->getJson('/api/v1/admin/users')->assertForbidden();
    }

    public function test_refuses_and_changes_nothing_when_a_qa_email_already_exists(): void
    {
        $existing = $this->createTrainee(['email' => Cmd::COACH_EMAIL, 'name' => 'Pre-existing']);
        $hash = $existing->password;
        $users = User::count();

        $this->assertSame(1, $this->runProvision());
        $this->assertStringContainsString('already exist and will not be modified', Artisan::output());

        $existing->refresh();
        $this->assertSame($hash, $existing->password);
        $this->assertSame('Pre-existing', $existing->name);
        $this->assertTrue($existing->isTrainee() && ! $existing->isCoach());
        $this->assertSame($users, User::count());
        $this->assertFileDoesNotExist($this->credentialsPath);
    }

    public function test_never_touches_other_existing_accounts(): void
    {
        $other = $this->createSuperAdmin(['email' => 'admin@onemorerep.fit']);
        $snapshot = DB::table('users')->where('id', $other->id)->first();

        $this->assertSame(0, $this->runProvision());

        $this->assertEquals($snapshot, DB::table('users')->where('id', $other->id)->first());
        $this->assertSame(1, $other->roles()->count());
    }

    public function test_refuses_to_overwrite_an_existing_credentials_file(): void
    {
        file_put_contents($this->credentialsPath, 'keep me');

        $this->assertSame(1, $this->runProvision());
        $this->assertStringContainsString('will not be overwritten', Artisan::output());
        $this->assertSame('keep me', file_get_contents($this->credentialsPath));
        $this->assertSame(0, User::count());
    }

    public function test_second_run_refuses_without_changes(): void
    {
        $this->assertSame(0, $this->runProvision());
        $first = file_get_contents($this->credentialsPath);
        $users = User::count();

        @unlink($this->credentialsPath);
        $this->assertSame(1, $this->runProvision());
        $this->assertSame($users, User::count());
        $this->assertTrue(Hash::check($this->decode($first)[Cmd::ADMIN_EMAIL], User::where('email', Cmd::ADMIN_EMAIL)->value('password')));
    }

    public function test_refuses_credentials_path_in_public_web_root_or_non_json(): void
    {
        $previous = $this->app['env'];
        $this->app['env'] = 'local';

        try {
            $public = public_path('qa-credentials-'.bin2hex(random_bytes(4)).'.json');
            $this->assertSame(1, Artisan::call('dev:provision-qa-accounts', ['--credentials' => $public]));
            $this->assertStringContainsString('public web root', Artisan::output());
            $this->assertFileDoesNotExist($public);

            $this->assertSame(1, Artisan::call('dev:provision-qa-accounts', ['--credentials' => $this->credentialsPath.'.txt']));
            $this->assertStringContainsString('.json', Artisan::output());
        } finally {
            $this->app['env'] = $previous;
        }

        $this->assertSame(0, User::count());
    }

    public function test_failure_mid_transaction_rolls_back_everything_and_removes_credentials(): void
    {
        $this->mock(DevTestAccountSeeder::class, function ($mock): void {
            $mock->shouldReceive('seedTrainingFixtures')->andThrow(new \RuntimeException('secret-binding-detail'));
        });

        $this->assertSame(1, $this->runProvision());
        $output = Artisan::output();
        $this->assertStringContainsString('nothing was created', $output);
        $this->assertStringNotContainsString('secret-binding-detail', $output);

        $this->assertSame(0, User::count());
        $this->assertSame(0, DB::table('coach_profiles')->count());
        $this->assertSame(0, DB::table('coach_trainee_relationships')->count());
        $this->assertSame(0, DB::table('subscription_plans')->where('name', 'like', 'Local QA%')->count());
        $this->assertSame(0, Subscription::count());
        $this->assertFileDoesNotExist($this->credentialsPath);
    }

    public function test_tag_creates_fresh_accounts_next_to_existing_ones_without_touching_them(): void
    {
        $this->assertSame(0, $this->runProvision());
        $firstAdminHash = User::where('email', Cmd::ADMIN_EMAIL)->value('password');
        @unlink($this->credentialsPath);

        $previous = $this->app['env'];
        $this->app['env'] = 'local';
        try {
            $this->assertSame(0, Artisan::call('dev:provision-qa-accounts', ['--tag' => 'run2', '--credentials' => $this->credentialsPath]));
        } finally {
            $this->app['env'] = $previous;
        }

        $tagged = $this->credentials();
        $this->assertSame(['qa-admin-run2@onemorerep.fit', 'qa-coach-run2@onemorerep.fit', 'qa-trainee-run2@onemorerep.fit'], array_keys($tagged));
        $admin = User::where('email', 'qa-admin-run2@onemorerep.fit')->firstOrFail();
        $this->assertTrue($admin->isSuperAdmin());
        $this->assertTrue(User::where('email', 'qa-coach-run2@onemorerep.fit')->firstOrFail()->isCoach());
        $this->assertTrue(Hash::check($tagged['qa-trainee-run2@onemorerep.fit'], User::where('email', 'qa-trainee-run2@onemorerep.fit')->value('password')));
        $this->assertSame($firstAdminHash, User::where('email', Cmd::ADMIN_EMAIL)->value('password'));
        $this->assertSame(6, User::count());
    }

    public function test_invalid_or_reused_tag_is_refused_without_changes(): void
    {
        $previous = $this->app['env'];
        $this->app['env'] = 'local';
        try {
            foreach (['Bad-Tag', 'x/../y', str_repeat('a', 17)] as $bad) {
                $this->assertSame(1, Artisan::call('dev:provision-qa-accounts', ['--tag' => $bad, '--credentials' => $this->credentialsPath]));
                $this->assertStringContainsString('--tag must be', Artisan::output());
            }
            $this->assertSame(0, User::count());
            $this->assertFileDoesNotExist($this->credentialsPath);

            $this->assertSame(0, Artisan::call('dev:provision-qa-accounts', ['--tag' => 'dup1', '--credentials' => $this->credentialsPath]));
            @unlink($this->credentialsPath);
            $this->assertSame(1, Artisan::call('dev:provision-qa-accounts', ['--tag' => 'dup1', '--credentials' => $this->credentialsPath]));
            $this->assertStringContainsString('already exist and will not be modified', Artisan::output());
        } finally {
            $this->app['env'] = $previous;
        }
        $this->assertSame(3, User::count());
    }

    /** @return array<string, string> */
    private function decode(string $json): array
    {
        return array_column(json_decode($json, true)['accounts'], 'password', 'email');
    }
}
