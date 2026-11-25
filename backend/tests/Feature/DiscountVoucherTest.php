<?php

namespace Tests\Feature;

use App\Enums\Enums\PaymentStatus;
use App\Exceptions\ApiException;
use App\Models\AuditLog;
use App\Models\DiscountVoucher;
use App\Models\DiscountVoucherRedemption;
use App\Models\Payment;
use App\Models\SubscriptionPlan;
use App\Models\User;
use App\Services\Payments\DiscountVoucherService;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\CreatesActivationData;
use Tests\Concerns\CreatesTrainingData;
use Tests\Concerns\CreatesUsers;
use Tests\Concerns\FakesPaymob;

/** Super admin voucher management and the redemption rules enforced at checkout. */
class DiscountVoucherTest extends FeatureTestCase
{
    use CreatesActivationData;
    use CreatesTrainingData;
    use CreatesUsers;
    use FakesPaymob;

    protected bool $autoSubscribe = false;

    private User $admin;

    private SubscriptionPlan $plan;

    protected function setUp(): void
    {
        parent::setUp();
        $this->admin = $this->createSuperAdmin();
        $this->plan = $this->makePlan('trainee', ['price_minor' => 50000, 'created_by' => $this->admin->id]);
        $this->configurePaymob();
        $this->fakePaymobIntentions();
    }

    private function as(User $user): static
    {
        Sanctum::actingAs($user);

        return $this;
    }

    private function create(array $overrides = [])
    {
        return $this->as($this->admin)->postJson('/api/v1/admin/discount-vouchers', $overrides + ['percent_bp' => 2000]);
    }

    private function quote(User $user, string $code, ?SubscriptionPlan $plan = null)
    {
        return $this->as($user)->postJson('/api/v1/checkout/quote', ['plan_id' => ($plan ?? $this->plan)->id, 'voucher_code' => $code]);
    }

    private function assertInvalid($response): void
    {
        $response->assertStatus(422)->assertJsonPath('code', 'voucher_invalid')->assertJsonPath('message', DiscountVoucherService::INVALID_MESSAGE);
    }

    public function test_the_invalid_voucher_message_is_arabic_for_accept_language_ar(): void
    {
        $trainee = $this->createTrainee();
        $this->as($trainee);

        $response = $this->withHeader('Accept-Language', 'ar')
            ->postJson('/api/v1/checkout/quote', ['plan_id' => $this->plan->id, 'voucher_code' => 'NOSUCH99']);

        $response->assertStatus(422)->assertJsonPath('code', 'voucher_invalid')->assertJsonPath('message', 'لا يمكن تطبيق هذه القسيمة.');
    }

    // ------------------------------------------------------------ management

    public function test_admin_creates_a_voucher_with_a_generated_normalized_code_and_audit(): void
    {
        $response = $this->create(['max_redemptions' => 3])->assertCreated();

        $code = $response->json('data.code');
        $this->assertMatchesRegularExpression('/^OMR-[A-Z0-9]{8}$/', $code);
        $response->assertJsonPath('data.percent_bp', 2000)->assertJsonPath('data.max_redemptions', 3)->assertJsonPath('data.redeemed_count', 0)->assertJsonPath('data.is_active', true);

        $explicit = $this->create(['code' => 'summer-fit'])->assertCreated();
        $this->assertSame('SUMMER-FIT', $explicit->json('data.code'));

        $audit = AuditLog::query()->where('action', 'voucher.created')->get();
        $this->assertCount(2, $audit);
        $this->assertSame($this->admin->id, $audit[0]->actor_user_id);
    }

    public function test_codes_are_unique_case_insensitively_and_validated(): void
    {
        $this->create(['code' => 'ONEMORE9'])->assertCreated();
        $this->create(['code' => 'onemore9'])->assertStatus(422)->assertJsonValidationErrors('code');
        $this->create(['code' => 'abcdefg'])->assertStatus(422)->assertJsonValidationErrors('code');
        $this->create(['code' => 'has space'])->assertStatus(422)->assertJsonValidationErrors('code');
        $this->assertSame(1, DiscountVoucher::query()->count());
    }

