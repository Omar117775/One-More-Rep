<?php

namespace App\Console\Commands;

use App\Enums\Enums\ActivationSource;
use App\Enums\Enums\AuditAction;
use App\Enums\Enums\SubscriptionAccountType;
use App\Models\Food;
use App\Models\Role;
use App\Models\SubscriptionPlan;
use App\Models\TraineeProfile;
use App\Models\User;
use App\Services\Audit\AuditLogger;
use App\Services\Nutrition\NutritionPlanService;
use App\Services\Subscriptions\SubscriptionService;
use App\Support\Dev\CredentialsFile;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;
use Illuminate\Support\ConfigurationUrlParser;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Throwable;

/**
 * Create-only provisioning of ONE dedicated QA trainee on the hosted test database (Neon), so the owner can sign in
 * without email codes. It never creates a super admin, coach or subscription plan, never touches an existing user,
 * and is a dry run unless --apply AND --confirm-database=<connected database name> are given. The password is random,
 * never printed, and written only to an exclusively created local credentials file.
 */
class ProvisionHostedQaTraineeCommand extends Command
{
    protected $signature = 'qa:provision-hosted-trainee
        {--granted-by= : Email of an existing active super admin that the subscription grant is audited under}
        {--plan= : ID of an existing ACTIVE platform trainee subscription plan that includes nutrition}
        {--tag= : Run tag (1-16 lowercase letters/digits); random when omitted}
        {--credentials= : Credentials file to create (must not exist; default storage/app/private/qa-hosted-trainee-<tag>.json)}
        {--apply : Actually write (default is a dry run)}
        {--confirm-host= : Must equal the connected database host (shown by the dry run) when --apply is used}
        {--confirm-database= : Must equal the connected database name when --apply is used}';

    protected $description = 'Create ONE new QA trainee with a granted plan and a nutrition plan on the hosted test database (dry run by default).';

    public const GRANT_REASON = 'Hosted QA fixture - not a real payment.';

    public const EMAIL_DOMAIN = 'onemorerep.fit';

    /** Meal templates: [name, time, items]; item = [food search prefix, grams, free-text fallback [name, kcal, protein, carbs, fat]]. */
    private const MEALS = [
        ['Breakfast', '08:00', [['egg', 100, ['Eggs (estimate)', 155, 13, 1, 11]]]],
        ['Lunch', '13:00', [
            ['chicken breast', 150, ['Chicken breast (estimate)', 248, 46, 0, 5]],
            ['rice', 200, ['Rice (estimate)', 260, 5, 56, 1]],
        ]],
        ['Snack', '17:00', [['egg', 50, ['Boiled egg (estimate)', 78, 6, 1, 5]]]],
        ['Dinner', '21:00', [
            ['chicken breast', 120, ['Chicken breast (estimate)', 198, 37, 0, 4]],
            ['rice', 150, ['Rice (estimate)', 195, 4, 42, 1]],
        ]],
    ];

