<?php

namespace Tests\Integration;

use App\Models\Exercise;
use App\Models\User;
use App\Models\WorkoutAssignment;
use App\Models\WorkoutProgram;
use App\Models\WorkoutProgramDay;
use App\Models\WorkoutSession;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use ReflectionMethod;
use RuntimeException;

/**
 * PostgreSQL-only checks for the P2-A schema migrations (2026_11_11_1000xx): RESTRICT on history and
 * attribution foreign keys, the new indexes, the payment/activation/exercise-request CHECKs, the partial
 * uniques, and the down() guards. Not run on SQLite. Run with `vendor/bin/phpunit -c phpunit.integration.xml`.
 */
class SchemaHardeningP2Test extends IntegrationTestCase
{
    private const HISTORY_FKS = [
        ['coach_trainee_relationships', 'coach_id'],
        ['coach_trainee_relationships', 'trainee_id'],
        ['workout_programs', 'coach_id'],
        ['workout_programs', 'trainee_owner_id'],
        ['workout_assignments', 'trainee_id'],
        ['workout_sessions', 'trainee_id'],
        ['cardio_sessions', 'trainee_id'],
        ['body_measurements', 'trainee_id'],
        ['personal_records', 'trainee_id'],
        ['schedule_entries', 'trainee_id'],
        ['user_achievements', 'user_id'],
    ];

    private const ATTRIBUTION_FKS = [
        ['audit_logs', 'actor_user_id'],
        ['exercise_requests', 'reviewed_by'],
        ['workout_assignments', 'assigned_by'],
        ['workout_sessions', 'deleted_by'],
        ['cardio_sessions', 'deleted_by'],
        ['body_measurements', 'deleted_by'],
        ['nutrition_plans', 'deleted_by'],
        ['nutrition_plan_days', 'deleted_by'],
        ['nutrition_meals', 'deleted_by'],
        ['nutrition_items', 'deleted_by'],
    ];

    private function user(string $email): User
    {
        return User::factory()->create(['email' => $email, 'email_verified_at' => now(), 'is_active' => true]);
    }

    private function row(array $attributes = []): array
    {
        return array_merge(['created_at' => now(), 'updated_at' => now()], $attributes);
    }

    private function migration(string $file): object
    {
        $migrator = app('migrator');

        // resolvePath() is protected; it caches by path, so the instance is the one the schema was built with.
        return (new ReflectionMethod($migrator, 'resolvePath'))->invoke($migrator, database_path("migrations/{$file}.php"));
    }

    /** Runs inside a savepoint so a failed statement does not abort the test transaction (SQLSTATE 25P02). */
    private function assertRejected(callable $callback, ?string $sqlState = null): void
    {
        try {
            DB::transaction(fn () => $callback());
        } catch (QueryException $e) {
            if ($sqlState !== null) {
                $this->assertSame($sqlState, $e->getCode());
            }
            $this->assertTrue(true);

            return;
        }

        $this->fail('Expected a database constraint violation.');
    }

    private function deleteRule(string $table, string $column): ?string
    {
        $row = DB::selectOne(
            "SELECT c.confdeltype FROM pg_constraint c
             JOIN pg_attribute a ON a.attrelid = c.conrelid AND a.attnum = c.conkey[1]
             WHERE c.contype = 'f' AND c.conrelid = ?::regclass AND c.confrelid = 'users'::regclass
               AND array_length(c.conkey, 1) = 1 AND a.attname = ?",
            [$table, $column]
        );

        return $row?->confdeltype;
    }

    private function constraintExists(string $name): bool
    {
        return DB::selectOne('SELECT 1 AS found FROM pg_constraint WHERE conname = ?', [$name]) !== null;
    }

    private function indexExists(string $name): bool
    {
        return DB::selectOne('SELECT 1 AS found FROM pg_indexes WHERE indexname = ?', [$name]) !== null;
    }

    private function plan(User $admin): int
    {
        return DB::table('subscription_plans')->insertGetId($this->row([
            'name' => 'Plan '.uniqid(), 'name_normalized' => 'plan '.uniqid(), 'account_type' => 'trainee',
            'duration_unit' => 'months', 'duration_value' => 1, 'price_minor' => 65000, 'currency' => 'EGP',
            'is_active' => true, 'created_by' => $admin->id,
        ]));
    }

