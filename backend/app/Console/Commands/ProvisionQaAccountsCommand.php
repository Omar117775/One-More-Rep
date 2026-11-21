<?php

namespace App\Console\Commands;

use App\Enums\Enums\ActivationSource;
use App\Enums\Enums\CoachService;
use App\Enums\Enums\SubscriptionAccountType;
use App\Enums\Enums\SubscriptionDurationUnit;
use App\Models\CoachProfile;
use App\Models\Role;
use App\Models\SubscriptionPlan;
use App\Models\TraineeProfile;
use App\Models\User;
use App\Services\Relationships\RelationshipService;
use App\Services\Subscriptions\SubscriptionPlanService;
use App\Services\Subscriptions\SubscriptionService;
use App\Support\Dev\LocalProvisioningGuard;
use Database\Seeders\DevTestAccountSeeder;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Throwable;

/**
 * Local-only, create-only provisioning of three dedicated QA accounts (super admin, coach, trainee).
 *
 * Unlike dev:provision-test-accounts this command NEVER touches an existing user: if any QA email
 * already exists it refuses and writes nothing. Passwords are random, never printed, and written only
 * to an untracked credentials file (default storage/app/private/qa-credentials.json) that must not
 * already exist. All database writes happen in one transaction; the credentials file is removed if
 * the transaction fails.
 */
class ProvisionQaAccountsCommand extends Command
{
    protected $signature = 'dev:provision-qa-accounts
        {--credentials= : Path of the credentials file to create (must not exist)}
        {--tag= : Optional run tag (1-16 lowercase letters/digits) for fresh accounts: qa-admin-<tag>@onemorerep.fit etc.}';

    protected $description = 'Create NEW dedicated QA super admin, coach and trainee accounts (local only, never modifies existing users).';

    public const ADMIN_EMAIL = 'qa-admin@onemorerep.fit';

    public const COACH_EMAIL = 'qa-coach@onemorerep.fit';

    public const TRAINEE_EMAIL = 'qa-trainee@onemorerep.fit';

    public const GRANT_REASON = 'Local QA fixture (dev:provision-qa-accounts) - not a real payment.';

    /** email => [name, role] */
    private const ACCOUNTS = [
        self::ADMIN_EMAIL => ['QA Super Admin', 'super_admin'],
        self::COACH_EMAIL => ['QA Coach', 'coach'],
        self::TRAINEE_EMAIL => ['QA Trainee', 'trainee'],
    ];

    public function handle(
        SubscriptionPlanService $plans,
        SubscriptionService $subscriptions,
        RelationshipService $relationships,
    ): int {
        if ($error = LocalProvisioningGuard::refusalReason()) {
            $this->error($error);

            return self::FAILURE;
        }

        $tag = $this->option('tag');
        if ($tag !== null && ! preg_match('/^[a-z0-9]{1,16}$/', (string) $tag)) {
            $this->error('Refusing to run: --tag must be 1-16 lowercase letters or digits.');

            return self::FAILURE;
        }
        $accounts = $this->accounts();

        $existing = DB::table('users')
            ->whereIn(DB::raw('lower(email)'), array_keys($accounts))
            ->pluck('email')->all();
        if ($existing !== []) {
            $this->error('Refusing to run: QA account(s) already exist and will not be modified: '.implode(', ', $existing).'.');

            return self::FAILURE;
        }

        foreach ([SubscriptionAccountType::COACH, SubscriptionAccountType::TRAINEE] as $type) {
            $plan = SubscriptionPlan::query()->where('account_type', $type->value)->where('name', $this->planName($type))->first();
            if ($plan !== null && ! $plan->is_active) {
                $this->error("Refusing to run: plan [{$plan->name}] exists but is inactive; it will not be modified.");

                return self::FAILURE;
            }
        }

        $path = (string) ($this->option('credentials') ?: storage_path('app/private/qa-credentials'.($tag ? "-{$tag}" : '').'.json'));
        $passwords = array_map(fn () => Str::password(24, symbols: false), $accounts);

        if (! $this->writeCredentials($path, $passwords)) {
            return self::FAILURE;
        }

        try {
            DB::transaction(function () use ($plans, $subscriptions, $relationships, $passwords, $accounts): void {
                $users = [];
                foreach ($accounts as $email => [$name, $roleName]) {
                    $users[$roleName] = $this->createUser($email, $name, $roleName, $passwords[$email]);
                }
                ['super_admin' => $admin, 'coach' => $coach, 'trainee' => $trainee] = $users;

                CoachProfile::query()->create(['user_id' => $coach->id, 'display_name' => 'QA Coach', 'is_active' => true]);
                TraineeProfile::query()->create([
                    'user_id' => $trainee->id, 'date_of_birth' => '1994-03-10', 'sex' => 'male',
                    'height_cm' => 180, 'initial_weight_kg' => 80,
                ]);

                $relationship = $relationships->assign($admin, $coach->id, $trainee->id);
                foreach (CoachService::cases() as $service) {
                    $relationships->grantService($admin, $relationship, $service, null, null, self::GRANT_REASON);
                }

                foreach ([[$coach, SubscriptionAccountType::COACH], [$trainee, SubscriptionAccountType::TRAINEE]] as [$user, $type]) {
                    $plan = SubscriptionPlan::query()->where('account_type', $type->value)->where('name', $this->planName($type))->first()
                        ?? $plans->create($admin, [
                            'name' => $this->planName($type),
                            'description' => 'QA fixture for local testing only. Not a real offering.',
                            'account_type' => $type->value,
                            'duration_unit' => SubscriptionDurationUnit::YEARS->value,
                            'duration_value' => 1,
                            'price_minor' => 0,
                            'is_active' => true,
                        ]);
                    $subscriptions->grant($admin, $user->fresh(), $plan, self::GRANT_REASON);
                }

                app(DevTestAccountSeeder::class)->seedTrainingFixtures($admin, $coach, $trainee);
            });
        } catch (Throwable $e) {
            @unlink($path);
            // Class only: a QueryException message carries SQL bindings (password hashes, profile data).
            $this->error('Provisioning failed ('.$e::class.'); nothing was created and the credentials file was removed.');

            return self::FAILURE;
        }

        foreach ($accounts as $email => [, $roleName]) {
            $this->line("Created {$roleName} account {$email}");
        }
        $this->info("QA accounts are ready. Passwords were NOT printed; they are in: {$path}");
        if (PHP_OS_FAMILY === 'Windows') {
            $this->warn('Windows ignores chmod: the file inherits the folder ACL. Restrict it (icacls) and delete it after QA.');
        }

        return self::SUCCESS;
    }

