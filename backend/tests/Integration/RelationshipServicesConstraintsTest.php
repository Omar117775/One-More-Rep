<?php

namespace Tests\Integration;

use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use RuntimeException;

/**
 * PostgreSQL-only checks for the multi-coach migrations 2026_11_08_100001/100002: several active coaches
 * per trainee, the active-pair unique, the composite FK target, and every NULL-safe CHECK and index of
 * relationship_services. Run against the isolated test database (phpunit.integration.xml).
 */
class RelationshipServicesConstraintsTest extends IntegrationTestCase
{
    private function user(string $email): User
    {
        return User::factory()->create(['email' => $email, 'email_verified_at' => now(), 'is_active' => true]);
    }

    private function row(array $attributes = []): array
    {
        return array_merge(['created_at' => now(), 'updated_at' => now()], $attributes);
    }

    private function assertRejected(callable $callback): void
    {
        try {
            DB::transaction($callback);
            $this->fail('Expected a database constraint violation.');
        } catch (QueryException) {
            $this->assertTrue(true);
        }
    }

    private function relationship(User $coach, User $trainee, string $status = 'active'): int
    {
        return DB::table('coach_trainee_relationships')->insertGetId($this->row([
            'coach_id' => $coach->id, 'trainee_id' => $trainee->id, 'relationship_type' => 'primary', 'status' => $status,
            'started_at' => now(), 'ended_at' => $status === 'active' ? null : now(),
        ]));
    }

    /** A valid admin-grant row; override to break exactly one rule. */
    private function entitlement(int $relationship, User $admin, array $overrides = []): array
    {
        return $this->row(array_merge([
            'relationship_id' => $relationship, 'service' => 'workout', 'starts_at' => now()->subDay(), 'ends_at' => null,
            'source' => 'admin_grant', 'granted_by' => $admin->id, 'grant_reason' => 'Test grant',
        ], $overrides));
    }

    private function payment(User $user, User $admin): int
    {
        $plan = DB::table('subscription_plans')->insertGetId($this->row([
            'name' => 'Plan '.uniqid(), 'name_normalized' => 'plan '.uniqid(), 'account_type' => 'trainee',
            'duration_unit' => 'months', 'duration_value' => 1, 'price_minor' => 65000, 'currency' => 'EGP',
            'is_active' => true, 'created_by' => $admin->id,
        ]));

        return DB::table('payments')->insertGetId($this->row([
            'user_id' => $user->id, 'account_type' => 'trainee', 'plan_id' => $plan, 'plan_name' => 'P',
            'duration_unit' => 'months', 'duration_value' => 1, 'price_minor' => 65000, 'discount_minor' => 0,
            'final_minor' => 65000, 'currency' => 'EGP', 'method' => 'vodafone_cash', 'payer_identifier' => '0100',
            'transaction_reference' => 'R'.uniqid(), 'transaction_reference_normalized' => 'R'.uniqid(),
            'reported_amount_minor' => 65000, 'transaction_date' => '2026-11-01', 'status' => 'submitted',
            'submitted_at' => now(),
        ]));
    }

    public function test_a_trainee_may_have_two_active_coaches_but_not_a_duplicate_active_pair(): void
    {
        $trainee = $this->user('mc-trainee-1@example.com');
        $coachA = $this->user('mc-coach-a1@example.com');
        $coachB = $this->user('mc-coach-b1@example.com');

        $this->relationship($coachA, $trainee);
        $this->relationship($coachB, $trainee);
        $this->assertSame(2, DB::table('coach_trainee_relationships')->where('trainee_id', $trainee->id)->where('status', 'active')->count());

        $this->assertRejected(fn () => $this->relationship($coachA, $trainee));

        // History is unaffected: an ended row for the same pair is fine.
        $this->relationship($coachA, $trainee, 'ended');
        $this->assertTrue(true);
    }

    public function test_the_single_coach_indexes_are_gone_and_the_composite_target_exists(): void
    {
        $names = DB::table('pg_indexes')->where('tablename', 'coach_trainee_relationships')->pluck('indexname')->all();

        $this->assertNotContains('coach_trainee_relationships_one_active_per_trainee', $names);
        $this->assertNotContains('coach_trainee_relationships_active_primary_unique', $names);
        $this->assertContains('coach_trainee_relationships_active_pair_unique', $names);
        $this->assertContains('coach_trainee_relationships_id_coach_trainee_unique', $names);

        $definition = DB::table('pg_indexes')->where('indexname', 'coach_trainee_relationships_id_coach_trainee_unique')->value('indexdef');
        $this->assertStringContainsString('UNIQUE', $definition);
        $this->assertStringContainsString('(id, coach_id, trainee_id)', $definition);
    }