    /** Each call uses a fresh plan unless plan_id is given, so the open-payment partial uniques never collide. */
    private function payment(User $user, int $plan, array $overrides = []): int
    {
        $reference = 'R'.uniqid();

        return DB::table('payments')->insertGetId($this->row(array_merge([
            'user_id' => $user->id, 'account_type' => 'trainee', 'plan_id' => $this->plan($user), 'plan_name' => 'P',
            'duration_unit' => 'months', 'duration_value' => 1, 'price_minor' => 65000, 'discount_minor' => 0,
            'final_minor' => 65000, 'currency' => 'EGP', 'method' => 'vodafone_cash', 'payer_identifier' => '0100',
            'transaction_reference' => $reference, 'transaction_reference_normalized' => $reference,
            'reported_amount_minor' => 65000, 'transaction_date' => '2026-11-01', 'status' => 'submitted',
            'submitted_at' => now(),
        ], $overrides)));
    }

    private function discountedPayment(User $user, User $admin, int $plan, array $discount): int
    {
        $discountId = DB::table('discounts')->insertGetId($this->row([
            'trainee_id' => $user->id, 'type' => 'percent', 'percent_bp' => 1000, 'created_by' => $admin->id,
        ]));

        return $this->payment($user, $plan, array_merge([
            'discount_id' => $discountId, 'discount_minor' => 6500, 'final_minor' => 58500,
            'discount_type' => null, 'discount_amount_minor' => null, 'discount_percent_bp' => null,
        ], $discount));
    }

    /** Receipts are one per payment, so each call creates its own payment. */
    private function receipt(User $admin, User $user, array $overrides = []): int
    {
        return DB::table('receipts')->insertGetId(array_merge([
            'payment_id' => $this->payment($user, 0), 'user_id' => $user->id, 'year' => 2026, 'sequence' => random_int(1, 1000000),
            'number' => 'x', 'issued_by' => $admin->id, 'issued_at' => now(), 'customer_name' => 'N',
            'customer_email' => 'n@example.com', 'plan_name' => 'P', 'duration_unit' => 'months',
            'duration_value' => 1, 'currency' => 'EGP', 'total_minor' => 65000,
        ], $overrides));
    }

    private function relationship(User $coach, User $trainee, string $status = 'pending'): int
    {
        return DB::table('coach_trainee_relationships')->insertGetId($this->row([
            'coach_id' => $coach->id, 'trainee_id' => $trainee->id, 'relationship_type' => 'primary', 'status' => $status,
            'started_at' => $status === 'active' ? now() : null,
        ]));
    }

    private function exerciseRequest(User $coach, array $overrides = []): int
    {
        return DB::table('exercise_requests')->insertGetId($this->row(array_merge([
            'requested_by' => $coach->id, 'name' => 'Req '.uniqid(), 'muscle_group' => 'legs', 'status' => 'pending',
        ], $overrides)));
    }

    // ---- 100001 / 100002: foreign key delete rules ------------------------------------------------

    public function test_history_and_attribution_foreign_keys_are_restrict_and_created_by_stays_set_null(): void
    {
        foreach ([...self::HISTORY_FKS, ...self::ATTRIBUTION_FKS] as [$table, $column]) {
            $this->assertSame('r', $this->deleteRule($table, $column), "{$table}.{$column} should be RESTRICT");
        }

        $this->assertSame('n', $this->deleteRule('exercises', 'created_by'));
        // Account data is untouched by this change.
        $this->assertSame('c', $this->deleteRule('user_roles', 'user_id'));
    }

    public function test_deleting_users_referenced_by_history_or_attribution_is_restricted(): void
    {
        $coach = $this->user('p2-coach-1@example.com');
        $trainee = $this->user('p2-trainee-1@example.com');
        $admin = $this->user('p2-admin-1@example.com');

        $program = WorkoutProgram::create(['coach_id' => $coach->id, 'name' => 'Program', 'is_active' => true]);
        WorkoutProgramDay::create(['workout_program_id' => $program->id, 'day_number' => 1, 'name' => 'Day 1']);
        WorkoutAssignment::create([
            'workout_program_id' => $program->id, 'trainee_id' => $trainee->id, 'assigned_by' => $admin->id,
            'starts_on' => now()->toDateString(), 'status' => 'active',
        ]);
        DB::table('audit_logs')->insert(['actor_user_id' => $admin->id, 'action' => 'x', 'entity_type' => 'y']);

        // 23001 is PostgreSQL's restrict_violation (NO ACTION would report 23503).
        $this->assertRejected(fn () => DB::table('users')->where('id', $coach->id)->delete(), '23001');
        $this->assertRejected(fn () => DB::table('users')->where('id', $trainee->id)->delete(), '23001');
        $this->assertRejected(fn () => DB::table('users')->where('id', $admin->id)->delete(), '23001');

        $this->assertDatabaseHas('users', ['id' => $coach->id]);
        $this->assertSame(1, DB::table('audit_logs')->where('actor_user_id', $admin->id)->count());
    }

