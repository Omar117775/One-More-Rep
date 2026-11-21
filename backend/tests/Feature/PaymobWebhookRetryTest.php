<?php

namespace Tests\Feature;

use App\Enums\Enums\PaymentStatus;
use App\Models\AuditLog;
use App\Models\Payment;
use App\Models\PaymentGatewayEvent;
use App\Models\Receipt;
use App\Models\Subscription;
use App\Models\SubscriptionPlan;
use App\Services\Payments\PaymentFulfilmentService;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Mockery;
use RuntimeException;
use Tests\Concerns\CreatesActivationData;
use Tests\Concerns\CreatesTrainingData;
use Tests\Concerns\CreatesUsers;
use Tests\Concerns\FakesPaymob;
use Tests\Concerns\PaymobPaymentFlows;

/** PM-04 / PM-06: verified events are never lost (retry + reconciliation) and replays cannot flood the table. */
class PaymobWebhookRetryTest extends FeatureTestCase
{
    use CreatesActivationData;
    use CreatesTrainingData;
    use CreatesUsers;
    use FakesPaymob;
    use PaymobPaymentFlows;

    protected bool $autoSubscribe = false;

    private SubscriptionPlan $plan;

    protected function setUp(): void
    {
        parent::setUp();
        $admin = $this->createSuperAdmin();
        $this->plan = $this->makePlan('trainee', ['price_minor' => 50000, 'created_by' => $admin->id]);
        $this->configurePaymob();
        $this->fakePaymobIntentions();
    }

    private function makeDue(): void
    {
        DB::table('payment_gateway_events')->where('processing_status', 'retry')->update(['next_attempt_at' => now()->subSecond()]);
    }

    public function test_an_early_callback_is_stored_then_processed_exactly_once_when_the_order_exists(): void
    {
        $payment = $this->checkoutFor($this->unactivatedTrainee(), $this->plan);
        $payload = $this->paymobPayload($payment);

        // The callback beats the stored order id: simulate by hiding the order id and reference lookup.
        $order = $payment->gateway_order_id;
        $reference = $payment->reference;
        DB::table('payments')->where('id', $payment->id)->update(['gateway_order_id' => null, 'reference' => 'PAY-HIDDENHIDDENHIDDEN00']);
        $payload['obj']['order'] = ['id' => (int) $order, 'merchant_order_id' => null];

        $this->postPaymobWebhook($payload)->assertOk()->assertJsonPath('outcome', 'unknown_order');

        $event = PaymentGatewayEvent::query()->sole();
        $this->assertSame('retry', $event->processing_status);
        $this->assertSame(1, $event->attempts);
        $this->assertNotNull($event->next_attempt_at);
        $this->assertSame(PaymentStatus::PENDING, $payment->fresh()->status);

        // Not due yet: nothing happens.
        Artisan::call('payments:process-gateway-events');
        $this->assertSame('retry', $event->fresh()->processing_status);
        $this->assertSame(PaymentStatus::PENDING, $payment->fresh()->status);

        // The order id is stored (checkout finished), the event becomes due.
        DB::table('payments')->where('id', $payment->id)->update(['gateway_order_id' => $order, 'reference' => $reference]);
        $this->makeDue();
        Artisan::call('payments:process-gateway-events');
        Artisan::call('payments:process-gateway-events');

        $this->assertSame(PaymentStatus::PAID, $payment->fresh()->status);
        $this->assertSame('processed', $event->fresh()->processing_status);
        $this->assertSame('applied', $event->fresh()->outcome);
        $this->assertSame(1, Subscription::query()->count());
        $this->assertSame(1, Receipt::query()->count());
        $this->assertSame(1, AuditLog::query()->where('action', 'payment.gateway_paid')->count());

        // Paymob also re-sends the callback itself: a no-op now.
        $this->postPaymobWebhook($payload)->assertOk()->assertJsonPath('outcome', 'duplicate');
        $this->assertSame(1, Subscription::query()->count());
    }

