<?php

namespace App\Console\Commands;

use App\Enums\Enums\SubscriptionAccountType;
use App\Enums\Enums\SubscriptionDurationUnit;
use App\Models\CoachProfile;
use App\Models\CoachTraineeRelationship;
use App\Models\Role;
use App\Models\SubscriptionPlan;
use App\Models\TraineeProfile;
use App\Models\User;
use App\Services\Relationships\RelationshipService;
use App\Services\Subscriptions\SubscriptionPlanService;
use App\Services\Subscriptions\SubscriptionService;
use Database\Seeders\DevTestAccountSeeder;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * Local-only provisioning of the three development test accounts (super admin, coach, trainee).
 *
 * Safe to run repeatedly: users, roles, profiles, the coach relationship, development subscription
 * plans/grants and the training fixtures are created once and reused. Every run sets NEW random
 * passwords (hashed) and prints them once. Nothing is written unless APP_ENV=local and the default
 * connection points at an allow-listed local database.
 */
class ProvisionDevTestAccountsCommand extends Command
{
    protected $signature = 'dev:provision-test-accounts
        {--keep-passwords : Do not change the passwords of accounts that already exist}';

    protected $description = 'Create or repair the local super admin, coach and trainee test accounts (local only).';

    public const ADMIN_EMAIL = 'admin@onemorerep.fit';

    public const COACH_EMAIL = 'coach@onemorerep.fit';

    public const TRAINEE_EMAIL = 'test@gmail.com';

    public const GRANT_REASON = 'Local development test fixture (dev:provision-test-accounts) - not a real payment.';

    /** Tables that must exist (run migrations first). */
    private const REQUIRED_TABLES = [
        'users', 'roles', 'user_roles', 'coach_profiles', 'trainee_profiles', 'coach_trainee_relationships',
        'subscription_plans', 'subscriptions', 'exercises', 'workout_programs', 'workout_assignments',
    ];

    public function handle(
        SubscriptionPlanService $plans,
        SubscriptionService $subscriptions,
        RelationshipService $relationships,
    ): int {
        if ($error = $this->safetyError()) {
            $this->error($error);

            return self::FAILURE;
        }

        $missing = array_values(array_filter(self::REQUIRED_TABLES, fn (string $table) => ! Schema::hasTable($table)));
        if ($missing !== []) {
            $this->error('Missing tables: '.implode(', ', $missing).'. Run the pending migrations first (php artisan migrate).');

            return self::FAILURE;
        }

        $credentials = [];

        $admin = $this->provisionUser(self::ADMIN_EMAIL, 'Test Super Admin', 'super_admin', $credentials);
        $coach = $this->provisionUser(self::COACH_EMAIL, 'Test Coach', 'coach', $credentials);
        $trainee = $this->provisionUser(self::TRAINEE_EMAIL, 'Test Trainee', 'trainee', $credentials);

        CoachProfile::query()->firstOrCreate(
            ['user_id' => $coach->id],
            ['display_name' => 'Test Coach', 'is_active' => true],
        );
        TraineeProfile::query()->firstOrCreate(
            ['user_id' => $trainee->id],
            ['date_of_birth' => '1995-06-15', 'sex' => 'male', 'height_cm' => 178, 'initial_weight_kg' => 82.5],
        );

        $this->ensureRelationship($relationships, $admin, $coach, $trainee);

        foreach ([[$coach, SubscriptionAccountType::COACH], [$trainee, SubscriptionAccountType::TRAINEE]] as [$user, $type]) {
            $this->ensureSubscription($plans, $subscriptions, $admin, $user->fresh(), $type);
        }

        app(DevTestAccountSeeder::class)->seedTrainingFixtures($admin, $coach, $trainee);

        $this->newLine();
        $this->info('Local test accounts are ready. Passwords are shown ONCE and are not stored in plaintext anywhere:');
        $this->table(['Role', 'Email', 'Password'], $credentials);
        $this->line('Web login: '.rtrim((string) config('app.url'), '/').'/login');

        return self::SUCCESS;
    }