    public function test_exercise_created_by_is_still_set_null_on_user_delete(): void
    {
        $author = $this->user('p2-author@example.com');
        $exerciseId = DB::table('exercises')->insertGetId($this->row([
            'created_by' => $author->id, 'name' => 'Authored Lift', 'muscle_group' => 'legs', 'is_public' => true,
        ]));

        DB::table('users')->where('id', $author->id)->delete();

        $this->assertNull(DB::table('exercises')->where('id', $exerciseId)->value('created_by'));
    }

    public function test_fk_down_restores_cascade_and_set_null_and_up_restores_restrict(): void
    {
        $history = $this->migration('2026_11_11_100001_restrict_history_user_foreign_keys');
        $attribution = $this->migration('2026_11_11_100002_restrict_attribution_foreign_keys');

        $history->down();
        $attribution->down();

        foreach (self::HISTORY_FKS as [$table, $column]) {
            $this->assertSame('c', $this->deleteRule($table, $column), "{$table}.{$column} down() should be CASCADE");
        }
        foreach (self::ATTRIBUTION_FKS as [$table, $column]) {
            $this->assertSame('n', $this->deleteRule($table, $column), "{$table}.{$column} down() should be SET NULL");
        }

        // With CASCADE restored, a raw user delete cascades again (the behaviour this migration prevents).
        $trainee = $this->user('p2-down-trainee@example.com');
        DB::table('body_measurements')->insert($this->row(['trainee_id' => $trainee->id, 'weight_kg' => 80, 'measured_on' => '2026-11-01']));
        DB::table('users')->where('id', $trainee->id)->delete();
        $this->assertSame(0, DB::table('body_measurements')->count());

        $history->up();
        $attribution->up();

        foreach ([...self::HISTORY_FKS, ...self::ATTRIBUTION_FKS] as [$table, $column]) {
            $this->assertSame('r', $this->deleteRule($table, $column));
        }
    }

    // ---- 100003: indexes ----------------------------------------------------------------------------

    public function test_missing_indexes_exist_and_down_removes_them(): void
    {
        $names = [
            'payments_relationship_id_index', 'payments_plan_id_index', 'personal_records_exercise_id_index',
            'personal_records_workout_session_id_index', 'personal_records_workout_set_id_index',
            'schedule_entries_workout_assignment_id_index', 'schedule_entries_workout_program_day_id_index',
            'cardio_sessions_schedule_entry_id_index', 'cardio_sessions_workout_day_cardio_item_id_index',
            'nutrition_plans_relationship_id_index', 'audit_logs_created_at_index', 'workout_sessions_trainee_completed_index',
            'subscriptions_plan_id_index', 'activation_codes_plan_id_index', 'discounts_plan_id_index',
            'relationship_services_plan_id_index',
        ];

        foreach ($names as $name) {
            $this->assertTrue($this->indexExists($name), "{$name} should exist");
        }

        $definition = DB::selectOne("SELECT indexdef FROM pg_indexes WHERE indexname = 'workout_sessions_trainee_completed_index'")->indexdef;
        $this->assertStringContainsString('(trainee_id, completed_at)', $definition);
        $this->assertStringContainsString('deleted_at IS NULL', $definition);

        $migration = $this->migration('2026_11_11_100003_add_missing_indexes');
        $migration->down();
        foreach ($names as $name) {
            $this->assertFalse($this->indexExists($name));
        }

        $migration->up();
        $migration->up(); // IF NOT EXISTS: idempotent.
        foreach ($names as $name) {
            $this->assertTrue($this->indexExists($name));
        }
    }

    // ---- 100004: payment / receipt / subscription / activation checks ---------------------------------

