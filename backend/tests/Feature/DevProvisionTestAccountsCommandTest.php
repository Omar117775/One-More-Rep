<?php

namespace Tests\Feature;

use App\Console\Commands\ProvisionDevTestAccountsCommand as Cmd;
use App\Enums\Enums\CoachService;
use App\Enums\Enums\SubscriptionAccountType;
use App\Models\CoachTraineeRelationship;
use App\Models\Role;
use App\Models\ServiceEntitlement;
use App\Models\Subscription;
use App\Models\SubscriptionPlan;
use App\Models\User;
use App\Models\WorkoutAssignment;
use App\Services\Subscriptions\SubscriptionService;
use App\Support\Dev\LocalProvisioningGuard;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Tests\Concerns\CreatesUsers;

class DevProvisionTestAccountsCommandTest extends FeatureTestCase
{
    use CreatesUsers;

    private function runProvision(array $options = []): int
    {
        // The command only runs in the local environment; switch just for the call so the
        // rest of the test keeps the "testing" environment (CSRF handling etc.).
        $previous = $this->app['env'];
        $this->app['env'] = 'local';

        try {
            return Artisan::call('dev:provision-test-accounts', $options);
        } finally {
            $this->app['env'] = $previous;
        }
    }

    /** @return array<string, string> email => password parsed from the one-time output table */
    private function provision(array $options = []): array
    {
        $this->assertSame(0, $this->runProvision($options));
        $output = Artisan::output();

        $passwords = [];
        foreach ([Cmd::ADMIN_EMAIL, Cmd::COACH_EMAIL, Cmd::TRAINEE_EMAIL] as $email) {
            if (preg_match('/'.preg_quote($email, '/').'\s*\|\s*(\S+)/', $output, $m)) {
                $passwords[$email] = $m[1];
            }
        }

        return $passwords;
    }

    private function counts(): array
    {
        return [
            'users' => User::count(),
            'user_roles' => DB::table('user_roles')->count(),
            'relationships' => CoachTraineeRelationship::count(),
            'plans' => SubscriptionPlan::count(),
            'subscriptions' => Subscription::count(),
            'assignments' => WorkoutAssignment::count(),
            'exercises' => DB::table('exercises')->count(),
            'coach_profiles' => DB::table('coach_profiles')->count(),
            'trainee_profiles' => DB::table('trainee_profiles')->count(),
            'entitlements' => DB::table('relationship_services')->count(),
        ];
    }

    public function test_refuses_outside_local_environment(): void
    {
        $this->assertSame(1, Artisan::call('dev:provision-test-accounts'));
        $this->assertStringContainsString('APP_ENV must be "local"', Artisan::output());
        $this->assertSame(0, User::count());
    }

    public function test_refuses_non_local_or_unlisted_database(): void
    {
        $default = config('database.default');
        config(['database.connections.guard_probe' => ['driver' => 'pgsql', 'host' => 'db.example.com', 'port' => '5432', 'database' => 'one_more_rep']]);
        config(['database.default' => 'guard_probe']);
        $this->assertSame(1, $this->runProvision());
        $this->assertStringContainsString('not a local loopback host', Artisan::output());

        config(['database.connections.guard_probe.host' => '127.0.0.1', 'database.connections.guard_probe.database' => 'one_more_rep_prod']);
        $this->assertSame(1, $this->runProvision());
        $this->assertStringContainsString('not in DEV_PROVISION_DATABASES', Artisan::output());

        config(['database.connections.guard_probe.database' => 'one_more_rep', 'database.connections.guard_probe.url' => 'pgsql://x@h/one_more_rep']);
        $this->assertSame(1, $this->runProvision());
        $this->assertStringContainsString('DB_URL', Artisan::output());

        config(['database.default' => $default]);
        $this->assertSame(0, User::count());
    }

    /** Regression QA-1117-07: a loopback tunnel on another port must not pass the guard. */
    public function test_refuses_loopback_host_on_unlisted_or_missing_port(): void
    {
        $default = config('database.default');
        config(['database.connections.guard_probe' => ['driver' => 'pgsql', 'host' => '127.0.0.1', 'port' => '15432', 'database' => 'one_more_rep']]);
        config(['database.default' => 'guard_probe']);
        $this->assertSame(1, $this->runProvision());
        $this->assertStringContainsString('port [15432] is not in DEV_PROVISION_PORTS', Artisan::output());

        config(['database.connections.guard_probe.port' => null]);
        $this->assertSame(1, $this->runProvision());
        $this->assertStringContainsString('is not in DEV_PROVISION_PORTS', Artisan::output());

        // A port added to DEV_PROVISION_PORTS is accepted by the guard.
        config(['dev.provisioning.allowed_ports' => ['5432', '15432'], 'database.connections.guard_probe.port' => '15432']);
        $this->assertNull($this->guardReasonWithLocalEnv());
        config(['database.connections.guard_probe.port' => 5432]); // integer port from config
        $this->assertNull($this->guardReasonWithLocalEnv());

        config(['database.default' => $default]);
        $this->assertSame(0, User::count());
    }

    private function guardReasonWithLocalEnv(): ?string
    {
        $previous = $this->app['env'];
        $this->app['env'] = 'local';

        try {
            return LocalProvisioningGuard::refusalReason();
        } finally {
            $this->app['env'] = $previous;
        }
    }