    public function handle(SubscriptionService $subscriptions, NutritionPlanService $nutrition, AuditLogger $audit): int
    {
        if (app()->environment('production')) {
            return $this->refuse('Refusing to run: APP_ENV is production.');
        }

        $connection = DB::connection();
        if ($connection->getDriverName() !== 'pgsql' && ! app()->environment('testing')) {
            return $this->refuse('Refusing to run: this command targets the hosted PostgreSQL test database (DB_CONNECTION=pgsql).');
        }
        $database = (string) $connection->getDatabaseName();

        $host = $this->connectionHost();
        $suffixes = (array) config('dev.hosted_qa.allowed_host_suffixes', []);
        if ($host === '' || array_filter($suffixes, fn ($suffix) => trim((string) $suffix, '. ') !== '' && str_ends_with($host, '.'.ltrim(strtolower(trim((string) $suffix)), '.'))) === []) {
            return $this->refuse('Refusing to run: the database host is not on the hosted QA allow-list (dev.hosted_qa.allowed_host_suffixes).');
        }

        $tag = $this->option('tag') !== null ? (string) $this->option('tag') : strtolower(Str::random(6));
        if (! preg_match('/^[a-z0-9]{1,16}$/', $tag)) {
            return $this->refuse('Refusing to run: --tag must be 1-16 lowercase letters or digits.');
        }
        $email = "qa-trainee-{$tag}@".self::EMAIL_DOMAIN;
        $name = "QA Trainee {$tag}";

        $adminEmail = strtolower(trim((string) $this->option('granted-by')));
        $admin = $adminEmail === '' ? null : User::query()->whereRaw('lower(email) = ?', [$adminEmail])->first();
        if ($admin === null || ! $admin->is_active || $admin->account_deleted_at !== null || ! $admin->isSuperAdmin()) {
            return $this->refuse('Refusing to run: --granted-by must be the email of an existing active super admin.');
        }

        $planId = $this->option('plan');
        $plan = ctype_digit((string) $planId) ? SubscriptionPlan::query()->find((int) $planId) : null;
        if ($plan === null) {
            return $this->refuse('Refusing to run: --plan must be the id of an existing subscription plan.');
        }
        if (! $plan->is_active || $plan->account_type !== SubscriptionAccountType::TRAINEE || $plan->isServicePlan()) {
            return $this->refuse('Refusing to run: the plan must be an ACTIVE platform trainee plan.');
        }
        if (! $plan->includes_nutrition) {
            return $this->refuse('Refusing to run: the plan does not include nutrition access.');
        }

        if (DB::table('users')->whereRaw('lower(email) = ?', [$email])->exists()) {
            return $this->refuse("Refusing to run: {$email} already exists and will not be modified.");
        }

        $path = (string) ($this->option('credentials') ?: storage_path("app/private/qa-hosted-trainee-{$tag}.json"));
        if ($reason = CredentialsFile::refusalReason($path)) {
            return $this->refuse($reason);
        }

        $traineeRole = Role::query()->where('name', 'trainee')->first();
        if ($traineeRole === null) {
            return $this->refuse('Refusing to run: the trainee role does not exist in this database (it is never created by this command).');
        }

        $tree = $this->buildNutritionTree($usedCatalog);

        $this->line("Host: {$host}");
        $this->line("Database: {$database}");
        $this->line("Would create trainee {$email} (name \"{$name}\", verified, active, en, Africa/Cairo).");
        $this->line("Would grant plan #{$plan->id} \"{$plan->name}\" under {$admin->email} (audited).");
        $this->line('Would seed an active every-day nutrition plan with '.count(self::MEALS).' meals ('.($usedCatalog ? 'catalog foods plus free-text items' : 'free-text items only: no catalog foods were found').').');
        $this->line("Credentials file: {$path}");

        if (! $this->option('apply')) {
            $this->info("Dry run: nothing was written. Re-run with --tag={$tag} --apply --confirm-database={$database} --confirm-host={$host} to create it.");

            return self::SUCCESS;
        }

        if ((string) $this->option('confirm-database') !== $database || strtolower((string) $this->option('confirm-host')) !== $host) {
            return $this->refuse('Refusing to run: --confirm-database and --confirm-host must equal the connected database name and host. Nothing was written.');
        }

        $password = Str::password(24, symbols: false);
        $error = CredentialsFile::create($path, [
            'note' => 'Hosted QA trainee credentials. Do not commit or share. Delete after QA. Created by qa:provision-hosted-trainee.',
            'accounts' => [['role' => 'trainee', 'email' => $email, 'password' => $password]],
        ]);
        if ($error !== null) {
            return $this->refuse($error);
        }

        try {
            DB::transaction(function () use ($subscriptions, $nutrition, $audit, $admin, $plan, $email, $name, $password, $tree, $tag, $traineeRole): void {
                $trainee = new User(['name' => $name, 'email' => $email, 'locale' => 'en', 'timezone' => 'Africa/Cairo']);
                $trainee->password = Hash::make($password);
                $trainee->forceFill([
                    'is_active' => true,
                    'email_verified_at' => Carbon::now(),
                    'activated_at' => Carbon::now(),
                    'activation_source' => ActivationSource::ADMIN_GRANT->value,
                ]);
                $trainee->save();
                $trainee->roles()->attach($traineeRole->id);

                TraineeProfile::query()->create([
                    'user_id' => $trainee->id, 'date_of_birth' => '1994-03-10', 'sex' => 'male',
                    'height_cm' => 180, 'initial_weight_kg' => 80,
                ]);

                $subscription = $subscriptions->grant($admin, $trainee->fresh(), $plan, self::GRANT_REASON);
                $nutritionPlan = $nutrition->createOwn($trainee->fresh(), [
                    'title' => 'QA nutrition plan',
                    'notes' => 'Hosted QA fixture.',
                    'is_active' => true,
                    'days' => [['day_of_week' => null, 'meals' => $tree]],
                ]);

                $audit->log($admin, AuditAction::QA_FIXTURE_TRAINEE_PROVISIONED->value, $trainee, [
                    'target_user_id' => $trainee->id,
                    'plan_id' => $plan->id,
                    'subscription_id' => $subscription->id,
                    'nutrition_plan_id' => $nutritionPlan->id,
                    'tag' => $tag,
                    'via' => 'cli:qa:provision-hosted-trainee',
                ]);
            });
        } catch (Throwable $e) {
            @unlink($path);
            // Class only: a QueryException message carries SQL bindings (password hashes, profile data).
            $this->error('Provisioning failed ('.$e::class.'); nothing was created and the credentials file was removed.');

            return self::FAILURE;
        }

        $this->info("Created trainee {$email}. The password was NOT printed; it is in: {$path}");
        if (PHP_OS_FAMILY === 'Windows') {
            $this->warn('Windows ignores chmod: the file inherits the folder ACL. Restrict it (icacls) and delete it after QA.');
        }

        return self::SUCCESS;
    }