    public function test_payment_discount_value_check(): void
    {
        $admin = $this->user('p2-pay-admin-1@example.com');
        $user = $this->user('p2-pay-user-1@example.com');
        $plan = $this->plan($admin);

        // No discount at all (NULL type) passes.
        $this->assertIsInt($this->payment($user, $plan, ['transaction_reference' => 'A1', 'transaction_reference_normalized' => 'A1']));

        // Valid percent and valid fixed snapshots pass (discount_id is unique while reserved, hence separate users).
        $this->assertIsInt($this->discountedPayment($user, $admin, $plan, ['discount_type' => 'percent', 'discount_percent_bp' => 1000, 'transaction_reference' => 'A2', 'transaction_reference_normalized' => 'A2']));
        $other = $this->user('p2-pay-user-2@example.com');
        $this->assertIsInt($this->discountedPayment($other, $admin, $plan, ['discount_type' => 'fixed', 'discount_amount_minor' => 6500, 'transaction_reference' => 'A3', 'transaction_reference_normalized' => 'A3']));

        $bad = [
            'fixed without amount' => ['discount_type' => 'fixed'],
            'fixed zero amount' => ['discount_type' => 'fixed', 'discount_amount_minor' => 0],
            'fixed negative amount' => ['discount_type' => 'fixed', 'discount_amount_minor' => -5],
            'fixed with percent' => ['discount_type' => 'fixed', 'discount_amount_minor' => 6500, 'discount_percent_bp' => 1000],
            'percent without value' => ['discount_type' => 'percent'],
            'percent zero' => ['discount_type' => 'percent', 'discount_percent_bp' => 0],
            'percent above 100%' => ['discount_type' => 'percent', 'discount_percent_bp' => 10001],
            'percent with amount' => ['discount_type' => 'percent', 'discount_percent_bp' => 1000, 'discount_amount_minor' => 6500],
        ];

        foreach (array_values($bad) as $i => $attributes) {
            $this->assertRejected(fn () => $this->discountedPayment($user, $admin, $plan, $attributes + ['transaction_reference' => "B{$i}", 'transaction_reference_normalized' => "B{$i}"]));
        }
    }

    public function test_payment_amount_sign_check_allows_null_and_zero_but_not_negative(): void
    {
        $admin = $this->user('p2-pay-admin-2@example.com');
        $user = $this->user('p2-pay-user-3@example.com');
        $plan = $this->plan($admin);

        // NULL evidence size and a zero reported amount (a free payment) are fine.
        $this->assertIsInt($this->payment($user, $plan, ['evidence_size' => null, 'reported_amount_minor' => 0, 'transaction_reference' => 'S1', 'transaction_reference_normalized' => 'S1']));
        $this->assertIsInt($this->payment($user, $plan, ['evidence_size' => 0, 'transaction_reference' => 'S2', 'transaction_reference_normalized' => 'S2']));
        $this->assertIsInt($this->payment($user, $plan, ['final_minor' => 0, 'discount_minor' => 0, 'price_minor' => 0, 'method' => null, 'payer_identifier' => null, 'transaction_reference' => null, 'transaction_reference_normalized' => null, 'reported_amount_minor' => null, 'transaction_date' => null]));

        $this->assertRejected(fn () => $this->payment($user, $plan, ['reported_amount_minor' => -1, 'transaction_reference' => 'S3', 'transaction_reference_normalized' => 'S3']));
        $this->assertRejected(fn () => $this->payment($user, $plan, ['evidence_size' => -1, 'transaction_reference' => 'S4', 'transaction_reference_normalized' => 'S4']));
    }

    public function test_currency_checks_on_payments_subscriptions_and_receipts(): void
    {
        $admin = $this->user('p2-cur-admin@example.com');
        $user = $this->user('p2-cur-user@example.com');
        $plan = $this->plan($admin);

        foreach (['egp', 'EG', 'EGPX', '123', 'E1P'] as $i => $currency) {
            $this->assertRejected(fn () => $this->payment($user, $plan, ['currency' => $currency, 'transaction_reference' => "C{$i}x", 'transaction_reference_normalized' => "C{$i}x"]));
            $this->assertRejected(fn () => $this->receipt($admin, $user, ['currency' => $currency]));
        }

        // NULL is rejected as well (NOT NULL column or the check; either way the write fails).
        $this->assertRejected(fn () => $this->payment($user, $plan, ['currency' => null, 'transaction_reference' => 'CN', 'transaction_reference_normalized' => 'CN']));

        $subscription = fn (string $currency) => DB::table('subscriptions')->insertGetId($this->row([
            'user_id' => $user->id, 'account_type' => 'trainee', 'plan_id' => $plan, 'plan_name' => 'P', 'plan_account_type' => 'trainee',
            'duration_unit' => 'months', 'duration_value' => 1, 'price_minor' => 65000, 'currency' => $currency, 'status' => 'scheduled',
            'source' => 'admin_grant', 'granted_by' => $admin->id, 'grant_reason' => 'x',
            'starts_at' => now()->addDay(), 'ends_at' => now()->addDays(31),
        ]));
        $this->assertRejected(fn () => $subscription('egp'));
        $this->assertRejected(fn () => $subscription('EG'));
        $this->assertIsInt($subscription('USD'));
    }

