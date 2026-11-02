<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\Role;
use App\Models\Subscription;
use App\Models\User;
use App\Models\WorkoutAssignment;
use App\Services\Subscriptions\SubscriptionService;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\CreatesTrainingData;
use Tests\Concerns\CreatesUsers;

class SubscriptionRolloutReportCommandTest extends FeatureTestCase
{
    use CreatesTrainingData;
    use CreatesUsers;

    protected bool $autoSubscribe = false;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo(CarbonImmutable::parse('2026-11-04 12:00:00', 'UTC'));
    }

    /** Builds a known population and returns the expected report. */
    private function populate(): void
    {
        $coachA = $this->createCoach(['email' => 'secret-coach-a@example.com']);
        $coachB = $this->createCoach(['email' => 'secret-coach-b@example.com']);
        $this->createCoach(['email' => 'secret-coach-c@example.com']);
        $this->giveSubscription($coachA);
        $this->giveSubscription($coachB, 'expired');

        $withAccess = $this->createTrainee(['email' => 'secret-t1@example.com']);
        $lapsed = $this->createTrainee(['email' => 'secret-t2@example.com']);
        $loggedAlready = $this->createTrainee(['email' => 'secret-t3@example.com']);
        $canceled = $this->createTrainee(['email' => 'secret-t4@example.com']);
        $this->giveSubscription($withAccess);
        $this->giveSubscription($canceled, 'canceled');

        // Hidden: lapsed and canceled trainees (assignment created after any coverage ended or no coverage).
        $program = $this->makeProgram($coachA);
        $this->makeAssignment($coachA, $withAccess, $program);
        $this->makeAssignment($coachA, $lapsed, $program);
        $this->makeAssignment($coachA, $lapsed, $this->makeProgram($coachA));
        $this->makeAssignment($coachA, $canceled, $program, ['created_at' => now()->addDay()]);
        // Visible although lapsed: a session was already logged against it.
        $this->makeSession($loggedAlready, $this->makeAssignment($coachA, $loggedAlready, $program));

        // Ambiguous: holds both roles and a trainee subscription that must not count.
        $ambiguous = $this->addRole($this->createCoach(['email' => 'secret-amb@example.com']), 'trainee');
        $this->giveSubscription($ambiguous);
        $this->createSuperAdmin(['email' => 'secret-admin@example.com']);
        // super_admin combined with coach or trainee is ambiguous too.
        $this->addRole($this->createCoach(['email' => 'secret-admin-coach@example.com']), 'super_admin');
        $this->addRole($this->createTrainee(['email' => 'secret-admin-trainee@example.com']), 'super_admin');
    }

    private function addRole(User $user, string $role): User
    {
        $user->roles()->attach(Role::firstOrCreate(['name' => $role])->id);

        return $user->fresh(['roles']);
    }

    public function test_json_report_has_the_expected_counts_and_no_personal_data(): void
    {
        $this->populate();

        $this->assertSame(0, Artisan::call('subscriptions:rollout-report', ['--json' => true]));
        $output = Artisan::output();
        $report = json_decode($output, true, 512, JSON_THROW_ON_ERROR);

        $this->assertTrue($report['enforcement_enabled']);
        $this->assertSame(['with_access' => 1, 'without_access' => 2], $report['coach']);
        $this->assertSame(['with_access' => 1, 'without_access' => 3], $report['trainee']);
        $this->assertSame(3, $report['ambiguous_accounts']);
        $this->assertSame(2, $report['trainees_with_hidden_assignments'], 'lapsed + canceled-before-assignment trainees');
        $this->assertSame(3, $report['hidden_assignments']);
        $this->assertStringNotContainsString('secret-', $output);
        $this->assertStringNotContainsString('@', $output);
    }

    public function test_enforcement_flag_is_reported(): void
    {
        config(['subscriptions.enforce' => false]);

        Artisan::call('subscriptions:rollout-report', ['--json' => true]);

        $this->assertFalse(json_decode(Artisan::output(), true)['enforcement_enabled']);
    }

    public function test_text_output_prints_counts_only(): void
    {
        $this->populate();

        $this->artisan('subscriptions:rollout-report')
            ->expectsOutputToContain('Enforcement (SUBSCRIPTIONS_ENFORCE): ON')
            ->expectsOutputToContain('Ambiguous accounts (coach+trainee, or super_admin with either): 3')
            ->expectsOutputToContain('Coach assignments that would be hidden: 3')
            ->assertSuccessful();
    }

    public function test_hidden_count_matches_what_the_trainee_actually_sees_under_enforcement(): void
    {
        $this->populate();
        Artisan::call('subscriptions:rollout-report', ['--json' => true]);
        $report = json_decode(Artisan::output(), true);

        $service = app(SubscriptionService::class);
        $hidden = 0;
        foreach (User::query()->whereHas('roles', fn ($q) => $q->where('name', 'trainee'))->get() as $trainee) {
            $total = WorkoutAssignment::query()->where('trainee_id', $trainee->id)->count();
            $visible = $service->applyTraineeVisibility(WorkoutAssignment::query()->where('trainee_id', $trainee->id), $trainee)->count();
            $hidden += $total - $visible;
        }

        $this->assertSame($hidden, $report['hidden_assignments']);
    }

    public function test_the_report_is_strictly_read_only(): void
    {
        $this->populate();

        $tables = ['users', 'user_roles', 'subscriptions', 'audit_logs', 'workout_assignments', 'workout_sessions', 'payments'];
        $before = array_map(fn (string $t) => DB::table($t)->count(), $tables);
        $subscriptionsBefore = Subscription::query()->orderBy('id')->get()->toArray();

        $statements = [];
        DB::listen(function ($query) use (&$statements): void {
            $statements[] = strtolower(ltrim($query->sql));
        });

        Artisan::call('subscriptions:rollout-report', ['--json' => true]);
        Artisan::call('subscriptions:rollout-report');

        $this->assertNotEmpty($statements);
        foreach ($statements as $sql) {
            $this->assertMatchesRegularExpression('/^select\b/', $sql, "non-SELECT statement: {$sql}");
            $this->assertStringNotContainsString('for update', $sql);
        }

        $this->assertSame($before, array_map(fn (string $t) => DB::table($t)->count(), $tables));
        $this->assertSame($subscriptionsBefore, Subscription::query()->orderBy('id')->get()->toArray());
        $this->assertSame(0, AuditLog::where('action', 'like', 'subscription%')->count());
    }
}