    public function test_one_open_ended_entitlement_per_relationship_and_service(): void
    {
        $admin = $this->user('mc-admin-2@example.com');
        $rel = $this->relationship($this->user('mc-coach-2@example.com'), $this->user('mc-trainee-2@example.com'));
        $other = $this->relationship($this->user('mc-coach-2b@example.com'), $this->user('mc-trainee-2b@example.com'));

        DB::table('relationship_services')->insert($this->entitlement($rel, $admin));

        $this->assertRejected(fn () => DB::table('relationship_services')->insert($this->entitlement($rel, $admin)));

        // Other service, other relationship, bounded periods and revoked rows do not collide.
        DB::table('relationship_services')->insert($this->entitlement($rel, $admin, ['service' => 'nutrition']));
        DB::table('relationship_services')->insert($this->entitlement($other, $admin));
        DB::table('relationship_services')->insert($this->entitlement($rel, $admin, ['ends_at' => now()->addDay()]));
        DB::table('relationship_services')->insert($this->entitlement($rel, $admin, [
            'revoked_at' => now(), 'revoked_by' => $admin->id, 'revoke_reason' => 'Revoked',
        ]));

        $this->assertSame(5, DB::table('relationship_services')->count());
    }

    public function test_payment_id_is_unique_per_entitlement(): void
    {
        $admin = $this->user('mc-admin-3@example.com');
        $trainee = $this->user('mc-trainee-3@example.com');
        $rel = $this->relationship($this->user('mc-coach-3@example.com'), $trainee);
        $payment = $this->payment($trainee, $admin);

        $purchase = fn (string $service) => $this->entitlement($rel, $admin, [
            'service' => $service, 'source' => 'payment_approval', 'payment_id' => $payment, 'granted_by' => null, 'grant_reason' => null,
        ]);

        DB::table('relationship_services')->insert($purchase('workout'));
        $this->assertRejected(fn () => DB::table('relationship_services')->insert($purchase('nutrition')));
    }

    public function test_check_constraints_reject_invalid_rows_including_nulls(): void
    {
        $admin = $this->user('mc-admin-4@example.com');
        $trainee = $this->user('mc-trainee-4@example.com');
        $rel = $this->relationship($this->user('mc-coach-4@example.com'), $trainee);
        $payment = $this->payment($trainee, $admin);

        $bad = [
            'unknown service' => ['service' => 'cardio'],
            'null service' => ['service' => null],
            'unknown source' => ['source' => 'gift'],
            'null source' => ['source' => null],
            'null starts_at' => ['starts_at' => null],
            'ends before starts' => ['ends_at' => now()->subDays(2)],
            'ends equals starts' => ['starts_at' => '2026-11-01 00:00:00', 'ends_at' => '2026-11-01 00:00:00'],
            'grant without granted_by' => ['granted_by' => null],
            'grant without reason' => ['grant_reason' => null],
            'grandfather without reason' => ['source' => 'grandfather', 'grant_reason' => null],
            'grant carrying a payment' => ['payment_id' => $payment],
            'purchase without payment' => ['source' => 'payment_approval', 'granted_by' => null, 'grant_reason' => null],
            'activation code without payment' => ['source' => 'activation_code', 'granted_by' => null, 'grant_reason' => null],
            'revoked_at only' => ['revoked_at' => now()],
            'revoked_by only' => ['revoked_by' => $admin->id],
            'revoke_reason only' => ['revoke_reason' => 'x'],
            'revoked_at and by without reason' => ['revoked_at' => now(), 'revoked_by' => $admin->id],
        ];

        foreach ($bad as $label => $overrides) {
            try {
                DB::transaction(fn () => DB::table('relationship_services')->insert($this->entitlement($rel, $admin, $overrides)));
                $this->fail("Expected rejection: {$label}");
            } catch (QueryException) {
                $this->assertTrue(true);
            }
        }

        $this->assertSame(0, DB::table('relationship_services')->count());

        // Valid shapes pass: grandfather grant and an activation-code purchase with a payment.
        DB::table('relationship_services')->insert($this->entitlement($rel, $admin, ['source' => 'grandfather', 'ends_at' => now()->addDay()]));
        DB::table('relationship_services')->insert($this->entitlement($rel, $admin, [
            'service' => 'nutrition', 'source' => 'activation_code', 'payment_id' => $payment, 'granted_by' => null, 'grant_reason' => null,
        ]));
        $this->assertSame(2, DB::table('relationship_services')->count());
    }