    public function test_percent_must_be_between_15_and_100_percent(): void
    {
        foreach ([0, 1, 14, 1499, 10001, 20000, -5] as $bad) {
            $this->create(['percent_bp' => $bad])->assertStatus(422)->assertJsonValidationErrors('percent_bp');
        }
        $this->create(['percent_bp' => 'abc'])->assertStatus(422);
        $this->assertSame(0, DiscountVoucher::query()->count());

        foreach ([1500, 2000, 5000, 10000] as $good) {
            $this->create(['percent_bp' => $good])->assertCreated();
        }
        $this->assertSame(4, DiscountVoucher::query()->count());
    }

    public function test_only_super_admins_manage_vouchers_coaches_and_trainees_get_403(): void
    {
        $voucher = $this->create(['code' => 'MANAGED9'])->json('data.id');

        foreach ([$this->createCoach(), $this->createTrainee()] as $user) {
            $this->as($user);
            $this->getJson('/api/v1/admin/discount-vouchers')->assertForbidden();
            $this->postJson('/api/v1/admin/discount-vouchers', ['percent_bp' => 2000])->assertForbidden();
            $this->getJson("/api/v1/admin/discount-vouchers/{$voucher}")->assertForbidden();
            $this->patchJson("/api/v1/admin/discount-vouchers/{$voucher}", ['max_redemptions' => 9])->assertForbidden();
            $this->postJson("/api/v1/admin/discount-vouchers/{$voucher}/deactivate", ['reason' => 'nope'])->assertForbidden();
            $this->postJson("/api/v1/admin/discount-vouchers/{$voucher}/activate")->assertForbidden();
            $this->getJson("/api/v1/admin/discount-vouchers/{$voucher}/redemptions")->assertForbidden();
        }

        $this->assertSame(1, DiscountVoucher::query()->count());
        $this->assertTrue(DiscountVoucher::query()->findOrFail($voucher)->is_active);
    }

    public function test_admin_updates_filters_activates_and_deactivates_with_audit_and_a_reason(): void
    {
        $trainee = $this->createTrainee();
        $id = $this->create(['code' => 'EDITME99', 'trainee_id' => $trainee->id, 'plan_id' => $this->plan->id])->assertCreated()->json('data.id');

        $this->patchJson("/api/v1/admin/discount-vouchers/{$id}", ['percent_bp' => 5000, 'max_redemptions' => 4, 'valid_until' => now()->addDays(10)->toIso8601String()])
            ->assertOk()->assertJsonPath('data.percent_bp', 5000)->assertJsonPath('data.max_redemptions', 4);
        $this->patchJson("/api/v1/admin/discount-vouchers/{$id}", ['code' => 'OTHER'])->assertStatus(422);
        $this->patchJson("/api/v1/admin/discount-vouchers/{$id}", ['percent_bp' => 10])->assertStatus(422);

        $this->postJson("/api/v1/admin/discount-vouchers/{$id}/deactivate", [])->assertStatus(422);
        $this->postJson("/api/v1/admin/discount-vouchers/{$id}/deactivate", ['reason' => 'Issued by mistake'])
            ->assertOk()->assertJsonPath('data.is_active', false)->assertJsonPath('data.deactivation_reason', 'Issued by mistake')->assertJsonPath('data.deactivated_by', $this->admin->id);
        $this->postJson("/api/v1/admin/discount-vouchers/{$id}/deactivate", ['reason' => 'again'])->assertStatus(422);
        $this->postJson("/api/v1/admin/discount-vouchers/{$id}/activate")->assertOk()->assertJsonPath('data.is_active', true)->assertJsonPath('data.deactivation_reason', null);

        $this->getJson('/api/v1/admin/discount-vouchers?status=active')->assertOk()->assertJsonCount(1, 'data');
        $this->getJson('/api/v1/admin/discount-vouchers?status=inactive')->assertOk()->assertJsonCount(0, 'data');
        $this->getJson('/api/v1/admin/discount-vouchers?code=edit')->assertOk()->assertJsonCount(1, 'data');
        $this->getJson("/api/v1/admin/discount-vouchers?trainee_id={$trainee->id}")->assertOk()->assertJsonCount(1, 'data');
        $this->getJson('/api/v1/admin/discount-vouchers?status=bogus')->assertStatus(422);
        $this->getJson("/api/v1/admin/discount-vouchers/{$id}")->assertOk()->assertJsonPath('data.trainee.id', $trainee->id)->assertJsonPath('data.plan.id', $this->plan->id);

        foreach (['voucher.updated', 'voucher.deactivated', 'voucher.activated'] as $action) {
            $this->assertTrue(AuditLog::query()->where('action', $action)->where('actor_user_id', $this->admin->id)->exists(), $action);
        }
    }