    public function test_a_transient_error_is_stored_acknowledged_and_succeeds_on_retry(): void
    {
        $payment = $this->checkoutFor($this->unactivatedTrainee(), $this->plan);

        $real = app(PaymentFulfilmentService::class);
        $double = Mockery::mock($real)->makePartial();
        $double->shouldReceive('fulfil')->once()->andThrow(new RuntimeException('database went away'));
        $double->shouldReceive('fulfil')->once()->andReturnUsing(fn (...$args) => $real->fulfil(...$args));
        $this->app->instance(PaymentFulfilmentService::class, $double);

        $this->postPaymobWebhook($this->paymobPayload($payment))->assertOk()->assertJsonPath('outcome', 'queued_for_retry');

        // Rolled back: still pending, nothing delivered, the event is safely stored.
        $this->assertSame(PaymentStatus::PENDING, $payment->fresh()->status);
        $this->assertSame(0, Subscription::query()->count());
        $event = PaymentGatewayEvent::query()->sole();
        $this->assertSame('retry', $event->processing_status);
        $this->assertSame(RuntimeException::class, $event->last_error);
        $this->assertStringNotContainsString('database went away', (string) $event->last_error);

        $this->makeDue();
        Artisan::call('payments:process-gateway-events');

        $this->assertSame(PaymentStatus::PAID, $payment->fresh()->status);
        $this->assertSame('processed', $event->fresh()->processing_status);
        $this->assertSame(1, Subscription::query()->count());
        $this->assertSame(1, Receipt::query()->count());
    }

    public function test_after_the_maximum_attempts_the_event_fails_and_is_audited(): void
    {
        config(['paymob.retry_max_attempts' => 3]);
        $payment = $this->checkoutFor($this->unactivatedTrainee(), $this->plan);
        $payload = $this->paymobPayload($payment, ['order' => ['id' => 424242, 'merchant_order_id' => null]]);

        $this->postPaymobWebhook($payload)->assertOk()->assertJsonPath('outcome', 'unknown_order');
        $event = PaymentGatewayEvent::query()->sole();

        $this->makeDue();
        Artisan::call('payments:process-gateway-events');
        $event->refresh();
        $this->assertSame('retry', $event->processing_status);
        $this->assertSame(2, $event->attempts);
        $this->assertTrue($event->next_attempt_at->isFuture());

        $this->makeDue();
        Artisan::call('payments:process-gateway-events');
        $event->refresh();
        $this->assertSame('failed', $event->processing_status);
        $this->assertSame(3, $event->attempts);
        $this->assertNull($event->next_attempt_at);

        $audit = AuditLog::query()->where('action', 'payment.gateway_event_unresolved')->sole();
        $this->assertSame($event->id, $audit->metadata['event_id']);

        // A failed event is never retried again.
        $this->makeDue();
        Artisan::call('payments:process-gateway-events');
        $this->assertSame(1, AuditLog::query()->where('action', 'payment.gateway_event_unresolved')->count());
    }

    public function test_the_backoff_grows_between_attempts(): void
    {
        $payment = $this->checkoutFor($this->unactivatedTrainee(), $this->plan);
        $this->postPaymobWebhook($this->paymobPayload($payment, ['order' => ['id' => 424242, 'merchant_order_id' => null]]))->assertOk();
        $event = PaymentGatewayEvent::query()->sole();

        $delays = [];
        foreach (range(1, 4) as $_) {
            $this->makeDue();
            Artisan::call('payments:process-gateway-events');
            $delays[] = (int) round(now()->diffInMinutes($event->fresh()->next_attempt_at, true));
        }

        $this->assertSame([2, 5, 10, 30], $delays);
    }

    public function test_reconcile_reports_problems_with_a_non_zero_exit_code_and_is_clean_otherwise(): void
    {
        $this->assertSame(0, Artisan::call('payments:reconcile'));

        // An unresolved (retrying past the grace period) event.
        $payment = $this->checkoutFor($this->unactivatedTrainee(), $this->plan);
        $this->postPaymobWebhook($this->paymobPayload($payment, ['order' => ['id' => 424242, 'merchant_order_id' => null]]))->assertOk();
        $this->assertSame(0, Artisan::call('payments:reconcile'), 'a fresh retry is within the grace period');
        DB::table('payment_gateway_events')->update(['received_at' => now()->subHour()]);
        $this->assertSame(1, Artisan::call('payments:reconcile'));
        $this->assertStringContainsString('Unresolved gateway events', Artisan::output());
        DB::table('payment_gateway_events')->delete();

        // A pending payment past its expiry that the expire command did not close.
        DB::table('payments')->where('id', $payment->id)->update(['checkout_expires_at' => now()->subHour()]);
        $this->assertSame(1, Artisan::call('payments:reconcile'));
        $this->assertStringContainsString('payment #'.$payment->id, Artisan::output());
        Artisan::call('payments:expire-checkouts');
        $this->assertSame(0, Artisan::call('payments:reconcile'));

        // A late success on an expired payment (money taken after the checkout closed).
        $this->postPaymobWebhook($this->paymobPayload($payment->fresh()))->assertOk()->assertJsonPath('outcome', 'ignored');
        $this->assertSame(PaymentStatus::EXPIRED, $payment->fresh()->status);
        $this->assertSame(1, Artisan::call('payments:reconcile'));
        $this->assertStringContainsString('Late or duplicate successful', Artisan::output());
    }