    public function test_each_check_constraint_is_the_one_that_rejects(): void
    {
        $admin = $this->user('mc-admin-9@example.com');
        $trainee = $this->user('mc-trainee-9@example.com');
        $rel = $this->relationship($this->user('mc-coach-9@example.com'), $trainee);
        $payment = $this->payment($trainee, $admin);

        $expected = [
            'relationship_services_grant_check' => [
                ['granted_by' => null], ['grant_reason' => null], ['payment_id' => $payment],
                ['source' => 'grandfather', 'granted_by' => null],
            ],
            'relationship_services_purchase_check' => [
                ['source' => 'payment_approval', 'granted_by' => null, 'grant_reason' => null],
                ['source' => 'activation_code', 'granted_by' => null, 'grant_reason' => null],
            ],
            'relationship_services_revoke_check' => [
                ['revoked_at' => now()], ['revoked_by' => $admin->id], ['revoke_reason' => 'x'],
                ['revoked_at' => now(), 'revoked_by' => $admin->id],
            ],
            'relationship_services_period_check' => [['ends_at' => now()->subDays(3)]],
            'relationship_services_service_check' => [['service' => 'cardio']],
            'relationship_services_source_check' => [['source' => 'gift']],
        ];

        foreach ($expected as $constraint => $cases) {
            foreach ($cases as $overrides) {
                try {
                    DB::transaction(fn () => DB::table('relationship_services')->insert($this->entitlement($rel, $admin, $overrides)));
                    $this->fail("Expected {$constraint} to reject ".json_encode(array_keys($overrides)));
                } catch (QueryException $e) {
                    $this->assertStringContainsString($constraint, $e->getMessage());
                }
            }
        }
    }

    public function test_foreign_keys_restrict_deletes(): void
    {
        $admin = $this->user('mc-admin-5@example.com');
        $rel = $this->relationship($this->user('mc-coach-5@example.com'), $this->user('mc-trainee-5@example.com'));
        DB::table('relationship_services')->insert($this->entitlement($rel, $admin));

        $this->assertRejected(fn () => DB::table('coach_trainee_relationships')->where('id', $rel)->delete());
        $this->assertRejected(fn () => DB::table('users')->where('id', $admin->id)->delete());
    }

    public function test_relationships_down_refuses_while_a_trainee_has_two_active_coaches(): void
    {
        $trainee = $this->user('mc-trainee-6@example.com');
        $this->relationship($this->user('mc-coach-6a@example.com'), $trainee);
        $this->relationship($this->user('mc-coach-6b@example.com'), $trainee);

        $migration = require database_path('migrations/2026_11_08_100001_allow_multiple_active_relationships_per_trainee.php');

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('more than one active coach');
        $migration->down();
    }

    public function test_relationships_down_restores_the_indexes_when_safe(): void
    {
        $this->relationship($this->user('mc-coach-7@example.com'), $this->user('mc-trainee-7@example.com'));

        // ai_plan_requests references ai_messages, so it is rolled back before the AI tables.

        (require database_path('migrations/2026_11_20_100001_create_ai_plan_requests_table.php'))->down();

        (require database_path('migrations/2026_11_13_100001_create_ai_tables.php'))->down();

        // Rollback order: the nutrition tables (composite FK onto the unique being dropped) go first.
        foreach (['2026_11_09_100004_create_nutrition_items_table', '2026_11_09_100003_create_nutrition_meals_table', '2026_11_09_100002_create_nutrition_plan_days_table', '2026_11_09_100001_create_nutrition_plans_table'] as $nutrition) {
            (require database_path("migrations/{$nutrition}.php"))->down();
        }

        $migration = require database_path('migrations/2026_11_08_100001_allow_multiple_active_relationships_per_trainee.php');
        $migration->down();

        $names = DB::table('pg_indexes')->where('tablename', 'coach_trainee_relationships')->pluck('indexname')->all();
        $this->assertContains('coach_trainee_relationships_one_active_per_trainee', $names);
        $this->assertContains('coach_trainee_relationships_active_primary_unique', $names);
        $this->assertNotContains('coach_trainee_relationships_id_coach_trainee_unique', $names);
    }

    public function test_services_table_down_refuses_while_it_holds_history(): void
    {
        $admin = $this->user('mc-admin-8@example.com');
        $rel = $this->relationship($this->user('mc-coach-8@example.com'), $this->user('mc-trainee-8@example.com'));
        DB::table('relationship_services')->insert($this->entitlement($rel, $admin));

        $migration = require database_path('migrations/2026_11_08_100002_create_relationship_services_table.php');

        try {
            $migration->down();
            $this->fail('down() must refuse while rows exist.');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString('Refusing to drop', $e->getMessage());
        }

        $this->assertTrue(Schema::hasTable('relationship_services'));
    }

    public function test_services_table_down_drops_an_empty_table(): void
    {
        // Rollback order: payments and activation codes reference relationship_services (2026_11_10_*), so they go first.
        (require database_path('migrations/2026_11_14_100004_create_activation_code_items_table.php'))->down();
        (require database_path('migrations/2026_11_14_100003_extend_activation_codes_for_admin_issue.php'))->down();
        (require database_path('migrations/2026_11_10_100003_add_redeemed_relationship_service_to_activation_codes.php'))->down();
        (require database_path('migrations/2026_11_10_100002_add_service_fields_to_payments.php'))->down();

        $migration = require database_path('migrations/2026_11_08_100002_create_relationship_services_table.php');
        $migration->down();

        $this->assertFalse(Schema::hasTable('relationship_services'));
    }
}