    public function test_an_assignee_must_be_a_trainee_and_the_plan_a_trainee_plan(): void
    {
        $coachPlan = $this->makePlan('coach', ['created_by' => $this->admin->id]);

        $this->create(['trainee_id' => $this->createCoach()->id])->assertStatus(422)->assertJsonValidationErrors('trainee_id');
        $this->create(['plan_id' => $coachPlan->id])->assertStatus(422)->assertJsonValidationErrors('plan_id');
        $this->create(['trainee_id' => 999999])->assertStatus(422);
    }

    public function test_value_assignee_and_plan_freeze_once_used_but_the_window_and_limit_can_change(): void
    {
        $trainee = $this->unactivatedTrainee();
        $id = $this->create(['code' => 'USEDONE9', 'max_redemptions' => 2])->json('data.id');

        $this->as($trainee)->postJson('/api/v1/checkout', ['plan_id' => $this->plan->id, 'method' => 'card', 'voucher_code' => 'USEDONE9', 'idempotency_key' => (string) Str::uuid()])->assertCreated();

        $this->as($this->admin);
        $this->patchJson("/api/v1/admin/discount-vouchers/{$id}", ['percent_bp' => 9000])->assertStatus(422)->assertJsonValidationErrors('percent_bp');
        $this->patchJson("/api/v1/admin/discount-vouchers/{$id}", ['percent_bp' => 2000, 'max_redemptions' => 5])->assertOk()->assertJsonPath('data.max_redemptions', 5);
        $this->patchJson("/api/v1/admin/discount-vouchers/{$id}", ['max_redemptions' => 0])->assertStatus(422);

        $redemptions = $this->getJson("/api/v1/admin/discount-vouchers/{$id}/redemptions")->assertOk();
        $redemptions->assertJsonCount(1, 'data')->assertJsonPath('data.0.status', 'reserved')->assertJsonPath('data.0.user.id', $trainee->id);
    }

    // ----------------------------------------------------- eligibility rules

    public function test_inactive_expired_future_and_unknown_vouchers_are_all_the_same_generic_error(): void
    {
        $trainee = $this->unactivatedTrainee();
        $this->create(['code' => 'OFFLINE9']);
        $off = DiscountVoucher::query()->where('code', 'OFFLINE9')->firstOrFail();
        $off->forceFill(['is_active' => false])->save();
        $this->create(['code' => 'OLDONE999']);
        DiscountVoucher::query()->where('code', 'OLDONE999')->update(['valid_from' => now()->subDays(10), 'valid_until' => now()->subDay()]);
        $this->create(['code' => 'LATERONE9']);
        DiscountVoucher::query()->where('code', 'LATERONE9')->update(['valid_from' => now()->addDay()]);

        foreach (['OFFLINE9', 'OLDONE999', 'LATERONE9', 'NOSUCHCODE', '!!!'] as $code) {
            $this->assertInvalid($this->quote($trainee, $code));
        }
    }

    public function test_a_voucher_assigned_to_another_trainee_looks_exactly_like_an_unknown_one(): void
    {
        $owner = $this->unactivatedTrainee();
        $other = $this->unactivatedTrainee();
        $this->create(['code' => 'JUSTYOU9', 'trainee_id' => $owner->id]);

        $this->quote($owner, 'JUSTYOU9')->assertOk()->assertJsonPath('data.final_minor', 40000);
        $this->assertInvalid($this->quote($other, 'JUSTYOU9'));
        $this->assertInvalid($this->quote($other, 'UNKNOWN1'));
    }