    public function test_the_gateway_events_command_is_scheduled_every_minute(): void
    {
        $event = collect(app(Schedule::class)->events())
            ->first(fn ($e) => str_contains((string) $e->command, 'payments:process-gateway-events'));

        $this->assertNotNull($event);
        $this->assertSame('* * * * *', $event->expression);
        $this->assertTrue($event->withoutOverlapping);
    }

    /** PM-04: a verified-but-rejected callback replayed many times stays one row with a counter. */
    public function test_replayed_rejected_callbacks_are_stored_once_and_counted(): void
    {
        $payment = $this->checkoutFor($this->unactivatedTrainee(), $this->plan);
        $tampered = $this->paymobPayload($payment, ['amount_cents' => 100]);

        foreach (range(1, 6) as $_) {
            $this->postPaymobWebhook($tampered)->assertStatus(422)->assertJsonPath('outcome', 'rejected_amount');
        }

        $rows = PaymentGatewayEvent::query()->where('outcome', 'rejected_amount')->get();
        $this->assertCount(1, $rows);
        $this->assertSame(6, $rows->first()->occurrences);
        $this->assertNull($rows->first()->gateway_transaction_id, 'a rejection never takes the transaction key');

        // A different outcome of the same transaction is a different row; the genuine callback is still processed.
        $this->postPaymobWebhook($this->paymobPayload($payment, ['currency' => 'USD']))->assertStatus(422);
        $this->assertSame(2, PaymentGatewayEvent::query()->count());
        $this->postPaymobWebhook($this->paymobPayload($payment))->assertOk()->assertJsonPath('outcome', 'applied');
    }

    public function test_bad_signature_floods_from_one_address_are_one_row_per_minute(): void
    {
        $payment = $this->checkoutFor($this->unactivatedTrainee(), $this->plan);
        $payload = $this->paymobPayload($payment);
        $this->travelTo(now()->startOfMinute()->addSeconds(5));

        foreach (range(1, 8) as $_) {
            $this->postPaymobWebhook($payload, str_repeat('0', 128))->assertForbidden();
        }

        $this->assertSame(1, PaymentGatewayEvent::query()->where('outcome', 'rejected_signature')->count());
        $this->assertSame(8, (int) PaymentGatewayEvent::query()->sum('occurrences'));

        $this->travel(61)->seconds();
        $this->postPaymobWebhook($payload, str_repeat('0', 128))->assertForbidden();
        $this->assertSame(2, PaymentGatewayEvent::query()->where('outcome', 'rejected_signature')->count());
    }

    /** F6: a tampered copy rejected at retry time must not block a later genuine copy of the same event. */
    public function test_a_tampered_copy_rejected_at_retry_time_does_not_block_the_genuine_copy(): void
    {
        $payment = $this->checkoutFor($this->unactivatedTrainee(), $this->plan);
        $order = $payment->gateway_order_id;
        $reference = $payment->reference;
        $hide = fn () => DB::table('payments')->where('id', $payment->id)->update(['gateway_order_id' => null, 'reference' => 'PAY-HIDDENHIDDENHIDDEN00']);
        $show = fn () => DB::table('payments')->where('id', $payment->id)->update(['gateway_order_id' => $order, 'reference' => $reference]);

        $genuine = $this->paymobPayload($payment, ['order' => ['id' => (int) $order, 'merchant_order_id' => null]]);
        $tampered = $genuine;
        $tampered['obj']['amount_cents'] = 100;

        $hide();
        $this->postPaymobWebhook($tampered)->assertOk()->assertJsonPath('outcome', 'unknown_order');
        $show();
        $this->makeDue();
        Artisan::call('payments:process-gateway-events');

        $row = PaymentGatewayEvent::query()->sole();
        $this->assertSame('rejected_amount', $row->outcome);
        $this->assertSame('ignored', $row->processing_status);
        $this->assertNull($row->dedupe_key);

        // The genuine copy arrives while the order is still unknown again: it is stored (not swallowed) and processed.
        $hide();
        $this->postPaymobWebhook($genuine)->assertOk()->assertJsonPath('outcome', 'unknown_order');
        $this->assertSame(2, PaymentGatewayEvent::query()->count());
        $show();
        $this->makeDue();
        Artisan::call('payments:process-gateway-events');

        $this->assertSame(PaymentStatus::PAID, $payment->fresh()->status);
        $this->assertSame(1, Subscription::query()->count());
    }
}
