<?php

namespace Tests\Integration;

use App\Models\User;
use App\Services\Payments\ReceiptService;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

/**
 * PostgreSQL-only checks for the M5 constraints: immutability triggers on receipts, receipt lines and
 * voids; partial unique indexes on payments and activation codes; CHECKs; and receipt numbering.
 * Not run on SQLite. Run with `composer test:pgsql` against the isolated test database.
 */
class PaymentsConstraintsTest extends IntegrationTestCase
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

    private function plan(User $admin): int
    {
        return DB::table('subscription_plans')->insertGetId($this->row([
            'name' => 'Plan '.uniqid(), 'name_normalized' => 'plan '.uniqid(), 'account_type' => 'trainee',
            'duration_unit' => 'months', 'duration_value' => 1, 'price_minor' => 65000, 'currency' => 'EGP',
            'is_active' => true, 'created_by' => $admin->id,
        ]));
    }

    private function payment(User $user, int $plan, array $overrides = []): int
    {
        return DB::table('payments')->insertGetId($this->row(array_merge([
            'user_id' => $user->id, 'account_type' => 'trainee', 'plan_id' => $plan, 'plan_name' => 'P',
            'duration_unit' => 'months', 'duration_value' => 1, 'price_minor' => 65000, 'discount_minor' => 0,
            'final_minor' => 65000, 'currency' => 'EGP', 'method' => 'vodafone_cash', 'payer_identifier' => '0100',
            'transaction_reference' => 'R1', 'transaction_reference_normalized' => 'R1',
            'reported_amount_minor' => 65000, 'transaction_date' => '2026-11-01', 'status' => 'submitted',
            'submitted_at' => now(),
        ], $overrides)));
    }

    private function receipt(User $admin, User $user, int $payment, int $year = 2026, int $sequence = 1): int
    {
        return DB::table('receipts')->insertGetId([
            'payment_id' => $payment, 'user_id' => $user->id, 'year' => $year, 'sequence' => $sequence,
            'number' => ReceiptService::formatNumber($year, $sequence), 'issued_by' => $admin->id, 'issued_at' => now(),
            'customer_name' => 'N', 'customer_email' => 'n@example.com', 'plan_name' => 'P', 'duration_unit' => 'months',
            'duration_value' => 1, 'currency' => 'EGP', 'total_minor' => 65000,
        ]);
    }

    public function test_receipt_rows_cannot_be_updated_or_deleted(): void
    {
        $admin = $this->user('m5-admin-1@example.com');
        $user = $this->user('m5-user-1@example.com');
        $receipt = $this->receipt($admin, $user, $this->payment($user, $this->plan($admin)));

        $this->assertRejected(fn () => DB::table('receipts')->where('id', $receipt)->update(['customer_name' => 'Changed']));
        $this->assertRejected(fn () => DB::table('receipts')->where('id', $receipt)->delete());
    }

    public function test_receipt_lines_and_voids_are_immutable(): void
    {
        $admin = $this->user('m5-admin-2@example.com');
        $user = $this->user('m5-user-2@example.com');
        $receipt = $this->receipt($admin, $user, $this->payment($user, $this->plan($admin)));
        $line = DB::table('receipt_lines')->insertGetId(['receipt_id' => $receipt, 'position' => 1, 'kind' => 'price', 'description' => 'P', 'amount_minor' => 65000]);
        $void = DB::table('receipt_voids')->insertGetId(['receipt_id' => $receipt, 'voided_by' => $admin->id, 'reason' => 'mistake', 'voided_at' => now()]);

        $this->assertRejected(fn () => DB::table('receipt_lines')->where('id', $line)->update(['amount_minor' => 1]));
        $this->assertRejected(fn () => DB::table('receipt_lines')->where('id', $line)->delete());
        $this->assertRejected(fn () => DB::table('receipt_voids')->where('id', $void)->update(['reason' => 'other']));
        $this->assertRejected(fn () => DB::table('receipt_voids')->where('id', $void)->delete());
        $this->assertRejected(fn () => DB::table('receipt_voids')->insert(['receipt_id' => $receipt, 'voided_by' => $admin->id, 'reason' => 'second', 'voided_at' => now()]));
    }

    public function test_receipt_line_signs_and_number_format_are_checked(): void
    {
        $admin = $this->user('m5-admin-3@example.com');
        $user = $this->user('m5-user-3@example.com');
        $receipt = $this->receipt($admin, $user, $this->payment($user, $this->plan($admin)));

        $this->assertRejected(fn () => DB::table('receipt_lines')->insert(['receipt_id' => $receipt, 'position' => 2, 'kind' => 'discount', 'description' => 'D', 'amount_minor' => 100]));
        $this->assertRejected(fn () => DB::table('receipt_lines')->insert(['receipt_id' => $receipt, 'position' => 3, 'kind' => 'price', 'description' => 'P', 'amount_minor' => -100]));

        $payment = $this->payment($user, $this->plan($admin), ['transaction_reference' => 'R9', 'transaction_reference_normalized' => 'R9']);
        $this->assertRejected(fn () => DB::table('receipts')->insert([
            'payment_id' => $payment, 'user_id' => $user->id, 'year' => 2026, 'sequence' => 2, 'number' => 'OMR-2026-2', 'issued_by' => $admin->id,
            'issued_at' => now(), 'customer_name' => 'N', 'customer_email' => 'n@example.com', 'plan_name' => 'P', 'duration_unit' => 'months',
            'duration_value' => 1, 'currency' => 'EGP', 'total_minor' => 1,
        ]));
    }

    public function test_receipt_year_and_sequence_and_number_are_unique(): void
    {
        $admin = $this->user('m5-admin-4@example.com');
        $user = $this->user('m5-user-4@example.com');
        $plan = $this->plan($admin);
        $this->receipt($admin, $user, $this->payment($user, $plan), 2026, 1);

        $other = $this->payment($user, $plan, ['transaction_reference' => 'R2', 'transaction_reference_normalized' => 'R2', 'status' => 'approved', 'reviewed_by' => $admin->id, 'reviewed_at' => now()]);
        $this->assertRejected(fn () => $this->receipt($admin, $user, $other, 2026, 1));
        $this->receipt($admin, $user, $other, 2027, 1);
    }

    public function test_payment_reference_is_unique_only_while_submitted_or_approved(): void
    {
        $admin = $this->user('m5-admin-5@example.com');
        $a = $this->user('m5-user-5a@example.com');
        $b = $this->user('m5-user-5b@example.com');
        $plan = $this->plan($admin);

        $first = $this->payment($a, $plan, ['transaction_reference' => 'DUP', 'transaction_reference_normalized' => 'DUP']);
        $this->assertRejected(fn () => $this->payment($b, $plan, ['transaction_reference' => 'dup', 'transaction_reference_normalized' => 'DUP']));

        DB::table('payments')->where('id', $first)->update(['status' => 'rejected', 'reviewed_by' => $admin->id, 'reviewed_at' => now(), 'rejection_reason' => 'no match']);
        $this->payment($b, $plan, ['transaction_reference' => 'dup', 'transaction_reference_normalized' => 'DUP']);
        $this->assertTrue(true);
    }

    public function test_one_open_payment_per_user_and_plan_and_one_reservation_per_discount(): void
    {
        $admin = $this->user('m5-admin-6@example.com');
        $user = $this->user('m5-user-6@example.com');
        $plan = $this->plan($admin);
        $planB = $this->plan($admin);
        $discount = DB::table('discounts')->insertGetId($this->row(['trainee_id' => $user->id, 'type' => 'percent', 'percent_bp' => 1000, 'created_by' => $admin->id]));

        $this->payment($user, $plan, ['discount_id' => $discount, 'discount_type' => 'percent', 'discount_percent_bp' => 1000, 'discount_minor' => 6500, 'final_minor' => 58500]);
        $this->assertRejected(fn () => $this->payment($user, $plan, ['transaction_reference' => 'X1', 'transaction_reference_normalized' => 'X1']));
        $this->assertRejected(fn () => $this->payment($user, $planB, ['transaction_reference' => 'X2', 'transaction_reference_normalized' => 'X2', 'discount_id' => $discount, 'discount_type' => 'percent', 'discount_percent_bp' => 1000, 'discount_minor' => 6500, 'final_minor' => 58500]));
    }

    public function test_payment_checks(): void
    {
        $admin = $this->user('m5-admin-7@example.com');
        $user = $this->user('m5-user-7@example.com');
        $plan = $this->plan($admin);

        // final must equal price - discount.
        $this->assertRejected(fn () => $this->payment($user, $plan, ['final_minor' => 1]));
        // Evidence fields are required unless the final amount is zero.
        $this->assertRejected(fn () => $this->payment($user, $plan, ['transaction_reference' => null, 'transaction_reference_normalized' => null]));
        $this->payment($user, $plan, ['final_minor' => 0, 'discount_minor' => 65000, 'method' => null, 'payer_identifier' => null, 'transaction_reference' => null, 'transaction_reference_normalized' => null, 'reported_amount_minor' => null, 'transaction_date' => null, 'discount_id' => DB::table('discounts')->insertGetId($this->row(['trainee_id' => $user->id, 'type' => 'percent', 'percent_bp' => 10000, 'created_by' => $admin->id])), 'discount_type' => 'percent', 'discount_percent_bp' => 10000]);
        // A rejected payment needs a reason; a reviewed one a reviewer.
        $this->assertRejected(fn () => $this->payment($user, $plan, ['transaction_reference' => 'Z1', 'transaction_reference_normalized' => 'Z1', 'status' => 'rejected', 'reviewed_by' => $admin->id, 'reviewed_at' => now()]));
        $this->assertRejected(fn () => $this->payment($user, $plan, ['transaction_reference' => 'Z2', 'transaction_reference_normalized' => 'Z2', 'status' => 'approved']));
    }

    public function test_activation_code_constraints(): void
    {
        $admin = $this->user('m5-admin-8@example.com');
        $user = $this->user('m5-user-8@example.com');
        $plan = $this->plan($admin);
        $payment = $this->payment($user, $plan, ['status' => 'approved', 'reviewed_by' => $admin->id, 'reviewed_at' => now()]);

        $code = fn (string $hash, array $extra = []) => DB::table('activation_codes')->insertGetId($this->row(array_merge([
            'payment_id' => $payment, 'user_id' => $user->id, 'plan_id' => $plan, 'code_hash' => $hash, 'prefix' => 'ABCD',
            'issued_by' => $admin->id, 'expires_at' => now()->addDays(30),
        ], $extra)));

        $first = $code(str_repeat('a', 64));
        // Hash unique, hash shape checked, one live code per payment.
        $this->assertRejected(fn () => $code(str_repeat('a', 64), []));
        $this->assertRejected(fn () => $code('not-a-hash'));
        $this->assertRejected(fn () => $code(str_repeat('b', 64)));

        DB::table('activation_codes')->where('id', $first)->update(['revoked_at' => now(), 'revoked_by' => $admin->id, 'revoke_reason' => 'lost']);
        $code(str_repeat('b', 64));
        $this->assertSame(2, DB::table('activation_codes')->count());
    }

    public function test_receipt_counter_allocates_gapless_sequences_per_year(): void
    {
        $service = app(ReceiptService::class);

        $this->assertSame([1, 2, 3], [$service->allocateSequence(2026), $service->allocateSequence(2026), $service->allocateSequence(2026)]);
        $this->assertSame(1, $service->allocateSequence(2027));
        $this->assertSame(4, $service->allocateSequence(2026));
        $this->assertSame(4, (int) DB::table('receipt_counters')->where('year', 2026)->value('last_sequence'));
    }

    public function test_subscription_payment_link_is_enforced(): void
    {
        $admin = $this->user('m5-admin-9@example.com');
        $user = $this->user('m5-user-9@example.com');
        $plan = $this->plan($admin);

        $sub = fn (array $extra) => DB::table('subscriptions')->insertGetId($this->row(array_merge([
            'user_id' => $user->id, 'account_type' => 'trainee', 'plan_id' => $plan, 'plan_name' => 'P', 'plan_account_type' => 'trainee',
            'duration_unit' => 'months', 'duration_value' => 1, 'price_minor' => 65000, 'currency' => 'EGP', 'status' => 'scheduled',
            'starts_at' => now()->addDays(1), 'ends_at' => now()->addDays(31),
        ], $extra)));

        // Non-grant sources need a real payment; grants must not have one.
        $this->assertRejected(fn () => $sub(['source' => 'activation_code', 'payment_id' => null]));
        $this->assertRejected(fn () => $sub(['source' => 'activation_code', 'payment_id' => 999999]));
        $this->assertRejected(fn () => $sub(['source' => 'admin_grant', 'granted_by' => $admin->id, 'grant_reason' => 'x', 'payment_id' => $this->payment($user, $plan)]));

        $payment = $this->payment($user, $plan, ['transaction_reference' => 'S1', 'transaction_reference_normalized' => 'S1', 'status' => 'approved', 'reviewed_by' => $admin->id, 'reviewed_at' => now()]);
        $sub(['source' => 'activation_code', 'payment_id' => $payment]);
        $this->assertRejected(fn () => $sub(['source' => 'activation_code', 'payment_id' => $payment, 'starts_at' => now()->addDays(40), 'ends_at' => now()->addDays(70)]));
    }

    /** 2026_11_07_000001: NULL amount/currency/percent no longer slip through discounts_value_check. */
    public function test_discount_value_check_rejects_nulls(): void
    {
        $admin = $this->user('discount-null-admin@example.com');
        $trainee = $this->user('discount-null-trainee@example.com');
        $discount = fn (array $attributes) => DB::table('discounts')->insertGetId($this->row(array_merge(['trainee_id' => $trainee->id, 'created_by' => $admin->id], $attributes)));

        $this->assertRejected(fn () => $discount(['type' => 'fixed', 'amount_minor' => null, 'currency' => 'EGP']));
        $this->assertRejected(fn () => $discount(['type' => 'fixed', 'amount_minor' => 1000, 'currency' => null]));
        $this->assertRejected(fn () => $discount(['type' => 'percent', 'percent_bp' => null]));

        // Positive controls.
        $this->assertIsInt($discount(['type' => 'fixed', 'amount_minor' => 1000, 'currency' => 'EGP']));
        $this->assertIsInt($discount(['type' => 'percent', 'percent_bp' => 500]));
    }
}
