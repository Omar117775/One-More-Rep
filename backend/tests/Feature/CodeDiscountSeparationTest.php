<?php

namespace Tests\Feature;

use App\Models\ActivationCode;
use App\Models\Payment;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\CreatesPayments;
use Tests\Concerns\CreatesUsers;

/** Activation codes and discounts never cross: neither can be used in the other's place. */
class CodeDiscountSeparationTest extends FeatureTestCase
{
    use CreatesPayments;
    use CreatesUsers;

    protected bool $autoSubscribe = false;

    public function test_an_activation_code_sent_as_discount_id_is_rejected_and_nothing_is_consumed(): void
    {
        $admin = $this->createSuperAdmin();
        $trainee = $this->createTrainee(['email_verified_at' => now()]);
        $plan = $this->makePlan('trainee', ['price_minor' => 65000]);
        $discount = $this->createDiscount($admin, $trainee);

        $this->submitAndApprove($admin, $this->createTrainee(['email_verified_at' => now()]), $plan)->assertOk();
        $code = ActivationCode::query()->firstOrFail();

        Sanctum::actingAs($trainee);
        $this->postJson('/api/v1/payments', $this->paymentPayload($plan, ['discount_id' => 'OMR-AAAA-BBBB-CCCC']))->assertStatus(422)->assertJsonValidationErrors('discount_id');
        $this->postJson('/api/v1/payments', $this->paymentPayload($plan, ['discount_id' => $code->id + 1000]))->assertStatus(422)->assertJsonValidationErrors('discount_id');

        $this->assertSame(0, Payment::query()->where('user_id', $trainee->id)->count());
        $this->assertNull($discount->fresh()->consumed_at);
        $this->assertNull($code->fresh()->redeemed_at);
    }

    public function test_a_discount_id_cannot_be_redeemed_as_an_activation_code(): void
    {
        $admin = $this->createSuperAdmin();
        $trainee = $this->createTrainee(['email_verified_at' => now()]);
        $discount = $this->createDiscount($admin, $trainee);

        Sanctum::actingAs($trainee);
        $this->postJson('/api/v1/activation-codes/redeem', ['code' => (string) $discount->id])->assertStatus(422);

        $fresh = $discount->fresh();
        $this->assertNull($fresh->consumed_at);
        $this->assertNull($fresh->revoked_at);
        $this->assertSame(0, Payment::query()->where('discount_id', $discount->id)->count());
    }
}