    public function test_duration_unit_checks_on_payments_and_receipts(): void
    {
        $admin = $this->user('p2-dur-admin@example.com');
        $user = $this->user('p2-dur-user@example.com');
        $plan = $this->plan($admin);

        $this->assertRejected(fn () => $this->payment($user, $plan, ['duration_unit' => 'weeks', 'transaction_reference' => 'D1', 'transaction_reference_normalized' => 'D1']));
        $this->assertRejected(fn () => $this->payment($user, $plan, ['duration_unit' => 'DAYS', 'transaction_reference' => 'D2', 'transaction_reference_normalized' => 'D2']));
        $this->assertRejected(fn () => $this->receipt($admin, $user, ['duration_unit' => 'weeks']));
        $this->assertRejected(fn () => $this->payment($user, $plan, ['duration_unit' => null, 'transaction_reference' => 'D3', 'transaction_reference_normalized' => 'D3']));

        foreach (['days', 'months', 'years'] as $i => $unit) {
            $this->assertIsInt($this->payment($user, $plan, ['duration_unit' => $unit, 'transaction_reference' => "Dok{$i}", 'transaction_reference_normalized' => "Dok{$i}"]));
        }
    }

    public function test_receipt_method_check_allows_null_and_known_methods_and_inserts_through_the_immutability_trigger(): void
    {
        $admin = $this->user('p2-rm-admin@example.com');
        $user = $this->user('p2-rm-user@example.com');

        $this->assertRejected(fn () => $this->receipt($admin, $user, ['method' => 'cash']));
        $this->assertRejected(fn () => $this->receipt($admin, $user, ['method' => 'VODAFONE_CASH']));

        $this->assertIsInt($this->receipt($admin, $user, ['method' => null, 'number' => 'OMR-2026-000001', 'sequence' => 1]));
        $this->assertIsInt($this->receipt($admin, $user, ['method' => 'vodafone_cash', 'number' => 'OMR-2026-000002', 'sequence' => 2]));
        $this->assertIsInt($this->receipt($admin, $user, ['method' => 'bank_transfer', 'number' => 'OMR-2026-000003', 'sequence' => 3]));
    }

    public function test_adding_and_validating_checks_works_on_a_populated_immutable_receipts_table(): void
    {
        $admin = $this->user('p2-rv-admin@example.com');
        $user = $this->user('p2-rv-user@example.com');
        $this->receipt($admin, $user, ['number' => 'OMR-2026-000001', 'sequence' => 1]);

        // The receipts trigger forbids UPDATE/DELETE; re-running the migration (DROP + ADD NOT VALID + VALIDATE
        // on the populated table) must not trip it.
        $migration = $this->migration('2026_11_11_100004_add_payment_activation_checks');
        $migration->up();

        $this->assertTrue($this->constraintExists('receipts_currency_check'));
        $this->assertSame(1, DB::table('receipts')->count());
    }

    public function test_activation_code_redeemed_target_check_and_partial_uniques(): void
    {
        $admin = $this->user('p2-ac-admin@example.com');
        $user = $this->user('p2-ac-user@example.com');
        $plan = $this->plan($admin);

        $paymentIds = [];
        foreach (range(1, 4) as $n) {
            $paymentIds[$n] = $this->payment($user, $plan, ['status' => 'approved', 'reviewed_by' => $admin->id, 'reviewed_at' => now(), 'transaction_reference' => "AC{$n}", 'transaction_reference_normalized' => "AC{$n}"]);
        }

        $subscription = fn (string $reference) => DB::table('subscriptions')->insertGetId($this->row([
            'user_id' => $user->id, 'account_type' => 'trainee', 'plan_id' => $plan, 'plan_name' => 'P', 'plan_account_type' => 'trainee',
            'duration_unit' => 'months', 'duration_value' => 1, 'price_minor' => 65000, 'currency' => 'EGP', 'status' => 'expired',
            'source' => 'admin_grant', 'granted_by' => $admin->id, 'grant_reason' => $reference,
            'starts_at' => now()->subDays(60 + strlen($reference)), 'ends_at' => now()->subDays(30 + strlen($reference)),
        ]));
        $subA = $subscription('a');
        $subB = $subscription('bb');

        $code = fn (int $payment, string $hash, array $extra = []) => DB::table('activation_codes')->insertGetId($this->row(array_merge([
            'payment_id' => $payment, 'user_id' => $user->id, 'plan_id' => $plan, 'code_hash' => str_repeat($hash, 64),
            'prefix' => 'ABCD', 'issued_by' => $admin->id, 'expires_at' => now()->addDays(30),
        ], $extra)));

        // Unredeemed with no target passes; redeemed with a subscription target passes.
        $this->assertIsInt($code($paymentIds[1], 'a'));
        $this->assertIsInt($code($paymentIds[2], 'b', ['redeemed_at' => now(), 'redeemed_subscription_id' => $subA]));

        // Redeemed without any target, and a target without redeemed_at, are both rejected.
        $this->assertRejected(fn () => $code($paymentIds[3], 'c', ['redeemed_at' => now()]));
        $this->assertRejected(fn () => $code($paymentIds[3], 'c', ['redeemed_subscription_id' => $subB]));

        // The same subscription cannot be the target of two codes (partial unique).
        $this->assertRejected(fn () => $code($paymentIds[3], 'd', ['redeemed_at' => now(), 'redeemed_subscription_id' => $subA]), '23505');
        // Two unredeemed codes (NULL targets) never collide with the partial unique.
        $this->assertIsInt($code($paymentIds[3], 'e'));
        $this->assertIsInt($code($paymentIds[4], 'f'));
    }