    /** Null when it is safe to write; otherwise the reason for refusing. */
    private function safetyError(): ?string
    {
        if (! app()->environment('local')) {
            return 'Refusing to run: APP_ENV must be "local".';
        }

        $connection = (string) config('database.default');
        $settings = (array) config("database.connections.{$connection}", []);
        $driver = $settings['driver'] ?? null;

        if (! empty($settings['url'])) {
            return 'Refusing to run: the database connection uses DB_URL; configure host/database explicitly.';
        }

        if ($driver === 'sqlite') {
            return null; // Local file / in-memory database.
        }

        $host = strtolower((string) ($settings['host'] ?? ''));
        if (! in_array($host, (array) config('dev.provisioning.allowed_hosts', []), true)) {
            return 'Refusing to run: database host is not a local loopback host.';
        }

        $database = (string) ($settings['database'] ?? '');
        if (! in_array($database, (array) config('dev.provisioning.allowed_databases', []), true)) {
            return "Refusing to run: database [{$database}] is not in DEV_PROVISION_DATABASES.";
        }

        return null;
    }

    /** @param array<int, array<int, string>> $credentials */
    private function provisionUser(string $email, string $name, string $roleName, array &$credentials): User
    {
        return DB::transaction(function () use ($email, $name, $roleName, &$credentials): User {
            $role = Role::query()->firstOrCreate(['name' => $roleName]);
            $user = User::query()->where('email', $email)->lockForUpdate()->first();
            $isNew = $user === null;
            $password = null;

            if ($isNew) {
                $user = new User(['name' => $name, 'email' => $email, 'locale' => 'en', 'timezone' => 'Africa/Cairo']);
            }

            if ($isNew || ! $this->option('keep-passwords')) {
                $password = Str::password(20, symbols: false);
                $user->password = Hash::make($password);
            }

            $user->forceFill([
                'is_active' => true,
                'email_verified_at' => $user->email_verified_at ?? Carbon::now(),
            ])->save();

            // Exactly one role per test account: no coach/trainee role conflicts.
            $user->roles()->sync([$role->id]);

            $credentials[] = [$roleName, $email, $password ?? '(unchanged)'];
            $this->line(($isNew ? 'Created ' : 'Updated ')."{$roleName} account {$email}");

            return $user;
        });
    }

    private function ensureRelationship(RelationshipService $relationships, User $admin, User $coach, User $trainee): void
    {
        $active = CoachTraineeRelationship::query()->forTrainee($trainee)->active()->first();

        if ($active === null) {
            $relationships->assign($admin, $coach->id, $trainee->id);
            $this->line('Assigned the test trainee to the test coach.');
        } elseif ($active->coach_id !== $coach->id) {
            $this->warn('The test trainee already has another active coach; relationship left unchanged.');
        }
    }

    private function ensureSubscription(
        SubscriptionPlanService $plans,
        SubscriptionService $subscriptions,
        User $admin,
        User $user,
        SubscriptionAccountType $type,
    ): void {
        if ($subscriptions->currentAccess($user, $type) !== null) {
            return;
        }

        $name = 'Local Development - '.ucfirst($type->value);
        $plan = SubscriptionPlan::query()->where('account_type', $type->value)->where('name', $name)->first()
            ?? $plans->create($admin, [
                'name' => $name,
                'description' => 'Development fixture for local testing only. Not a real offering.',
                'account_type' => $type->value,
                'duration_unit' => SubscriptionDurationUnit::YEARS->value,
                'duration_value' => 1,
                'price_minor' => 0,
                'is_active' => true,
            ]);

        if (! $plan->is_active) {
            $plan = $plans->setActive($admin, $plan, true);
        }

        $subscriptions->grant($admin, $user, $plan, self::GRANT_REASON);
        $this->line("Granted a development {$type->value} subscription (admin grant, no payment).");
    }
}