    public function test_a_plan_restricted_voucher_only_applies_to_that_plan(): void
    {
        $trainee = $this->unactivatedTrainee();
        $other = $this->makePlan('trainee', ['created_by' => $this->admin->id]);
        $this->create(['code' => 'ONLYPLAN', 'plan_id' => $this->plan->id]);

        $this->quote($trainee, 'ONLYPLAN')->assertOk();
        $this->assertInvalid($this->quote($trainee, 'ONLYPLAN', $other));
    }

    public function test_an_exhausted_voucher_is_refused_and_the_slot_returns_when_released(): void
    {
        $first = $this->unactivatedTrainee();
        $second = $this->unactivatedTrainee();
        $this->create(['code' => 'ONLYONE9', 'max_redemptions' => 1]);
        $body = fn () => ['plan_id' => $this->plan->id, 'method' => 'card', 'voucher_code' => 'ONLYONE9', 'idempotency_key' => (string) Str::uuid()];

        $this->as($first)->postJson('/api/v1/checkout', $body())->assertCreated();
        $this->assertInvalid($this->as($second)->postJson('/api/v1/checkout', $body()));
        $this->assertInvalid($this->quote($second, 'ONLYONE9'));
        $this->assertSame(1, DiscountVoucher::query()->value('redeemed_count'));

        Payment::query()->update(['checkout_expires_at' => now()->subMinute()]);
        $this->artisan('payments:expire-checkouts')->assertSuccessful();

        $this->as($second)->postJson('/api/v1/checkout', $body())->assertCreated();
        $this->assertSame(1, DiscountVoucher::query()->value('redeemed_count'));
    }

    public function test_a_user_cannot_use_the_same_voucher_twice(): void
    {
        $trainee = $this->unactivatedTrainee();
        $other = $this->makePlan('trainee', ['created_by' => $this->admin->id]);
        $this->create(['code' => 'ONCEEACH', 'max_redemptions' => 10]);

        $this->as($trainee)->postJson('/api/v1/checkout', ['plan_id' => $this->plan->id, 'method' => 'card', 'voucher_code' => 'ONCEEACH', 'idempotency_key' => (string) Str::uuid()])->assertCreated();

        $this->assertInvalid($this->quote($trainee, 'ONCEEACH', $other));
        $this->assertSame(1, DiscountVoucher::query()->value('redeemed_count'));
    }

    public function test_the_slot_guard_prevents_double_redemption_even_when_both_checks_passed(): void
    {
        // Two checkouts that both passed eligibility before either took a slot: the conditional UPDATE lets only one win.
        $service = app(DiscountVoucherService::class);
        $a = $this->unactivatedTrainee();
        $b = $this->unactivatedTrainee();
        $this->create(['code' => 'RACEONE9', 'max_redemptions' => 1]);
        $voucher = DiscountVoucher::query()->where('code', 'RACEONE9')->firstOrFail();

        $payments = [$a, $b];
        foreach ($payments as $i => $user) {
            $payments[$i] = $this->makePayment($user);
        }

        $service->reserve($voucher, $a, $payments[0]);

        try {
            $service->reserve($voucher, $b, $payments[1]);
            $this->fail('The second reservation must lose the race.');
        } catch (ApiException $e) {
            $this->assertSame('voucher_invalid', $e->errorCode);
        }

        $this->assertSame(1, $voucher->fresh()->redeemed_count);
        $this->assertSame(1, DiscountVoucherRedemption::query()->count());
    }

    public function test_failed_voucher_guesses_are_rate_limited(): void
    {
        $trainee = $this->unactivatedTrainee();
        RateLimiter::clear(DiscountVoucherService::failureKey($trainee));

        for ($i = 0; $i < 20; $i++) {
            $this->assertInvalid($this->quote($trainee, 'GUESS'.$i));
        }

        $this->quote($trainee, 'GUESS99')->assertStatus(429);
    }

    public function test_a_zero_priced_plan_needs_no_payment(): void
    {
        Http::fake();
        $trainee = $this->unactivatedTrainee();
        $free = $this->makePlan('trainee', ['price_minor' => 0, 'created_by' => $this->admin->id]);

        $this->as($trainee)->postJson('/api/v1/checkout/quote', ['plan_id' => $free->id])->assertOk()->assertJsonPath('data.payment_required', false);
    }