    public function test_provisions_complete_accounts_with_working_access(): void
    {
        $passwords = $this->provision();
        $this->assertCount(3, $passwords);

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
        $this->assertTrue($coach->isCoach() && ! $coach->isTrainee());
        $this->assertTrue($trainee->isTrainee() && ! $trainee->isCoach());
        $this->assertNotNull($coach->coachProfile);
        $this->assertNotNull($trainee->traineeProfile);
        $this->assertTrue($coach->isCoaching($trainee));
        $this->assertTrue($coach->isCoachingFor($trainee, CoachService::WORKOUT));
        $this->assertTrue($coach->isCoachingFor($trainee, CoachService::NUTRITION));
        $this->assertSame(2, ServiceEntitlement::count());
        $this->assertSame(2, ServiceEntitlement::query()->where('source', 'admin_grant')->whereNotNull('grant_reason')->count());

        $subscriptions = app(SubscriptionService::class);
        $this->assertNotNull($subscriptions->currentAccess($coach, SubscriptionAccountType::COACH));
        $this->assertNotNull($subscriptions->currentAccess($trainee, SubscriptionAccountType::TRAINEE));
        $this->assertSame(0, Subscription::where('user_id', $admin->id)->count());
        $this->assertSame(2, Subscription::where('source', 'admin_grant')->whereNull('payment_id')->count());
        $this->assertSame(1, WorkoutAssignment::where('trainee_id', $trainee->id)->count());

        // Web: admin and coach reach their dashboards; role boundaries hold.
        $this->post('/login', ['email' => Cmd::ADMIN_EMAIL, 'password' => $passwords[Cmd::ADMIN_EMAIL]])->assertRedirect('/admin/dashboard');
        foreach (['/admin/dashboard', '/admin/users', '/admin/relationships', '/admin/exercises', '/admin/subscription-plans', '/admin/audit'] as $page) {
            $this->get($page)->assertOk();
        }
        $this->post('/logout');

        $this->post('/login', ['email' => Cmd::COACH_EMAIL, 'password' => $passwords[Cmd::COACH_EMAIL]])->assertRedirect('/coach/dashboard');
        $this->get('/coach/dashboard')->assertOk();
        $this->get('/coach/trainees')->assertOk()->assertSee($trainee->name);
        $this->get('/admin/dashboard')->assertForbidden();
        $this->post('/logout');

        // Trainees use the mobile app: web console refuses, API works.
        $this->post('/login', ['email' => Cmd::TRAINEE_EMAIL, 'password' => $passwords[Cmd::TRAINEE_EMAIL]])->assertSessionHasErrors('email');
        $this->get('/admin/dashboard')->assertRedirect('/login');

        $token = $this->postJson('/api/v1/auth/login', ['email' => Cmd::TRAINEE_EMAIL, 'password' => $passwords[Cmd::TRAINEE_EMAIL]])
            ->assertOk()->json('data.token');
        $this->assertIsString($token);
        $this->withToken($token)->getJson('/api/v1/subscription')->assertOk()->assertJsonPath('data.has_access', true);
        $this->withToken($token)->getJson('/api/v1/trainee/assignments')->assertOk()->assertJsonCount(1, 'data');
        $this->withToken($token)->getJson('/api/v1/coach/relationships')->assertForbidden();
        $this->withToken($token)->getJson('/api/v1/admin/users')->assertForbidden();

        $this->postJson('/api/v1/auth/login', ['email' => Cmd::TRAINEE_EMAIL, 'password' => 'wrong-password'])->assertStatus(422);
    }

    public function test_rerun_is_idempotent_and_rotates_passwords(): void
    {
        $first = $this->provision();
        $before = $this->counts();

        $second = $this->provision();
        $this->assertSame($before, $this->counts());

        $coach = User::where('email', Cmd::COACH_EMAIL)->firstOrFail();
        $this->assertNotSame($first[Cmd::COACH_EMAIL], $second[Cmd::COACH_EMAIL]);
        $this->assertTrue(Hash::check($second[Cmd::COACH_EMAIL], $coach->password));
        $this->assertFalse(Hash::check($first[Cmd::COACH_EMAIL], $coach->password));

        $hash = $coach->password;
        $kept = $this->provision(['--keep-passwords' => true]);
        $this->assertSame('(unchanged)', $kept[Cmd::COACH_EMAIL]);
        $this->assertSame($hash, $coach->fresh()->password);
        $this->assertSame($before, $this->counts());
    }

    public function test_repairs_existing_accounts_without_duplicates(): void
    {
        $coach = $this->createCoach(['email' => Cmd::COACH_EMAIL, 'is_active' => false]);
        $coach->forceFill(['email_verified_at' => null])->save();
        $traineeRole = Role::firstOrCreate(['name' => 'trainee']);
        $coach->roles()->attach($traineeRole->id); // conflicting multi-role account
        $existingTrainee = $this->createTrainee(['email' => Cmd::TRAINEE_EMAIL]);

        $passwords = $this->provision();

        $coach->refresh();
        $this->assertTrue($coach->is_active);
        $this->assertNotNull($coach->email_verified_at);
        $this->assertTrue($coach->isCoach());
        $this->assertFalse($coach->isTrainee());
        $this->assertTrue(Hash::check($passwords[Cmd::COACH_EMAIL], $coach->password));
        $this->assertSame(1, User::where('email', Cmd::TRAINEE_EMAIL)->count());
        $this->assertSame($existingTrainee->id, User::where('email', Cmd::TRAINEE_EMAIL)->value('id'));
        $this->assertSame(1, CoachTraineeRelationship::where('trainee_id', $existingTrainee->id)->where('status', 'active')->count());
    }
}