    /** Host the default connection really uses (DB_URL is parsed into the config the same way Laravel does). */
    private function connectionHost(): string
    {
        $config = (array) config('database.connections.'.config('database.default'), []);
        $config = (new ConfigurationUrlParser)->parseConfiguration($config);
        $host = $config['host'] ?? '';

        return strtolower(trim(is_array($host) ? (string) ($host[0] ?? '') : (string) $host));
    }

    private function refuse(string $message): int
    {
        $this->error($message);

        return self::FAILURE;
    }

    /**
     * Meals with catalog food items (food_id + grams, macros computed server-side) where a safe lookup finds an
     * active food with complete macros; otherwise a free-text fallback. One free-text item is always added.
     *
     * @return list<array<string, mixed>>
     */
    private function buildNutritionTree(?bool &$usedCatalog = null): array
    {
        $usedCatalog = false;
        $meals = [];

        foreach (self::MEALS as $mealIndex => [$mealName, $time, $specs]) {
            $items = [];
            foreach ($specs as [$term, $grams, $fallback]) {
                $food = $this->findFood($term);
                if ($food !== null) {
                    $usedCatalog = true;
                    $items[] = ['food_id' => $food->id, 'grams' => $grams, 'sort_order' => count($items)];
                } else {
                    $items[] = $this->freeText($fallback, count($items));
                }
            }
            if ($mealName === 'Lunch') {
                $items[] = $this->freeText(['Olive oil drizzle (estimate, not counted)', 40, 0, 0, 5], count($items));
            }
            $meals[] = ['name' => $mealName, 'meal_time' => $time, 'sort_order' => $mealIndex, 'items' => $items];
        }

        return $meals;
    }

    /** @param  array{0: string, 1: int, 2: int, 3: int, 4: int}  $spec */
    private function freeText(array $spec, int $sort): array
    {
        [$foodName, $kcal, $protein, $carbs, $fat] = $spec;

        return [
            'food_name' => $foodName, 'quantity' => 1, 'unit' => 'serving', 'kcal' => $kcal,
            'protein_g' => $protein, 'carbs_g' => $carbs, 'fat_g' => $fat, 'sort_order' => $sort,
        ];
    }

    /** Active, non-deleted food whose English name starts with the term and has complete macros; shortest name first. */
    private function findFood(string $term): ?Food
    {
        return Food::query()
            ->where('is_active', true)
            ->whereNotNull('kcal')->whereNotNull('protein_g')->whereNotNull('carbs_g')->whereNotNull('fat_g')
            ->where(function ($q) use ($term): void {
                // Whole leading word(s) only: "egg" matches "Egg, whole" but not "Eggplant".
                $term = strtolower($term);
                $q->whereRaw('lower(name_en) = ?', [$term])
                    ->orWhereRaw('lower(name_en) like ?', ["{$term},%"])
                    ->orWhereRaw('lower(name_en) like ?', ["{$term} %"]);
            })
            ->orderByRaw('length(name_en)')
            ->orderBy('id')
            ->first();
    }
}
