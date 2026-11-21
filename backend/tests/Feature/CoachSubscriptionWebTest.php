<?php

namespace Tests\Feature;

use App\Models\Payment;
use App\Models\Subscription;
use App\Models\SubscriptionPlan;
use Illuminate\Http\UploadedFile;
use Tests\Concerns\CreatesPayments;
use Tests\Concerns\CreatesSubscriptions;
use Tests\Concerns\CreatesUsers;

/** Coach web renewal page: open to an expired coach, payment submission over the API validation and service. */
class CoachSubscriptionWebTest extends FeatureTestCase
{
    use CreatesPayments;
    use CreatesSubscriptions;
    use CreatesUsers;

    protected bool $autoSubscribe = false;

    private function plan(): SubscriptionPlan
    {
        $plan = $this->makePlan('coach', ['name' => 'Coach Monthly', 'price_minor' => 50000]);
        $plan->payment_instructions = "Send to <b>0100</b>\nthen submit the reference";
        $plan->save();

        return $plan;
    }

    public function test_active_coach_sees_status_features_and_plans_and_no_manual_payment_instructions(): void
    {
        $coach = $this->createCoach();
        $this->giveSubscription($coach, 'active');
        $this->plan();

        $this->actingAs($coach)->get(route('coach.subscription'))
            ->assertOk()
            ->assertSee('Current subscription')
            ->assertSee('Coach Monthly')
            ->assertSee('Pay with Paymob')
            ->assertDontSee('Send to', false)
            ->assertDontSee('Payment instructions')
            ->assertDontSee('wa.me')
            ->assertDontSee('whatsapp', false);
    }

    public function test_expired_coach_can_open_the_page_and_the_banner_links_to_it(): void
    {
        $coach = $this->createCoach();
        $this->giveSubscription($coach, 'expired');
        $this->plan();

        $this->actingAs($coach)->get(route('coach.subscription'))
            ->assertOk()
            ->assertSee('No active subscription')
            ->assertSee('Pay with Paymob')
            ->assertDontSee('Submit a payment');

        $this->actingAs($coach)->get(route('coach.dashboard'))
            ->assertOk()
            ->assertSee('href="'.route('coach.subscription').'"', false)
            ->assertSee('Renew your subscription');
    }

    public function test_expired_coach_can_submit_a_payment_and_price_is_server_side(): void
    {
        $coach = $this->createCoach();
        $this->giveSubscription($coach, 'expired');
        $plan = $this->plan();

        $this->actingAs($coach)->post(route('coach.subscription.payments.store'), $this->paymentPayload($plan))
            ->assertRedirect(route('coach.subscription'))
            ->assertSessionHas('success');

        $payment = Payment::query()->where('user_id', $coach->id)->firstOrFail();
        $this->assertSame('submitted', $payment->status->value);
        $this->assertSame(50000, $payment->final_minor);
        // Nothing is granted until a super admin approves.
        $this->assertSame(0, Subscription::query()->where('user_id', $coach->id)->where('source', 'payment_approval')->count());
    }

    public function test_only_an_active_coach_plan_can_be_paid_for_and_bad_evidence_is_refused(): void
    {
        $coach = $this->createCoach();
        $this->giveSubscription($coach, 'expired');
        $coachPlan = $this->plan();
        $traineePlan = $this->makePlan('trainee', ['name' => 'Trainee Monthly', 'price_minor' => 30000]);
        $inactive = $this->makePlan('coach', ['name' => 'Retired coach plan', 'price_minor' => 40000]);
        $inactive->forceFill(['is_active' => false])->save();

        foreach ([$traineePlan, $inactive] as $plan) {
            $this->actingAs($coach)->post(route('coach.subscription.payments.store'), $this->paymentPayload($plan))
                ->assertSessionHasErrors();
        }
        $this->actingAs($coach)->post(route('coach.subscription.payments.store'), $this->paymentPayload($coachPlan, ['relationship_id' => 1]))
            ->assertSessionHasErrors();
        $this->actingAs($coach)->post(route('coach.subscription.payments.store'), $this->paymentPayload($coachPlan, [
            'evidence' => UploadedFile::fake()->create('script.exe', 10, 'application/x-msdownload'),
        ]))->assertSessionHasErrors('evidence');
        $this->actingAs($coach)->post(route('coach.subscription.payments.store'), $this->paymentPayload($coachPlan, [
            'evidence' => UploadedFile::fake()->create('huge.pdf', 6000, 'application/pdf'),
        ]))->assertSessionHasErrors('evidence');

        $this->assertSame(0, Payment::query()->where('user_id', $coach->id)->count());
    }

    public function test_reference_is_required_and_client_price_and_discount_are_rejected(): void
    {
        $coach = $this->createCoach();
        $plan = $this->plan();

        $this->actingAs($coach)->post(route('coach.subscription.payments.store'), $this->paymentPayload($plan, ['transaction_reference' => '']))
            ->assertSessionHasErrors('transaction_reference');

        $this->actingAs($coach)->post(route('coach.subscription.payments.store'), $this->paymentPayload($plan, ['final_minor' => 1, 'price_minor' => 1, 'discount_id' => 1]))
            ->assertSessionHasErrors(['final_minor', 'price_minor', 'discount_id']);

        $this->assertSame(0, Payment::query()->count());
    }

    public function test_payment_submission_is_rate_limited(): void
    {
        $coach = $this->createCoach();
        $plan = $this->plan();

        for ($i = 0; $i < 10; $i++) {
            $this->actingAs($coach)->post(route('coach.subscription.payments.store'), ['plan_id' => $plan->id]);
        }

        $this->actingAs($coach)->post(route('coach.subscription.payments.store'), ['plan_id' => $plan->id])->assertStatus(429);
    }

    public function test_non_coach_gets_403_and_guest_is_redirected(): void
    {
        $users = [$this->createTrainee(), $this->createSuperAdmin()];
        $this->plan();

        foreach ($users as $user) {
            $this->actingAs($user)->get(route('coach.subscription'))->assertForbidden();
            $this->actingAs($user)->post(route('coach.subscription.payments.store'), [])->assertForbidden();
        }

        auth()->logout();
        $this->get(route('coach.subscription'))->assertRedirect();
        $this->post(route('coach.subscription.payments.store'), [])->assertRedirect();
    }

    public function test_coach_cannot_redeem_activation_codes_over_the_api(): void
    {
        $coach = $this->createCoach(['email_verified_at' => now()]);

        $this->actingAs($coach, 'sanctum')->postJson('/api/v1/activation-codes/redeem', ['code' => 'OMR-AAAA-BBBB-CCCC'])->assertStatus(422);
    }
}