    public function test_activation_code_relationship_service_target_is_unique(): void
    {
        $admin = $this->user('p2-acs-admin@example.com');
        $coach = $this->user('p2-acs-coach@example.com');
        $trainee = $this->user('p2-acs-trainee@example.com');
        $plan = $this->plan($admin);
        $relationship = $this->relationship($coach, $trainee, 'active');

        $entitlement = DB::table('relationship_services')->insertGetId($this->row([
            'relationship_id' => $relationship, 'service' => 'workout', 'starts_at' => now(), 'ends_at' => now()->addMonth(),
            'source' => 'admin_grant', 'granted_by' => $admin->id, 'grant_reason' => 'x', 'plan_id' => $plan,
        ]));

        $payments = [];
        foreach ([1, 2] as $n) {
            $payments[$n] = $this->payment($trainee, $plan, ['status' => 'approved', 'reviewed_by' => $admin->id, 'reviewed_at' => now(), 'transaction_reference' => "AS{$n}", 'transaction_reference_normalized' => "AS{$n}"]);
        }
        $code = fn (int $payment, string $hash) => DB::table('activation_codes')->insertGetId($this->row([
            'payment_id' => $payment, 'user_id' => $trainee->id, 'plan_id' => $plan, 'code_hash' => str_repeat($hash, 64),
            'prefix' => 'ABCD', 'issued_by' => $admin->id, 'expires_at' => now()->addDays(30),
            'redeemed_at' => now(), 'redeemed_relationship_service_id' => $entitlement,
        ]));

        $this->assertIsInt($code($payments[1], 'a'));
        $this->assertRejected(fn () => $code($payments[2], 'b'), '23505');
    }

    public function test_weight_reps_sets_cannot_carry_added_load(): void
    {
        $coach = $this->user('p2-ws-coach@example.com');
        $trainee = $this->user('p2-ws-trainee@example.com');
        $exercise = Exercise::create(['created_by' => $coach->id, 'name' => 'Load Test Squat', 'muscle_group' => 'legs', 'equipment' => 'barbell', 'is_public' => true]);
        $program = WorkoutProgram::create(['coach_id' => $coach->id, 'name' => 'Program', 'is_active' => true]);
        WorkoutProgramDay::create(['workout_program_id' => $program->id, 'day_number' => 1, 'name' => 'Day 1']);
        $assignment = WorkoutAssignment::create([
            'workout_program_id' => $program->id, 'trainee_id' => $trainee->id, 'assigned_by' => $coach->id,
            'starts_on' => now()->toDateString(), 'status' => 'active',
        ]);
        $session = WorkoutSession::create([
            'workout_assignment_id' => $assignment->id, 'trainee_id' => $trainee->id,
            'started_at' => now()->subHour(), 'completed_at' => now(),
        ]);

        $number = 0;
        $set = function (array $attributes) use (&$number, $session, $exercise) {
            return DB::table('workout_sets')->insertGetId(array_merge([
                'workout_session_id' => $session->id, 'exercise_id' => $exercise->id, 'set_number' => ++$number,
                'metric_type' => 'weight_reps', 'reps' => 5, 'is_completed' => true, 'created_at' => now(), 'updated_at' => now(),
            ], $attributes));
        };

        $this->assertIsInt($set(['added_load_kg' => null]));
        $this->assertRejected(fn () => $set(['added_load_kg' => 10]));
        $this->assertRejected(fn () => $set(['added_load_kg' => 0]));
        // Bodyweight sets keep their added load.
        $this->assertIsInt($set(['metric_type' => 'bodyweight_reps', 'added_load_kg' => 10]));
    }

