<?php

namespace Tests\Integration;

use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use RuntimeException;

/**
 * PostgreSQL-only checks for the paid service plan schema (2026_11_10_*): plan/payment CHECKs, the two
 * partial uniques that replaced payments_one_open_per_user_plan, the new FKs and the guarded down() methods.
 */
class ServicePurchaseConstraintsTest extends IntegrationTestCase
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

    private function plan(User $admin, array $overrides = []): int
    {
        $name = 'Plan '.uniqid();

        return DB::table('subscription_plans')->insertGetId($this->row(array_merge([
            'name' => $name, 'name_normalized' => strtolower($name), 'account_type' => 'trainee', 'service' => null,
            'duration_unit' => 'months', 'duration_value' => 1, 'price_minor' => 65000, 'currency' => 'EGP',
            'is_active' => true, 'created_by' => $admin->id,
        ], $overrides)));
    }

    private function relationship(User $coach, User $trainee): int
    {
        return DB::table('coach_trainee_relationships')->insertGetId($this->row([
            'coach_id' => $coach->id, 'trainee_id' => $trainee->id, 'relationship_type' => 'primary', 'status' => 'active', 'started_at' => now(),
        ]));
    }

    private function payment(User $user, int $plan, array $overrides = []): int
    {
        $ref = uniqid('R');

        return DB::table('payments')->insertGetId($this->row(array_merge([
            'user_id' => $user->id, 'account_type' => 'trainee', 'plan_id' => $plan, 'plan_name' => 'P',
            'duration_unit' => 'months', 'duration_value' => 1, 'price_minor' => 65000, 'discount_minor' => 0,
            'final_minor' => 65000, 'currency' => 'EGP', 'method' => 'vodafone_cash', 'payer_identifier' => '0100',
            'transaction_reference' => $ref, 'transaction_reference_normalized' => $ref,
            'reported_amount_minor' => 65000, 'transaction_date' => '2026-11-01', 'status' => 'submitted',
            'submitted_at' => now(),
        ], $overrides)));
    }

    public function test_plan_service_check_is_null_safe_and_trainee_only(): void
    {
        $admin = $this->user('sp-admin-1@example.com');

        $this->plan($admin);
        $this->plan($admin, ['service' => 'workout']);
        $this->plan($admin, ['service' => 'nutrition']);
        $this->plan($admin, ['account_type' => 'coach']);

        $this->assertRejected(fn () => $this->plan($admin, ['service' => 'yoga']));
        $this->assertRejected(fn () => $this->plan($admin, ['service' => 'workout', 'account_type' => 'coach']));
        $this->assertRejected(fn () => $this->plan($admin, ['service' => '']));
    }

    public function test_payment_relationship_and_service_are_set_together_and_trainee_only(): void
    {
        $admin = $this->user('sp-admin-2@example.com');
        $trainee = $this->user('sp-trainee-2@example.com');
        $rel = $this->relationship($this->user('sp-coach-2@example.com'), $trainee);
        $plan = $this->plan($admin, ['service' => 'workout']);

        $this->payment($trainee, $plan, ['relationship_id' => $rel, 'service' => 'workout']);
        $this->payment($trainee, $plan);

        $this->assertRejected(fn () => $this->payment($trainee, $plan, ['relationship_id' => $rel]));
        $this->assertRejected(fn () => $this->payment($trainee, $plan, ['service' => 'workout', 'status' => 'rejected', 'rejection_reason' => 'x', 'reviewed_by' => $admin->id, 'reviewed_at' => now()]));
        $this->assertRejected(fn () => $this->payment($trainee, $plan, ['relationship_id' => $rel, 'service' => 'yoga', 'status' => 'rejected', 'rejection_reason' => 'x', 'reviewed_by' => $admin->id, 'reviewed_at' => now()]));
        $this->assertRejected(fn () => $this->payment($trainee, $plan, ['relationship_id' => $rel, 'service' => 'workout', 'account_type' => 'coach', 'status' => 'rejected', 'rejection_reason' => 'x', 'reviewed_by' => $admin->id, 'reviewed_at' => now()]));
        $this->assertRejected(fn () => $this->payment($trainee, $plan, ['relationship_id' => 99999999, 'service' => 'workout', 'status' => 'rejected', 'rejection_reason' => 'x', 'reviewed_by' => $admin->id, 'reviewed_at' => now()]));
    }

    public function test_open_payment_uniqueness_for_platform_and_service_variants(): void
    {
        $admin = $this->user('sp-admin-3@example.com');
        $trainee = $this->user('sp-trainee-3@example.com');
        $relA = $this->relationship($this->user('sp-coach-3a@example.com'), $trainee);
        $relB = $this->relationship($this->user('sp-coach-3b@example.com'), $trainee);
        $plan = $this->plan($admin, ['service' => 'workout']);

        $indexes = DB::table('pg_indexes')->where('tablename', 'payments')->pluck('indexname')->all();
        $this->assertNotContains('payments_one_open_per_user_plan', $indexes);
        $this->assertContains('payments_one_open_platform', $indexes);
        $this->assertContains('payments_one_open_service', $indexes);

        // Platform variant: (user, plan) while submitted and no relationship.
        $this->payment($trainee, $plan);
        $this->assertRejected(fn () => $this->payment($trainee, $plan));

        // Service variant: (user, plan, relationship).
        $this->payment($trainee, $plan, ['relationship_id' => $relA, 'service' => 'workout']);
        $this->assertRejected(fn () => $this->payment($trainee, $plan, ['relationship_id' => $relA, 'service' => 'workout']));
        $this->payment($trainee, $plan, ['relationship_id' => $relB, 'service' => 'workout']);

        // A rejected row frees the slot.
        DB::table('payments')->where('relationship_id', $relA)->update(['status' => 'rejected', 'rejection_reason' => 'x', 'reviewed_by' => $admin->id, 'reviewed_at' => now()]);
        $this->payment($trainee, $plan, ['relationship_id' => $relA, 'service' => 'workout']);
    }

    public function test_foreign_keys_restrict_and_an_activation_code_redeems_one_target_only(): void
    {
        $admin = $this->user('sp-admin-4@example.com');
        $trainee = $this->user('sp-trainee-4@example.com');
        $rel = $this->relationship($this->user('sp-coach-4@example.com'), $trainee);
        $plan = $this->plan($admin, ['service' => 'workout']);
        $payment = $this->payment($trainee, $plan, ['relationship_id' => $rel, 'service' => 'workout']);

        $this->assertRejected(fn () => DB::table('coach_trainee_relationships')->where('id', $rel)->delete());

        $entitlement = DB::table('relationship_services')->insertGetId($this->row([
            'relationship_id' => $rel, 'service' => 'workout', 'starts_at' => now(), 'ends_at' => now()->addMonth(),
            'source' => 'activation_code', 'payment_id' => $payment, 'plan_id' => $plan,
        ]));
        $code = fn (array $o = []) => DB::table('activation_codes')->insertGetId($this->row(array_merge([
            'payment_id' => $payment, 'user_id' => $trainee->id, 'plan_id' => $plan, 'code_hash' => str_repeat('a', 64),
            'prefix' => 'ABCD', 'issued_by' => $admin->id, 'expires_at' => now()->addDays(30),
        ], $o)));

        $this->assertRejected(fn () => $code(['redeemed_relationship_service_id' => 99999999, 'redeemed_at' => now()]));
        $this->assertRejected(fn () => $code(['redeemed_relationship_service_id' => $entitlement, 'redeemed_subscription_id' => 99999999, 'redeemed_at' => now()]));
        $id = $code(['redeemed_relationship_service_id' => $entitlement, 'redeemed_at' => now()]);
        $this->assertNotNull($id);
        $this->assertRejected(fn () => DB::table('relationship_services')->where('id', $entitlement)->delete());
    }

    public function test_plans_down_refuses_while_service_plans_exist_and_then_drops_the_column(): void
    {
        $admin = $this->user('sp-admin-5@example.com');
        $plan = $this->plan($admin, ['service' => 'nutrition']);
        $migration = require database_path('migrations/2026_11_10_100001_add_service_to_subscription_plans.php');

        try {
            $migration->down();
            $this->fail('down() must refuse while service plans exist.');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString('Refusing', $e->getMessage());
        }
        $this->assertTrue(Schema::hasColumn('subscription_plans', 'service'));

        DB::table('subscription_plans')->where('id', $plan)->update(['service' => null]);
        // Dependent columns/constraints on payments go first, as in a real rollback.
        (require database_path('migrations/2026_11_10_100003_add_redeemed_relationship_service_to_activation_codes.php'))->down();
        (require database_path('migrations/2026_11_10_100002_add_service_fields_to_payments.php'))->down();
        $migration->down();
        $this->assertFalse(Schema::hasColumn('subscription_plans', 'service'));
    }

    public function test_payments_down_refuses_with_service_payments_and_restores_the_old_unique_when_safe(): void
    {
        $admin = $this->user('sp-admin-6@example.com');
        $trainee = $this->user('sp-trainee-6@example.com');
        $rel = $this->relationship($this->user('sp-coach-6@example.com'), $trainee);
        $plan = $this->plan($admin, ['service' => 'workout']);
        $payment = $this->payment($trainee, $plan, ['relationship_id' => $rel, 'service' => 'workout']);
        $migration = require database_path('migrations/2026_11_10_100002_add_service_fields_to_payments.php');

        try {
            $migration->down();
            $this->fail('down() must refuse while service payments exist.');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString('Refusing', $e->getMessage());
        }
        $this->assertTrue(Schema::hasColumn('payments', 'relationship_id'));
        $indexes = DB::table('pg_indexes')->where('tablename', 'payments')->pluck('indexname')->all();
        $this->assertContains('payments_one_open_service', $indexes);

        DB::table('payments')->where('id', $payment)->update(['status' => 'rejected', 'rejection_reason' => 'x', 'reviewed_by' => $admin->id, 'reviewed_at' => now()]);
        DB::table('payments')->where('id', $payment)->update(['relationship_id' => null, 'service' => null]);
        $migration->down();

        $indexes = DB::table('pg_indexes')->where('tablename', 'payments')->pluck('indexname')->all();
        $this->assertContains('payments_one_open_per_user_plan', $indexes);
        $this->assertNotContains('payments_one_open_platform', $indexes);
        $this->assertNotContains('payments_one_open_service', $indexes);
        $this->assertFalse(Schema::hasColumn('payments', 'relationship_id'));
        $this->assertFalse(Schema::hasColumn('payments', 'service'));
    }

    public function test_activation_code_down_refuses_while_service_codes_are_redeemed(): void
    {
        $admin = $this->user('sp-admin-7@example.com');
        $trainee = $this->user('sp-trainee-7@example.com');
        $rel = $this->relationship($this->user('sp-coach-7@example.com'), $trainee);
        $plan = $this->plan($admin, ['service' => 'workout']);
        $payment = $this->payment($trainee, $plan, ['relationship_id' => $rel, 'service' => 'workout']);
        $entitlement = DB::table('relationship_services')->insertGetId($this->row([
            'relationship_id' => $rel, 'service' => 'workout', 'starts_at' => now(), 'ends_at' => now()->addMonth(),
            'source' => 'activation_code', 'payment_id' => $payment, 'plan_id' => $plan,
        ]));
        DB::table('activation_codes')->insert($this->row([
            'payment_id' => $payment, 'user_id' => $trainee->id, 'plan_id' => $plan, 'code_hash' => str_repeat('b', 64),
            'prefix' => 'EFGH', 'issued_by' => $admin->id, 'expires_at' => now()->addDays(30),
            'redeemed_at' => now(), 'redeemed_relationship_service_id' => $entitlement,
        ]));

        $migration = require database_path('migrations/2026_11_10_100003_add_redeemed_relationship_service_to_activation_codes.php');

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('Refusing');
        $migration->down();
    }
}
