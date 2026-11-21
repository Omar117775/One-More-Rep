<?php

namespace Tests\Integration;

use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

/**
 * PostgreSQL-only checks for the Paymob migration constraints (vouchers, gateway columns and widened payment
 * CHECKs, gateway events, receipt snapshot columns). Not run on SQLite. Run with `composer test:pgsql` against the
 * isolated test database after migrations 2026_11_22_100001..100005 are applied there.
 */
class PaymobConstraintsTest extends IntegrationTestCase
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

    private function plan(User $admin, string $type = 'trainee'): int
    {
        return DB::table('subscription_plans')->insertGetId($this->row([
            'name' => 'Plan '.uniqid(), 'name_normalized' => 'plan '.uniqid(), 'account_type' => $type,
            'duration_unit' => 'months', 'duration_value' => 1, 'price_minor' => 50000, 'currency' => 'EGP',
            'is_active' => true, 'created_by' => $admin->id,
        ]));
    }

    private function voucher(User $admin, array $overrides = []): int
    {
        return DB::table('discount_vouchers')->insertGetId($this->row(array_merge([
            'code' => 'V'.strtoupper(substr(uniqid(), -8)), 'percent_bp' => 2000, 'max_redemptions' => 1, 'redeemed_count' => 0,
            'is_active' => true, 'created_by' => $admin->id,
        ], $overrides)));
    }

    /** A gateway payment: no manual evidence at all. */
    private function gatewayPayment(User $user, int $plan, array $overrides = []): int
    {
        return DB::table('payments')->insertGetId($this->row(array_merge([
            'user_id' => $user->id, 'account_type' => 'trainee', 'plan_id' => $plan, 'plan_name' => 'P',
            'duration_unit' => 'months', 'duration_value' => 1, 'price_minor' => 50000, 'discount_minor' => 0,
            'final_minor' => 50000, 'currency' => 'EGP', 'method' => 'card', 'status' => 'pending', 'gateway' => 'paymob',
            'reference' => 'PAY-'.strtoupper(substr(uniqid('', true), -20)), 'submitted_at' => now(),
            'checkout_expires_at' => now()->addMinutes(30),
        ], $overrides)));
    }

    public function test_voucher_value_count_window_and_code_checks(): void
    {
        $admin = $this->user('pm-admin-1@example.com', 'super_admin');

        $this->voucher($admin, ['percent_bp' => 1500]);
        $this->voucher($admin, ['percent_bp' => 10000]);

        foreach ([0, 1, 1499, 10001] as $bad) {
            $this->assertRejected(fn () => $this->voucher($admin, ['percent_bp' => $bad]));
        }
        $this->assertRejected(fn () => $this->voucher($admin, ['max_redemptions' => 0]));
        $this->assertRejected(fn () => $this->voucher($admin, ['max_redemptions' => 1, 'redeemed_count' => 2]));
        $this->assertRejected(fn () => $this->voucher($admin, ['valid_from' => now(), 'valid_until' => now()->subDay()]));
        $this->assertRejected(fn () => $this->voucher($admin, ['code' => 'lower-case']));
        $this->assertRejected(fn () => $this->voucher($admin, ['code' => 'AB']));

        $this->voucher($admin, ['code' => 'DUPLICATE']);
        $this->assertRejected(fn () => $this->voucher($admin, ['code' => 'DUPLICATE']));
    }

    public function test_only_one_live_redemption_per_voucher_and_user_and_one_per_payment(): void
    {
        $admin = $this->user('pm-admin-2@example.com', 'super_admin');
        $user = $this->user('pm-user-2@example.com');
        $other = $this->user('pm-user-2b@example.com');
        $plan = $this->plan($admin);
        $voucher = $this->voucher($admin, ['max_redemptions' => 5]);

        $redemption = fn (User $u, string $status, ?int $payment = null) => DB::table('discount_voucher_redemptions')->insertGetId($this->row([
            'voucher_id' => $voucher, 'user_id' => $u->id, 'payment_id' => $payment, 'status' => $status,
            'redeemed_at' => $status === 'redeemed' ? now() : null,
        ]));

        $first = $redemption($user, 'reserved', $this->gatewayPayment($user, $plan, ['voucher_id' => $voucher, 'voucher_code' => 'X', 'voucher_percent_bp' => 2000, 'discount_minor' => 10000, 'final_minor' => 40000]));
        $this->assertRejected(fn () => $redemption($user, 'reserved'));
        $this->assertRejected(fn () => $redemption($user, 'redeemed'));
        $redemption($other, 'reserved');

        // A released redemption frees the user to redeem again.
        DB::table('discount_voucher_redemptions')->where('id', $first)->update(['status' => 'released', 'released_at' => now()]);
        $redemption($user, 'reserved');

        $this->assertRejected(fn () => $redemption($other, 'bogus'));
        $this->assertRejected(fn () => DB::table('discount_voucher_redemptions')->insert($this->row(['voucher_id' => $voucher, 'user_id' => $other->id, 'status' => 'redeemed'])));
    }

    public function test_gateway_payments_need_no_manual_evidence_but_obey_the_widened_checks(): void
    {
        $admin = $this->user('pm-admin-3@example.com', 'super_admin');
        $user = $this->user('pm-user-3@example.com');
        $plan = $this->plan($admin);
        $voucher = $this->voucher($admin);

        // pending gateway payment owing money without evidence; and a voucher payment with a discount but no discount_id.
        $this->gatewayPayment($user, $plan);
        $this->gatewayPayment($user, $this->plan($admin), ['voucher_id' => $voucher, 'voucher_code' => 'V1', 'voucher_percent_bp' => 2000, 'discount_minor' => 10000, 'final_minor' => 40000]);

        // The same without a gateway is still a manual payment and needs its evidence.
        $this->assertRejected(fn () => $this->gatewayPayment($user, $this->plan($admin), ['gateway' => null, 'reference' => null]));
        // A discount without any discount or voucher snapshot is still refused.
        $this->assertRejected(fn () => $this->gatewayPayment($user, $this->plan($admin), ['discount_minor' => 10000, 'final_minor' => 40000]));
        // Voucher snapshot must be all-or-nothing and in range.
        $this->assertRejected(fn () => $this->gatewayPayment($user, $this->plan($admin), ['voucher_id' => $voucher, 'discount_minor' => 10000, 'final_minor' => 40000]));
        $this->assertRejected(fn () => $this->gatewayPayment($user, $this->plan($admin), ['voucher_id' => $voucher, 'voucher_code' => 'V1', 'voucher_percent_bp' => 100, 'discount_minor' => 500, 'final_minor' => 49500]));
        // Final = price - discount stays enforced.
        $this->assertRejected(fn () => $this->gatewayPayment($user, $this->plan($admin), ['final_minor' => 1]));
        $this->assertRejected(fn () => $this->gatewayPayment($user, $this->plan($admin), ['status' => 'bogus']));
        $this->assertRejected(fn () => $this->gatewayPayment($user, $this->plan($admin), ['gateway' => 'stripe']));
        // pending/paid/failed rows need a gateway; paid needs paid_at and the transaction id.
        $this->assertRejected(fn () => $this->gatewayPayment($user, $this->plan($admin), ['gateway' => null, 'method' => null, 'final_minor' => 0, 'discount_minor' => 0, 'price_minor' => 0]));
        $this->assertRejected(fn () => $this->gatewayPayment($user, $this->plan($admin), ['status' => 'paid']));
        $this->gatewayPayment($user, $this->plan($admin), ['status' => 'paid', 'paid_at' => now(), 'gateway_transaction_id' => 'T-1']);
    }

    public function test_fully_discounted_payments_fit_the_status_column_and_must_be_free_and_gateway_less(): void
    {
        $admin = $this->user('pm-admin-4@example.com', 'super_admin');
        $user = $this->user('pm-user-4@example.com');
        $voucher = $this->voucher($admin, ['percent_bp' => 10000]);
        $free = ['status' => 'fully_discounted', 'method' => 'fully_discounted', 'gateway' => null, 'discount_minor' => 50000, 'final_minor' => 0, 'voucher_id' => $voucher, 'voucher_code' => 'FREE', 'voucher_percent_bp' => 10000, 'paid_at' => now()];

        $this->gatewayPayment($user, $this->plan($admin), $free);

        $this->assertRejected(fn () => $this->gatewayPayment($user, $this->plan($admin), ['gateway' => 'paymob'] + $free));
        $this->assertRejected(fn () => $this->gatewayPayment($user, $this->plan($admin), ['final_minor' => 10000, 'discount_minor' => 40000] + $free));
        $this->assertRejected(fn () => $this->gatewayPayment($user, $this->plan($admin), ['method' => 'card'] + $free));
    }

    public function test_coach_payments_cannot_carry_a_voucher(): void
    {
        $admin = $this->user('pm-admin-5@example.com', 'super_admin');
        $coach = $this->user('pm-coach-5@example.com', 'coach');
        $voucher = $this->voucher($admin);

        $this->assertRejected(fn () => $this->gatewayPayment($coach, $this->plan($admin, 'coach'), ['account_type' => 'coach', 'voucher_id' => $voucher, 'voucher_code' => 'V1', 'voucher_percent_bp' => 2000, 'discount_minor' => 10000, 'final_minor' => 40000]));
        $this->gatewayPayment($coach, $this->plan($admin, 'coach'), ['account_type' => 'coach']);
    }

    public function test_gateway_identifiers_and_the_pending_slot_are_unique(): void
    {
        $admin = $this->user('pm-admin-6@example.com', 'super_admin');
        $user = $this->user('pm-user-6@example.com');
        $other = $this->user('pm-user-6b@example.com');
        $plan = $this->plan($admin);
        $plan2 = $this->plan($admin);

        $this->gatewayPayment($user, $plan, ['reference' => 'PAY-UNIQUE1', 'idempotency_key' => 'k-1', 'gateway_order_id' => 'o-1']);

        $this->assertRejected(fn () => $this->gatewayPayment($user, $plan2, ['reference' => 'PAY-UNIQUE1']));
        $this->assertRejected(fn () => $this->gatewayPayment($user, $plan2, ['idempotency_key' => 'k-1']));
        $this->assertRejected(fn () => $this->gatewayPayment($user, $plan2, ['gateway_order_id' => 'o-1']));
        // The same key for another user is fine.
        $this->gatewayPayment($other, $plan2, ['idempotency_key' => 'k-1']);

        // One pending checkout per user and purchase; a finished one frees the slot.
        $this->assertRejected(fn () => $this->gatewayPayment($user, $plan));
        DB::table('payments')->where('reference', 'PAY-UNIQUE1')->update(['status' => 'expired']);
        $this->gatewayPayment($user, $plan);

        $this->gatewayPayment($user, $plan2, ['status' => 'paid', 'paid_at' => now(), 'gateway_transaction_id' => 'T-9']);
        $this->assertRejected(fn () => $this->gatewayPayment($other, $plan, ['status' => 'paid', 'paid_at' => now(), 'gateway_transaction_id' => 'T-9']));
    }

    public function test_gateway_events_are_idempotent_and_the_outcome_is_checked(): void
    {
        $event = fn (array $o = []) => DB::table('payment_gateway_events')->insertGetId($this->row(array_merge([
            'gateway' => 'paymob', 'event_type' => 'TRANSACTION:success', 'gateway_transaction_id' => 'T-100',
            'hmac_valid' => true, 'outcome' => 'applied', 'payload' => '{}', 'received_at' => now(),
        ], $o)));

        $event();
        $this->assertRejected(fn () => $event());
        $event(['event_type' => 'TRANSACTION:pending']);
        // Rejected-signature rows carry no transaction id and may repeat.
        $event(['gateway_transaction_id' => null, 'hmac_valid' => false, 'outcome' => 'rejected_signature']);
        $event(['gateway_transaction_id' => null, 'hmac_valid' => false, 'outcome' => 'rejected_signature']);
        $this->assertRejected(fn () => $event(['gateway_transaction_id' => 'T-101', 'outcome' => 'bogus']));
        $this->assertRejected(fn () => $event(['gateway_transaction_id' => 'T-102', 'gateway' => 'stripe']));
    }

    public function test_new_sources_are_accepted_for_subscriptions_entitlements_and_activation(): void
    {
        $admin = $this->user('pm-admin-7@example.com', 'super_admin');
        $user = $this->user('pm-user-7@example.com');
        $plan = $this->plan($admin);
        $payment = $this->gatewayPayment($user, $plan, ['status' => 'paid', 'paid_at' => now(), 'gateway_transaction_id' => 'T-7']);

        $subscription = fn (string $source, int $paymentId) => DB::table('subscriptions')->insertGetId($this->row([
            'user_id' => $user->id, 'account_type' => 'trainee', 'plan_id' => $plan, 'plan_name' => 'P', 'plan_account_type' => 'trainee',
            'duration_unit' => 'months', 'duration_value' => 1, 'price_minor' => 50000, 'currency' => 'EGP', 'status' => 'active',
            'starts_at' => now(), 'ends_at' => now()->addMonth(), 'source' => $source, 'payment_id' => $paymentId,
            'features_workout' => true, 'features_nutrition' => true,
        ]));

        $subscription('gateway_payment', $payment);
        $this->assertRejected(fn () => $subscription('zero_value_voucher', $payment), 'one subscription per payment');
        $this->assertRejected(fn () => $subscription('bogus_source', $this->gatewayPayment($user, $this->plan($admin), ['status' => 'paid', 'paid_at' => now(), 'gateway_transaction_id' => 'T-8'])));

        DB::table('users')->where('id', $user->id)->update(['activated_at' => now(), 'activation_source' => 'payment']);
        $this->assertRejected(fn () => DB::table('users')->where('id', $user->id)->update(['activation_source' => 'bogus']));
    }

    public function test_receipts_accept_the_online_method_snapshot_only_with_valid_values(): void
    {
        $admin = $this->user('pm-admin-8@example.com', 'super_admin');
        $user = $this->user('pm-user-8@example.com');
        $plan = $this->plan($admin);

        $receipt = fn (int $payment, int $sequence, ?string $method) => DB::table('receipts')->insertGetId([
            'payment_id' => $payment, 'user_id' => $user->id, 'year' => 2026, 'sequence' => $sequence,
            'number' => sprintf('OMR-2026-%06d', $sequence), 'issued_by' => $user->id, 'issued_at' => now(),
            'customer_name' => 'N', 'customer_email' => 'n@example.com', 'plan_name' => 'P', 'duration_unit' => 'months',
            'duration_value' => 1, 'currency' => 'EGP', 'total_minor' => 0, 'payment_method' => $method,
            'gateway_reference' => 'T-1', 'paid_at' => now(),
        ]);

        $receipt($this->gatewayPayment($user, $plan, ['status' => 'paid', 'paid_at' => now(), 'gateway_transaction_id' => 'T-r1']), 700001, 'card');
        $this->assertRejected(fn () => $receipt($this->gatewayPayment($user, $this->plan($admin), ['status' => 'paid', 'paid_at' => now(), 'gateway_transaction_id' => 'T-r2']), 700002, 'cash'));
    }

    public function test_a_gateway_row_is_never_a_manual_status_and_legacy_manual_rows_stay_valid(): void
    {
        $admin = $this->user('pm-admin-9@example.com', 'super_admin');
        $user = $this->user('pm-user-9@example.com');

        foreach (['submitted', 'approved', 'rejected'] as $manual) {
            $this->assertRejected(fn () => $this->gatewayPayment($user, $this->plan($admin), [
                'status' => $manual, 'reviewed_by' => $admin->id, 'reviewed_at' => now(), 'rejection_reason' => 'x',
                'method' => 'vodafone_cash', 'payer_identifier' => '0100', 'transaction_reference' => 'R1', 'transaction_reference_normalized' => 'R1',
                'reported_amount_minor' => 50000, 'transaction_date' => '2026-11-01',
            ]));
        }

        // The same rows without a gateway are the unchanged legacy manual payments and are accepted.
        $legacy = ['gateway' => null, 'reference' => null, 'checkout_expires_at' => null, 'method' => 'vodafone_cash', 'payer_identifier' => '0100',
            'transaction_reference' => 'LEG-1', 'transaction_reference_normalized' => 'LEG1', 'reported_amount_minor' => 50000, 'transaction_date' => '2026-11-01'];
        $this->gatewayPayment($user, $this->plan($admin), ['status' => 'submitted'] + $legacy);
        $this->gatewayPayment($user, $this->plan($admin), ['status' => 'approved', 'reviewed_by' => $admin->id, 'reviewed_at' => now(), 'transaction_reference_normalized' => 'LEG2'] + $legacy);
        // Approved/rejected manual payments still need their reviewer.
        $this->assertRejected(fn () => $this->gatewayPayment($user, $this->plan($admin), ['status' => 'approved', 'transaction_reference_normalized' => 'LEG3'] + $legacy));
        // A pending/paid/failed/expired/canceled row needs a gateway.
        foreach (['pending', 'failed', 'expired', 'canceled'] as $status) {
            $this->assertRejected(fn () => $this->gatewayPayment($user, $this->plan($admin), ['status' => $status, 'gateway' => null] + $legacy));
        }
        foreach (['failed', 'expired', 'canceled'] as $status) {
            $this->gatewayPayment($user, $this->plan($admin), ['status' => $status]);
        }
    }

    public function test_voucher_codes_need_eight_characters_and_the_order_rejection_outcome_exists(): void
    {
        $admin = $this->user('pm-admin-10@example.com', 'super_admin');

        $this->voucher($admin, ['code' => 'EIGHT888']);
        $this->assertRejected(fn () => $this->voucher($admin, ['code' => 'SEVEN77']));

        DB::table('payment_gateway_events')->insert($this->row([
            'gateway' => 'paymob', 'event_type' => 'TRANSACTION:success', 'gateway_transaction_id' => 'T-ord',
            'hmac_valid' => true, 'outcome' => 'rejected_order', 'payload' => '{}', 'received_at' => now(),
        ]));
        $this->assertSame(1, DB::table('payment_gateway_events')->where('outcome', 'rejected_order')->count());
    }

    public function test_entitlement_purchase_sources_need_a_payment_and_accept_the_new_values(): void
    {
        $admin = $this->user('pm-admin-11@example.com', 'super_admin');
        $trainee = $this->user('pm-trainee-11@example.com');
        $coach = $this->user('pm-coach-11@example.com', 'coach');
        $relationship = DB::table('coach_trainee_relationships')->insertGetId($this->row([
            'coach_id' => $coach->id, 'trainee_id' => $trainee->id, 'relationship_type' => 'primary', 'status' => 'active', 'started_at' => now(),
        ]));
        $paid = fn (string $tx) => $this->gatewayPayment($trainee, $this->plan($admin), ['status' => 'paid', 'paid_at' => now(), 'gateway_transaction_id' => $tx]);
        $entitlement = fn (string $source, ?int $payment, string $service) => $this->row([
            'relationship_id' => $relationship, 'service' => $service, 'starts_at' => now()->subDay(), 'ends_at' => now()->addMonth(),
            'source' => $source, 'payment_id' => $payment,
        ]);

        DB::table('relationship_services')->insert($entitlement('gateway_payment', $paid('T-e1'), 'workout'));
        DB::table('relationship_services')->insert($entitlement('zero_value_voucher', $paid('T-e2'), 'nutrition'));
        // A purchase source without a payment, and an unknown source, are refused.
        $this->assertRejected(fn () => DB::table('relationship_services')->insert($entitlement('gateway_payment', null, 'workout')));
        $this->assertRejected(fn () => DB::table('relationship_services')->insert($entitlement('zero_value_voucher', null, 'workout')));
        $this->assertRejected(fn () => DB::table('relationship_services')->insert($entitlement('bogus_source', $paid('T-e3'), 'workout')));
    }
}