    private function createUser(string $email, string $name, string $roleName, string $password): User
    {
        $user = new User(['name' => $name, 'email' => $email, 'locale' => 'en', 'timezone' => 'Africa/Cairo']);
        $user->password = Hash::make($password);
        $user->forceFill(['is_active' => true, 'email_verified_at' => Carbon::now()]);
        if ($roleName === 'trainee') {
            $user->forceFill(['activated_at' => Carbon::now(), 'activation_source' => ActivationSource::ADMIN_GRANT->value]);
        }
        $user->save();
        $user->roles()->attach(Role::query()->firstOrCreate(['name' => $roleName])->id);

        return $user;
    }

    /** @param array<string, string> $passwords email => password */
    private function writeCredentials(string $path, array $passwords): bool
    {
        if (! str_ends_with(strtolower($path), '.json')) {
            $this->error('Refusing to run: the credentials file must be a .json file.');

            return false;
        }

        $publicRoot = realpath(public_path());
        $resolvedDir = realpath(dirname($path));
        if ($publicRoot !== false && $resolvedDir !== false
            && str_starts_with(strtolower($resolvedDir.DIRECTORY_SEPARATOR), strtolower($publicRoot.DIRECTORY_SEPARATOR))) {
            $this->error('Refusing to run: the credentials file must not be inside the public web root.');

            return false;
        }

        if (file_exists($path)) {
            $this->error("Refusing to run: credentials file already exists and will not be overwritten: {$path}");

            return false;
        }

        $dir = dirname($path);
        if (! is_dir($dir) && ! @mkdir($dir, 0700, true)) {
            $this->error("Cannot create directory for the credentials file: {$dir}");

            return false;
        }

        $accounts = [];
        foreach ($this->accounts() as $email => [, $roleName]) {
            $accounts[] = ['role' => $roleName, 'email' => $email, 'password' => $passwords[$email]];
        }
        $json = json_encode([
            'note' => 'Local QA credentials. Do not commit or share. Created by dev:provision-qa-accounts.',
            'created_at' => Carbon::now()->toIso8601String(),
            'accounts' => $accounts,
        ], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);

        $handle = @fopen($path, 'x'); // Exclusive create: never overwrite.
        if ($handle === false) {
            $this->error("Cannot create the credentials file: {$path}");

            return false;
        }
        $content = $json.PHP_EOL;
        $written = fwrite($handle, $content);
        fclose($handle);
        if ($written !== strlen($content)) {
            @unlink($path);
            $this->error("Could not write the full credentials file: {$path}");

            return false;
        }
        @chmod($path, 0600);

        return true;
    }

    /** @return array<string, array{0: string, 1: string}> email => [name, role]; tagged when --tag is given. */
    private function accounts(): array
    {
        $tag = (string) $this->option('tag');
        if ($tag === '') {
            return self::ACCOUNTS;
        }

        $tagged = [];
        foreach (self::ACCOUNTS as $email => [$name, $role]) {
            [$local, $domain] = explode('@', $email);
            $tagged["{$local}-{$tag}@{$domain}"] = ["{$name} {$tag}", $role];
        }

        return $tagged;
    }

    private function planName(SubscriptionAccountType $type): string
    {
        return 'Local QA - '.ucfirst($type->value);
    }
}
