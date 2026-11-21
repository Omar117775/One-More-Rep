<?php

namespace Tests\Integration;

use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

/**
 * PostgreSQL-only checks for migrations 2026_11_23_100001..100003 (payment_refunds, payments refund columns,
 * payment_gateway_events processing columns). Not run on SQLite. Run with `composer test:pgsql` against the isolated
 * test database after the three migrations are applied there.
 */
class PaymentRefundConstraintsTest extends IntegrationTestCase
{
    private function user(string $email, string $role = 'trainee'): User
    {
        $user = User::factory()->create(['email' => $email, 'email_verified_at' => now(), 'is_active' => true]);
        $user->roles()->attach(DB::table('roles')->where('name', $role)->value('id'));

        return $user;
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

    /** @return array{0: int, 1: User} payment id and the admin */
    private function paidPayment(string $tag, array $overrides = []): array
    {
        $admin = $this->user("rf-admin-{$tag}@example.com", 'super_admin');
        $user = $this->user("rf-user-{$tag}@example.com");
        $plan = DB::table('subscription_plans')->insertGetId($this->row([
            'name' => 'Plan '.$tag, 'name_normalized' => 'plan '.$tag, 'account_type' => 'trainee', 'duration_unit' => 'months',
            'duration_value' => 1, 'price_minor' => 50000, 'currency' => 'EGP', 'is_active' => true, 'created_by' => $admin->id,
        ]));

        $payment = DB::table('payments')->insertGetId($this->row(array_merge([
            'user_id' => $user->id, 'account_type' => 'trainee', 'plan_id' => $plan, 'plan_name' => 'P',
            'duration_unit' => 'months', 'duration_value' => 1, 'price_minor' => 50000, 'discount_minor' => 0,
            'final_minor' => 50000, 'currency' => 'EGP', 'method' => 'card', 'status' => 'paid', 'gateway' => 'paymob',
            'gateway_transaction_id' => 'tx-'.$tag, 'paid_at' => now(),
            'reference' => 'PAY-'.strtoupper(substr(uniqid('', true), -20)), 'submitted_at' => now(),
        ], $overrides)));

        return [$payment, $admin];
    }

    private function refund(int $payment, User $admin, array $overrides = []): int
    {
        return DB::table('payment_refunds')->insertGetId($this->row(array_merge([
            'payment_id' => $payment, 'amount_minor' => 10000, 'currency' => 'EGP', 'kind' => 'refund', 'status' => 'requested',
            'gateway' => 'paymob', 'reason' => 'Customer request', 'requested_by' => $admin->id,
        ], $overrides)));
    }

    public function test_refund_rows_are_checked(): void
    {
        [$payment, $admin] = $this->paidPayment('a');

        $this->refund($payment, $admin);
        $this->refund($payment, $admin, ['status' => 'succeeded', 'confirmed_at' => now(), 'gateway_refund_transaction_id' => 'r-1']);

        $this->assertRejected(fn () => $this->refund($payment, $admin, ['amount_minor' => 0]));
        $this->assertRejected(fn () => $this->refund($payment, $admin, ['kind' => 'chargeback']));
        $this->assertRejected(fn () => $this->refund($payment, $admin, ['status' => 'done']));
        $this->assertRejected(fn () => $this->refund($payment, $admin, ['reason' => '   ']));
        $this->assertRejected(fn () => $this->refund($payment, $admin, ['gateway' => 'stripe']));
        // Succeeded exactly when confirmed.
        $this->assertRejected(fn () => $this->refund($payment, $admin, ['status' => 'succeeded']));
        $this->assertRejected(fn () => $this->refund($payment, $admin, ['status' => 'pending', 'confirmed_at' => now()]));
        // Payments and users are never cascaded away from refund history.
        $this->assertRejected(fn () => DB::table('payments')->where('id', $payment)->delete());
    }

    public function test_provider_refund_id_and_idempotency_key_are_unique(): void
    {
        [$payment, $admin] = $this->paidPayment('b');
        [$other] = $this->paidPayment('b2');

        $this->refund($payment, $admin, ['gateway_refund_transaction_id' => 'r-9', 'idempotency_key' => 'k1']);
        $this->assertRejected(fn () => $this->refund($other, $admin, ['gateway_refund_transaction_id' => 'r-9']));
        $this->assertRejected(fn () => $this->refund($payment, $admin, ['idempotency_key' => 'k1']));
        // Same key on another payment, and many rows without ids / keys, are fine.
        $this->refund($other, $admin, ['idempotency_key' => 'k1']);
        $this->refund($payment, $admin);
        $this->refund($payment, $admin);
    }

    public function test_payment_refund_columns_are_bounded_and_consistent(): void
    {
        [$payment] = $this->paidPayment('c');

        DB::table('payments')->where('id', $payment)->update(['refunded_minor' => 10000, 'refund_status' => 'partial']);
        DB::table('payments')->where('id', $payment)->update(['refunded_minor' => 50000, 'refund_status' => 'full']);

        // Never more than was paid, never negative, status must agree with the amount.
        $this->assertRejected(fn () => DB::table('payments')->where('id', $payment)->update(['refunded_minor' => 50001, 'refund_status' => 'full']));
        $this->assertRejected(fn () => DB::table('payments')->where('id', $payment)->update(['refunded_minor' => -1]));
        $this->assertRejected(fn () => DB::table('payments')->where('id', $payment)->update(['refunded_minor' => 10000, 'refund_status' => 'none']));
        $this->assertRejected(fn () => DB::table('payments')->where('id', $payment)->update(['refunded_minor' => 10000, 'refund_status' => 'full']));
        $this->assertRejected(fn () => DB::table('payments')->where('id', $payment)->update(['refunded_minor' => 0, 'refund_status' => 'partial']));
        $this->assertRejected(fn () => DB::table('payments')->where('id', $payment)->update(['refund_status' => 'refunded']));
    }

    public function test_gateway_event_processing_columns_and_dedupe_key(): void
    {
        $event = fn (array $o = []) => DB::table('payment_gateway_events')->insertGetId($this->row(array_merge([
            'gateway' => 'paymob', 'event_type' => 'TRANSACTION:success', 'outcome' => 'received', 'received_at' => now(),
        ], $o)));

        $this->assertSame('processed', DB::table('payment_gateway_events')->where('id', $event())->value('processing_status'));
        $event(['processing_status' => 'retry', 'attempts' => 1, 'next_attempt_at' => now()]);
        $event(['processing_status' => 'failed', 'attempts' => 12]);

        $this->assertRejected(fn () => $event(['processing_status' => 'bogus']));
        $this->assertRejected(fn () => $event(['occurrences' => 0]));

        $event(['dedupe_key' => 'rej:abc']);
        $this->assertRejected(fn () => $event(['dedupe_key' => 'rej:abc']));
        $event(['dedupe_key' => 'rej:def']);
    }
}