    public function test_payment_activation_migration_down_drops_everything_and_up_restores_it(): void
    {
        $constraints = [
            'payments_discount_value_check', 'payments_amount_sign_check', 'payments_currency_check',
            'subscriptions_currency_check', 'receipts_currency_check', 'payments_duration_unit_check',
            'receipts_duration_unit_check', 'receipts_method_check', 'activation_codes_redeemed_target_check',
            'workout_sets_weight_reps_no_load_check',
        ];
        $indexes = ['activation_codes_redeemed_subscription_unique', 'activation_codes_redeemed_relationship_service_unique'];

        foreach ($constraints as $name) {
            $this->assertTrue($this->constraintExists($name), $name);
        }
        foreach ($indexes as $name) {
            $this->assertTrue($this->indexExists($name), $name);
        }

        $migration = $this->migration('2026_11_11_100004_add_payment_activation_checks');
        $migration->down();

        foreach ($constraints as $name) {
            $this->assertFalse($this->constraintExists($name), $name);
        }
        foreach ($indexes as $name) {
            $this->assertFalse($this->indexExists($name), $name);
        }
        // The pre-existing weaker rules are untouched by down().
        $this->assertTrue($this->constraintExists('payments_method_check'));
        $this->assertTrue($this->constraintExists('activation_codes_state_check'));

        $migration->up();
        foreach ($constraints as $name) {
            $this->assertTrue($this->constraintExists($name), $name);
        }
    }

    public function test_up_fails_validation_and_changes_nothing_when_existing_rows_violate_a_check(): void
    {
        $admin = $this->user('p2-val-admin@example.com');
        $user = $this->user('p2-val-user@example.com');
        $plan = $this->plan($admin);
        $migration = $this->migration('2026_11_11_100004_add_payment_activation_checks');

        $migration->down();
        $badPayment = $this->payment($user, $plan, ['currency' => 'egp', 'transaction_reference' => 'VB', 'transaction_reference_normalized' => 'VB']);

        try {
            DB::transaction(fn () => $migration->up());
            $this->fail('Expected VALIDATE to fail on the pre-existing bad row.');
        } catch (QueryException $e) {
            $this->assertSame('23514', $e->getCode());
        }

        $this->assertSame('egp', trim((string) DB::table('payments')->where('id', $badPayment)->value('currency')));
    }

    // ---- 100005: exercise request state --------------------------------------------------------------

    public function test_exercise_request_state_check(): void
    {
        $coach = $this->user('p2-er-coach@example.com');
        $admin = $this->user('p2-er-admin@example.com');
        $exercise = DB::table('exercises')->insertGetId($this->row(['created_by' => $admin->id, 'name' => 'Approved One', 'muscle_group' => 'legs', 'is_public' => true]));
        $now = now();
        $n = 0;
        $request = function (array $overrides) use ($coach, &$n) {
            return $this->exerciseRequest($coach, $overrides + ['name' => 'Req '.++$n]);
        };

        // Valid states, including a rejected request with and without a reason.
        $this->assertIsInt($request([]));
        $this->assertIsInt($request(['status' => 'approved', 'reviewed_by' => $admin->id, 'reviewed_at' => $now, 'approved_exercise_id' => $exercise]));
        $this->assertIsInt($request(['status' => 'rejected', 'reviewed_by' => $admin->id, 'reviewed_at' => $now, 'rejection_reason' => 'Duplicate']));
        $this->assertIsInt($request(['status' => 'rejected', 'reviewed_by' => $admin->id, 'reviewed_at' => $now]));

        // Pending with any review data.
        $this->assertRejected(fn () => $request(['reviewed_by' => $admin->id]));
        $this->assertRejected(fn () => $request(['reviewed_at' => $now]));
        $this->assertRejected(fn () => $request(['approved_exercise_id' => $exercise]));
        $this->assertRejected(fn () => $request(['rejection_reason' => 'x']));
        // Approved missing a piece (NULL cases) or with a rejection reason is fine only if complete.
        $this->assertRejected(fn () => $request(['status' => 'approved', 'reviewed_at' => $now, 'approved_exercise_id' => $exercise]));
        $this->assertRejected(fn () => $request(['status' => 'approved', 'reviewed_by' => $admin->id, 'approved_exercise_id' => $exercise]));
        $this->assertRejected(fn () => $request(['status' => 'approved', 'reviewed_by' => $admin->id, 'reviewed_at' => $now]));
        // Rejected missing reviewer or time, or pointing at an exercise.
        $this->assertRejected(fn () => $request(['status' => 'rejected', 'reviewed_at' => $now]));
        $this->assertRejected(fn () => $request(['status' => 'rejected', 'reviewed_by' => $admin->id]));
        $this->assertRejected(fn () => $request(['status' => 'rejected', 'reviewed_by' => $admin->id, 'reviewed_at' => $now, 'approved_exercise_id' => $exercise]));
    }