    private function makePayment(User $user): Payment
    {
        $payment = new Payment;
        $payment->user_id = $user->id;
        $payment->account_type = 'trainee';
        $payment->plan_id = $this->plan->id;
        $payment->plan_name = $this->plan->name;
        $payment->duration_unit = 'months';
        $payment->duration_value = 1;
        $payment->price_minor = 50000;
        $payment->discount_minor = 0;
        $payment->final_minor = 50000;
        $payment->currency = 'EGP';
        $payment->status = PaymentStatus::PENDING;
        $payment->gateway = 'paymob';
        $payment->submitted_at = now();
        $payment->save();

        return $payment;
    }

    public function test_custom_codes_need_at_least_eight_characters(): void
    {
        foreach (['ABC', 'SHORT7C', '1234567'] as $short) {
            $this->create(['code' => $short])->assertStatus(422)->assertJsonValidationErrors('code');
        }

        $this->create(['code' => 'EIGHT888'])->assertCreated()->assertJsonPath('data.code', 'EIGHT888');
        $this->assertSame(1, DiscountVoucher::query()->count());
    }

    public function test_failed_guesses_are_also_limited_per_ip_across_accounts(): void
    {
        RateLimiter::clear('voucher-fail-ip:127.0.0.1');
        $users = [$this->unactivatedTrainee(), $this->unactivatedTrainee(), $this->unactivatedTrainee(), $this->unactivatedTrainee()];
        foreach ($users as $user) {
            RateLimiter::clear(DiscountVoucherService::failureKey($user));
        }

        // 4 accounts x 15 wrong codes = 60 failures from one address: no single account reaches its own limit of 20.
        $n = 0;
        foreach ($users as $user) {
            for ($i = 0; $i < 15; $i++) {
                $this->assertInvalid($this->quote($user, 'WRONG'.$n++));
            }
        }

        $this->quote($this->unactivatedTrainee(), 'WRONGAGAIN')->assertStatus(429);
        // A fresh account from the same address is stopped too, even with a valid code.
        $this->create(['code' => 'VALID123']);
        $this->quote($users[0], 'VALID123')->assertStatus(429);
    }

    public function test_the_ip_limit_only_applies_when_several_accounts_guess_from_the_same_address(): void
    {
        $ip = '127.0.0.1';
        RateLimiter::clear("voucher-fail-ip:{$ip}");
        Cache::forget(DiscountVoucherService::distinctUsersKey($ip));
        $this->create(['code' => 'REALCODE1']);

        // 60 failures from one address, but only two accounts behind it (a shared connection): nobody is locked out.
        for ($i = 0; $i < 60; $i++) {
            RateLimiter::hit("voucher-fail-ip:{$ip}", 3600);
        }
        Cache::put(DiscountVoucherService::distinctUsersKey($ip), 2, 3600);

        $honest = $this->unactivatedTrainee();
        $this->quote($honest, 'REALCODE1')->assertOk();
        $this->assertInvalid($this->quote($honest, 'TYPO12345'));

        // The same volume from three or more accounts is guessing and is stopped.
        Cache::put(DiscountVoucherService::distinctUsersKey($ip), 3, 3600);
        $this->quote($honest, 'REALCODE1')->assertStatus(429);
    }

    /** PM-05: the distinct-account counter is an atomic counter + per-account marker, not a read-modify-write list. */
    public function test_the_distinct_account_counter_is_atomic_and_counts_each_account_once(): void
    {
        $ip = '203.0.113.9';
        Cache::forget(DiscountVoucherService::distinctUsersKey($ip));

        // Interleaved failures of the same accounts (as concurrent requests would produce) never double count...
        foreach ([11, 12, 11, 13, 12, 13, 11] as $userId) {
            DiscountVoucherService::countDistinctUser($ip, $userId);
        }

        // ...and an integer counter (Cache::increment) is stored, so two parallel workers cannot overwrite each other's list.
        $this->assertSame(3, Cache::get(DiscountVoucherService::distinctUsersKey($ip)));
        $this->assertFalse(Cache::add('voucher-fail-ip-user:'.$ip.':11:'.intdiv(now()->timestamp, 3600), 1, 60), 'the per-account marker is already claimed');
    }
}