    public function test_exercise_request_state_check_down_and_up(): void
    {
        $coach = $this->user('p2-erd-coach@example.com');
        $migration = $this->migration('2026_11_11_100005_add_exercise_request_state_check');

        $this->assertTrue($this->constraintExists('exercise_requests_state_check'));
        $migration->down();
        $this->assertFalse($this->constraintExists('exercise_requests_state_check'));

        // Without the check a half-reviewed row is accepted again; up() then refuses to validate it.
        $id = $this->exerciseRequest($coach, ['status' => 'approved']);
        try {
            DB::transaction(fn () => $migration->up());
            $this->fail('Expected VALIDATE to fail on the pre-existing bad row.');
        } catch (QueryException $e) {
            $this->assertSame('23514', $e->getCode());
        }

        DB::table('exercise_requests')->where('id', $id)->delete();
        $migration->up();
        $this->assertTrue($this->constraintExists('exercise_requests_state_check'));
    }

    // ---- 100006: unique public exercise names ----------------------------------------------------------

    public function test_public_exercise_names_are_unique_case_and_whitespace_insensitively(): void
    {
        $coach = $this->user('p2-name-coach@example.com');
        $insert = fn (string $name, bool $public, ?int $owner = null) => DB::table('exercises')->insertGetId($this->row([
            'created_by' => $coach->id, 'name' => $name, 'muscle_group' => 'legs', 'is_public' => $public,
        ]));

        $insert('Deadlift', true);
        $this->assertRejected(fn () => $insert('deadlift', true), '23505');
        $this->assertRejected(fn () => $insert('  DEADLIFT  ', true), '23505');

        // Private exercises (and a private copy of a public name) are not constrained.
        $this->assertIsInt($insert('Deadlift', false));
        $this->assertIsInt($insert('Deadlift', false));
        $this->assertIsInt($insert('Romanian Deadlift', true));
    }

    public function test_public_exercise_name_unique_down_and_up(): void
    {
        $coach = $this->user('p2-name-coach-2@example.com');
        $migration = $this->migration('2026_11_11_100006_unique_public_exercise_names');

        $migration->down();
        $this->assertFalse($this->indexExists('exercises_public_name_unique'));

        foreach (['Bench', 'bench'] as $name) {
            DB::table('exercises')->insert($this->row(['created_by' => $coach->id, 'name' => $name, 'muscle_group' => 'chest', 'is_public' => true]));
        }

        // Existing duplicates make the CREATE fail loudly, leaving nothing half-applied.
        $this->assertRejected(fn () => $migration->up(), '23505');

        DB::table('exercises')->where('name', 'bench')->delete();
        $migration->up();
        $this->assertTrue($this->indexExists('exercises_public_name_unique'));
    }

    // ---- 100007: pending primary index ----------------------------------------------------------------

    public function test_pending_primary_index_is_dropped_and_down_guards_against_multiple_pending_requests(): void
    {
        $this->assertFalse($this->indexExists('coach_trainee_relationships_pending_primary_unique'));

        $coachA = $this->user('p2-pp-coach-a@example.com');
        $coachB = $this->user('p2-pp-coach-b@example.com');
        $trainee = $this->user('p2-pp-trainee@example.com');
        $this->relationship($coachA, $trainee);
        $this->relationship($coachB, $trainee);

        $migration = $this->migration('2026_11_11_100007_drop_pending_primary_request_index');

        try {
            $migration->down();
            $this->fail('Expected the down() guard to refuse.');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString('more than one pending primary request', $e->getMessage());
        }
        $this->assertFalse($this->indexExists('coach_trainee_relationships_pending_primary_unique'));
        $this->assertSame(2, DB::table('coach_trainee_relationships')->where('trainee_id', $trainee->id)->count());
    }

    public function test_pending_primary_index_down_recreates_the_unique_when_safe_and_up_drops_it_again(): void
    {
        $coachA = $this->user('p2-pr-coach-a@example.com');
        $coachB = $this->user('p2-pr-coach-b@example.com');
        $trainee = $this->user('p2-pr-trainee@example.com');
        $this->relationship($coachA, $trainee);

        $migration = $this->migration('2026_11_11_100007_drop_pending_primary_request_index');
        $migration->down();
        $this->assertTrue($this->indexExists('coach_trainee_relationships_pending_primary_unique'));
        $this->assertRejected(fn () => $this->relationship($coachB, $trainee), '23505');

        $migration->up();
        $this->assertFalse($this->indexExists('coach_trainee_relationships_pending_primary_unique'));
        $this->assertIsInt($this->relationship($coachB, $trainee));
    }
}
